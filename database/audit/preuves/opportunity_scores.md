# opportunity_scores

Preuves fusionnées des relevés A et B (#290, étape 3 de `database/audit/METHODE.md`), 2026-10-24.
Sources : relevé A (mesures de dev de 14:24 à 15:01 UTC) et relevé B (14:25 à 15:15 UTC), gardés
hors dépôt ; fusion : chaque écart tranché par une commande lancée de 15:24 à 15:55 UTC, heure
donnée avec chaque extrait. `$DB` = `{ echo 'SET SESSION TRANSACTION READ ONLY; SET time_zone = "+00:00"; SET SESSION information_schema_stats_expiry = 0;'; cat; } | docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; une requête s'écrit
`echo "…" | $DB`. Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, le
2026-10-20 à 08:16 UTC) ; `$P` = `database/audit/complement-scores-prod.txt` (M1 à M6, lancée vers
14:22 UTC le 2026-10-24) ; `$E` = `database/audit/complement-entreprises-prod.txt` (2026-10-24, de
09:52:55 à 09:54:47 UTC) ; `$Q` = `database/audit/complement-scores-fusion-prod.txt` (M7 à M15,
2026-10-24 de 16:38:31 à 16:42:45 UTC ; lecture : section « Mesures de production du 2026-10-24 », que désignent les renvois « dernière section ») ; `$T` = `database/audit/complement-scores-relecture-prod.txt` (M16 à M23, 2026-10-25 de 03:52:33 à 03:54:50 UTC ; lecture : section « Mesures de production du 2026-10-25 »). Dev : `$D` = sortie de dev de `complement-scores.sql` (2026-10-24, 14:17
UTC) et `$F` = sortie de dev de `database/audit/complement-scores-fusion.sql` (M7 à M15, 2026-10-24
de 15:49:19 à 15:49:44 UTC) et `$G` = sortie de dev de `database/audit/complement-scores-relecture.sql` (M16 à M23, 2026-10-24 à 20:01 UTC), gardées hors dépôt. Heures en UTC, sauf « Paris » ; l'application
tourne en UTC (`config/app.php`). Un chiffre de dev est marqué « dev ». La table de dev vient de la
restauration du 2026-08-17 (Q1), supposée copie de la prod (`bodacc_scan_jobs.md`, Q7) ; les crons
de dev ont passé pour la dernière fois la nuit du 2026-10-22 au 23 (Q5) : un chiffre de dev n'est
pas un chiffre de prod. `S/` = dossier de travail de la fusion, hors dépôt (requête
`verif-fraicheur.sql`, dont la méthode retenue est reprise par M9). Commandes lancées depuis la
racine du dépôt.

## Q1 — Schéma

- 10 colonnes (dev, 15:39) : `score` int, `level` et `confidence` en `varchar(255)` (pas d'ENUM),
  `criteria_details` json et `recommendation` text obligatoires ; `calculated_at` `timestamp NOT
  NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` ; `created_at`, `updated_at`
  nullables.
  `echo "SELECT GROUP_CONCAT(CONCAT(column_name, ' ', column_type, IF(is_nullable = 'NO', ' NN', ''), IF(column_default IS NOT NULL, CONCAT(' =', column_default), ''), IF(extra <> '', CONCAT(' [', extra, ']'), '')) ORDER BY ordinal_position SEPARATOR ' | ') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'opportunity_scores';" | $DB`
  ```
  id bigint unsigned NN [auto_increment] | company_id bigint unsigned NN | score int NN | level varchar(255) NN | confidence varchar(255) NN | criteria_details json NN |
  recommendation text NN | calculated_at timestamp NN =CURRENT_TIMESTAMP [DEFAULT_GENERATED on update CURRENT_TIMESTAMP] | created_at timestamp | updated_at timestamp
  ```
- Index (dev, 15:39) : unique `company_id`, `(company_id, score)` (dont `company_id` unique est déjà
  le préfixe), `score`, `level`, `confidence` ; clé étrangère `company_id` → `companies`
  `ON DELETE CASCADE`. Index et clés de prod non mesurés (M7). (Corrigé par la prod : index, clé
  étrangère et empreinte des colonnes identiques à la dev, `$Q` l. 10-15, 41 et 45 ; dernière
  section.)
  `echo "SELECT index_name, IF(non_unique = 0, 'unique', ''), GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'opportunity_scores' GROUP BY index_name, non_unique; SELECT constraint_name, referenced_table_name, delete_rule FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() AND table_name = 'opportunity_scores';" | $DB`
  ```
  opportunity_scores_company_id_score_index  company_id,score | opportunity_scores_company_id_unique unique company_id
  opportunity_scores_confidence_index confidence | opportunity_scores_level_index level | opportunity_scores_score_index score | PRIMARY unique id
  opportunity_scores_company_id_foreign  companies  CASCADE
  ```
- Prod (M1) : même `calculated_at`, `ON UPDATE` compris ; MySQL 8.4.13 et
  `explicit_defaults_for_timestamp` à 1, comme la dev (8.4.11).
  `sed -n '7,9p;17,18p' $P` ; `sed -n '18,19p' $D`
  ```
  opportunity_scores	calculated_at	timestamp	0	CURRENT_TIMESTAMP	1
  opportunity_scores	created_at	timestamp	1	NULL	0
  opportunity_scores	updated_at	timestamp	1	NULL	0
  8.4.13	1	SYSTEM	UTC    (prod)
  8.4.11	1	SYSTEM	UTC    (dev)
  ```
- Aucune migration ne déclare ce défaut ni l'`ON UPDATE` : `timestamp('calculated_at')` nu.
  `sed -n 22p database/migrations/2025_12_10_150511_create_opportunity_scores_table.php`
  ```
  $table->timestamp('calculated_at');
  ```
- Trois migrations, jamais modifiées après leur ajout ; lots 7, 17 et 19 en dev. Écart A/B
  tranché : A disait `2026_03_16_000000_add_missing_indexes` réécrite deux fois après sa création
  (`cf52bc7`, `6c2dcc7`), d'où un index `confidence` peut-être absent d'une base plus ancienne ; B,
  que `git log --follow` remontait des copies d'autres fichiers. B a raison : `--follow` suit deux
  copies (`C052`, `C057`), et sans `--follow` le fichier n'a qu'un commit.
  `for f in $(git grep -l -E "(create|table)\('opportunity_scores'" -- database/migrations); do echo "$(basename $f .php): ajout $(git log --diff-filter=A --format='%h %ad' --date=short -- $f | tail -1) | modifs $(git log --diff-filter=M --format='%h %ad' --date=short -- $f | tr '\n' ' ')"; done` ;
  `git log --follow --name-status --format='%h %ad' --date=short -- database/migrations/2026_03_16_000000_add_missing_indexes.php` ;
  `git log --format='%h %ad' --date=short -- database/migrations/2026_03_16_000000_add_missing_indexes.php` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration REGEXP 'opportunity_scores|performance_indexes\$|missing_indexes';" | $DB` (15:40)
  ```
  2025_12_10_150511_create_opportunity_scores_table: ajout 8ac73ac 2025-12-10 | modifs
  2026_03_06_100003_add_performance_indexes: ajout 9c099d2 2026-03-06 | modifs
  2026_03_16_000000_add_missing_indexes: ajout a61da44 2026-03-16 | modifs
  a61da44 2026-03-16  C052 …/2026_03_16_162747_add_geocoding_to_companies_table.php → …/2026_03_16_000000_add_missing_indexes.php
  6c2dcc7 2026-03-16  C057 …/2026_03_06_000002_drop_employees_count_from_companies_table.php → …/2026_03_16_162747_add_geocoding_to_companies_table.php
  a61da44 2026-03-16   (sans --follow)
  2025_12_10_150511_create_opportunity_scores_table 7 | 2026_03_06_100003_add_performance_indexes 17 | 2026_03_16_000000_add_missing_indexes 19
  ```
- Cause de l'`ON UPDATE` (supposé : comportement documenté de MySQL 5.7, non rejoué) : la table est
  créée le 2025-12-10, quand le `docker-compose.yml` de dev utilise `mysql:5.7` (du 2025-11-30 au
  2026-03-02) ; avec `explicit_defaults_for_timestamp` à OFF, défaut de 5.7, la première colonne
  `TIMESTAMP NOT NULL` d'une table reçoit `DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`.
  La prod a reçu ce schéma par un dump de la base locale (procédure de `DEPLOY.md`) : sa première
  ligne date du 2025-12-10 15:09:30, avant le premier `docker-compose.prod.yml` (2025-12-21,
  `mysql:8.0`). Même cause supposée que `scan_histories.started_at` (`scan_histories.md`, Q1).
  Contre-épreuve : `vendeur_scores`, créée le 2026-05-21 sous 8.0 par la même déclaration de
  colonne, n'a ni défaut ni `ON UPDATE` (`vendeur_scores.md`, Q1). (Renforcé par la prod : la table
  de prod a été créée le 2026-03-17 à 10:04:13, après ses premières lignes du 2025-12-10, donc
  recréée par un import, supposé ce dump ; `vendeur_scores`, créée en prod par sa migration le
  2026-05-26 à 13:33:11, n'a pas l'`ON UPDATE` ; `$Q` l. 52 et 56 ; dernière section.)
  `for c in $(git log --format='%h' -G'image: mysql' -- docker-compose.prod.yml docker-compose.yml); do echo "$c $(git log -1 --format=%ad --date=short $c) prod:$(git show $c:docker-compose.prod.yml 2>/dev/null | grep -o -E 'image: mysql:[0-9.]+' | head -1 | cut -d: -f3) dev:$(git show $c:docker-compose.yml 2>/dev/null | grep -o -E 'image: mysql:[0-9.]+' | head -1 | cut -d: -f3)"; done` ;
  `grep -n -i 'dump' DEPLOY.md | head -1` ; `grep '^opportunity_scores' $R | grep -o '"created_at":\[[^]]*\]'`
  ```
  ef773c6 2026-10-16 prod:8.4 dev:8.4 | b76d929 2026-10-16 prod:8.0 dev:8.4 | d1d7655 2026-03-02 prod:8.0 dev:8.0
  685b7c7 2025-12-21 prod:8.0 dev:5.7 | 9d72ef0 2025-11-30 prod: dev:5.7
  55:Uploader et importer le dump depuis ta machine locale :
  "created_at":["2025-12-10 15:09:30","2026-10-19 22:00:01"]
  ```
- Table de dev recréée par la restauration du 2026-08-17 ; identifiants 1 à 44622 contigus, compteur
  à 44623 : aucune ligne supprimée en dev depuis (dev, 15:34).
  `echo "SELECT MIN(id), MAX(id), COUNT(*) FROM opportunity_scores; SELECT auto_increment, create_time FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'opportunity_scores';" | $DB`
  ```
  1	44622	44622
  44623	2026-08-17 15:08:00
  ```

## Q2 — Modèle

- `app/Models/OpportunityScore.php` : pas de `$table` (nom par convention) ; `$fillable` = 7
  colonnes dont `calculated_at` ; `$casts` : `criteria_details` en `array`, `calculated_at` en
  `datetime` ; relation `company()` ; portées `byLevel()` et `minScore()`, jamais appelées ;
  accesseurs `level_label` et `confidence_label` (exports, tops) ; ni `SoftDeletes` ni `booted()`.
  `Company::opportunityScore()` est un `hasOne`, sérialisé `opportunity_score`.
  `sed -n '13,26p' app/Models/OpportunityScore.php` ; `sed -n 132,135p app/Models/Company.php` ;
  `git grep -n -e 'byLevel(' -e 'minScore(' -e '->byLevel' -e '->minScore' -- app resources/js routes tests`
  ```
  'company_id','score','level','confidence','criteria_details','recommendation','calculated_at'
  'criteria_details' => 'array', 'calculated_at' => 'datetime'
  return $this->hasOne(OpportunityScore::class);
  (vide)
  ```
- `Company` est en soft delete et son `booted()` ne supprime pas le score : un score ne disparaît
  qu'au `forceDelete()` de l'entreprise, par la clé étrangère (Q3, W4).
- Valeurs : `level` = `NiveauOpportunite::fromScore()` (bornes 75, 65, 55), `confidence` = `high`,
  `medium` ou `low`. Dev : 4 niveaux et 3 confiances, aucun niveau hors de ses bornes, scores de 38
  à 100 (relevé B, 14:33 ; relevé A, 14:30).
  `sed -n 18,33p app/Support/NiveauOpportunite.php` ;
  `echo "SELECT COUNT(*), SUM(NOT (level <=> CASE WHEN score >= 75 THEN 'excellent' WHEN score >= 65 THEN 'good' WHEN score >= 55 THEN 'medium' ELSE 'low' END)), MIN(score), MAX(score) FROM opportunity_scores; SELECT level, COUNT(*), MIN(score), MAX(score) FROM opportunity_scores GROUP BY level; SELECT confidence, COUNT(*) FROM opportunity_scores GROUP BY confidence;" | $DB`
  ```
  SEUIL_EXCELLENT = 75; SEUIL_GOOD = 65; SEUIL_MEDIUM = 55
  44622	0	38	100
  excellent 7800 75 100 · good 11652 65 74 · low 9073 38 54 · medium 16097 55 64
  high 30503 · low 3142 · medium 10977
  ```
- Écart avec le schéma : le modèle traite `calculated_at` comme une donnée que l'application écrit,
  alors que MySQL la réécrit à toute mise à jour qui ne la pose pas (Q1, Q3 W2 et W3, Q8 (3)).
- La fabrique `OpportunityScoreFactory` note aux anciennes bornes (75, 60, 40) avec des clés de
  critères (`secteur`, `sante`…) que le code n'écrit pas ; elle ne sert qu'à `DevDataSeeder` (refusé
  hors `local` et `testing`) et aux tests (B seul ; vérifié).
  `sed -n 14,31p database/factories/OpportunityScoreFactory.php` ; `git grep -n -e 'OpportunityScore::factory' -- database tests` ; `sed -n 27,30p database/seeders/DevDataSeeder.php`
  ```
  $score >= 75 => 'excellent', $score >= 60 => 'good', $score >= 40 => 'medium', default => 'low',
  'secteur' => […], 'sante' => […], 'taille' => […], 'fraicheur' => […], 'difficultes' => […],
  database/seeders/DevDataSeeder.php:127 · tests/Feature/DepartementRegroupementTest.php:42 · tests/Feature/Scoring/SelectionScoresTest.php:43
  if (!app()->environment('local', 'testing')) { $this->command->error('DevDataSeeder must only run in local or testing environments. Aborting.'); return; }
  ```

## Q3 — Écrivains

Inventaire : `git grep -n -e 'opportunity_scores' -e 'OpportunityScore\b' -e 'opportunityScore' -- app routes bootstrap`
(écritures : `CalculateOpportunityScoresCommand.php:104`, `RecalculateScoresWithFinancials.php:82`,
`RecomputeOpportunityLevelsCommand.php:37`) ; aucune écriture SQL brute (relevé B :
`git grep -n -i -E "(insert into|update|delete from|replace into|truncate)( table)? +\`?(opportunity_scores|…)\b" -- app routes bootstrap database ':!database/audit'` vide).

- W1 — `scoring:calculate`, cron quotidien à 00:00 Paris, sans option, `withoutOverlapping()` (1440
  min) : cibles (`is_target`, non supprimées par le `SoftDeletes` de `Company`) sans score
  (`doesntHave`), parcourues par `chunk(200)` ; `updateOrCreate` sur `company_id` de `score`,
  `level`, `confidence`, `criteria_details`, `recommendation` et `calculated_at = now()` (Eloquent
  pose `updated_at`) ; une exception est attrapée et seulement affichée, la cible reste sans score ;
  purge des 5 clés de `CacheKeys::ALL_SCORE_DEPENDENT`. `--force` retire `doesntHave` ; aucun cron
  ne le passe.
  `sed -n '41,57p;92p;99,124p;133,135p' app/Console/Commands/CalculateOpportunityScoresCommand.php` ; `sed -n '40,52p' bootstrap/app.php`
  ```
  $query = Company::query() ->where('is_target', true) ->with([ 'difficultyReasons', 'procedureTimeline', 'financialData', ]);
  if (!$this->option('force')) { $query->doesntHave('opportunityScore'); }
  $query->chunk(200, function ($companies) use ($scorer, &$stats, $bar, $limit) {
  $company->opportunityScore()->updateOrCreate( ['company_id' => $company->id], [ 'score' => …, 'calculated_at' => now(), ] );
  } catch (\Throwable $e) { $stats['errors']++; $this->error("\nErreur pour {$company->name} (ID: {$company->id}): {$e->getMessage()}"); }
  foreach (CacheKeys::ALL_SCORE_DEPENDENT as $key) { Cache::forget($key); }
  //    `withoutOverlapping()` nu vaut 1440 min : accepté sur les tâches QUOTIDIENNES
  $schedule->command('scoring:calculate') ->dailyAt('00:00') ->timezone('Europe/Paris') ->withoutOverlapping() ->runInBackground()
  ```
- `chunk()` pagine par `OFFSET` (`(page − 1) × 200`) et relance la requête à chaque page, triée par
  `companies.id` (`enforceOrderBy`) ; chaque cible notée sort de la sélection `doesntHave`, donc la
  page suivante saute 200 cibles. Une passe note ainsi les lots impairs : 200 cibles si 200 à 400
  attendent, 262 sur 462, 600 sur 1000 (simulation du relevé B). Une cible en erreur reste dans la
  sélection et décale aussi les pages. Preuve sur la dev : Q5.
  `sed -n '38,77p' vendor/laravel/framework/src/Illuminate/Database/Concerns/BuildsQueries.php | grep -E 'offset = |->offset|while'` ;
  `grep -n -A3 'protected function enforceOrderBy' vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php`
  ```
  $offset = (($page - 1) * $count) + (int) $skip;   $results = $this->offset($offset)->limit($limit)->get();   } while ($countResults == $count);
  if (empty($this->query->orders) && empty($this->query->unionOrders)) { $this->orderBy($this->model->getQualifiedKeyName(), 'asc'); }
  ```
- W2 — `scoring:recompute-levels` (manuel ; `CLAUDE.md` l'impose après tout déplacement de borne de
  `NiveauOpportunite`) : `DB::table('opportunity_scores')->update(['level' => CASE…])` sur les
  lignes dont le niveau ne suit plus les bornes, sans `calculated_at` ni `updated_at` : seul `ON
  UPDATE` réécrit alors `calculated_at` (Q8 (3)). Sans ligne à reclasser, elle n'écrit rien. Elle
  écrit aussi `vendeur_potentiels.opportunity_level`.
  `sed -n '36,39p;84p;88,94p' app/Console/Commands/RecomputeOpportunityLevelsCommand.php` ; `grep -n 'recompute-levels' CLAUDE.md`
  ```
  'opportunity_scores' => ['score', 'level'], 'vendeur_potentiels' => ['opportunity_score', 'opportunity_level'],
  $aReclasser = DB::table($table)->whereRaw("NOT ({$colonneNiveau} <=> ({$case}))")->count();
  if ($dryRun || $aReclasser === 0) { return $aReclasser; }
  DB::table($table) ->whereRaw("NOT ({$colonneNiveau} <=> ({$case}))") ->update([$colonneNiveau => DB::raw($case)]);
  75:  `scoring:recompute-levels` et la même borne dans `LEVEL_THRESHOLDS` (`resources/js/lib/utils.ts`).
  ```
- W3 — `scores:recalculate-with-financials` (manuel, créée le 2025-12-11 par `404921b`) :
  entreprises à comptes `pappers`, `update(['score' => …, 'level' => …])` par Eloquent : `updated_at`
  posé, `calculated_at` réécrit par l'`ON UPDATE`, `criteria_details` et `recommendation`
  inchangés ; le nouveau score est l'ancien plus un bonus, si bien que la rejouer cumule les bonus
  (A seul ; vérifié). Aucune ligne `pappers` en prod : elle ne trouve rien aujourd'hui.
  `grep -n -E "whereHas|pappers|opportunityScore->update|newScore = |\\\$score = " app/Console/Commands/RecalculateScoresWithFinancials.php` ;
  `git log --follow --format='%h %ad %s' --date=iso -- app/Console/Commands/RecalculateScoresWithFinancials.php | tail -1` ; `sed -n 12,14p $E`
  ```
  30: ->whereHas('financialData', function($q) {   31: $q->where('source', 'pappers');
  82: $company->opportunityScore->update([   128: $score = $company->opportunityScore?->score ?? 0;   172: $newScore = min(100, max(0, $score + $bonusPoints));
  404921b 2025-12-11 20:21:38 +0100 enrichissement des donnes avec papers
  EN4	datainfogreffe	308328 … | EN4	inpi	44709 …
  ```
- W4 — `companies:purge --days=90` (le 1er du mois à 03:30 Paris) : `forceDelete()` des entreprises
  retirées depuis 90 jours ; la clé étrangère supprime leur score. Aucune entreprise retirée en
  prod (`$R`, `companies`, relevé B).
  `grep -n -e 'onlyTrashed' -e 'forceDelete' app/Console/Commands/PurgeDeletedCompaniesCommand.php` ; `sed -n 510,511p bootstrap/app.php`
  ```
  28: $query = Company::onlyTrashed()->where('deleted_at', '<', $threshold);   42: $company->forceDelete();
  $schedule->command('companies:purge --days=90') ->monthlyOn(1, '03:30')
  ```
- W5 — `DevDataSeeder` et la fabrique (Q2), en `local` et `testing` seulement. Aucun autre
  écrivain : `OpportunityScorer` n'a qu'un appelant (W1), ni route, ni job, ni observateur.
  `git grep -n -e 'OpportunityScorer' -- app | grep -v 'Services/Scoring'`
  ```
  app/Console/Commands/CalculateOpportunityScoresCommand.php:6 · :35 (seul appelant)
  ```

## Q4 — Lecteurs

Tous lisent `score`, `level` ou `confidence` ; `criteria_details`, `recommendation` et
`calculated_at` ne sont lus que par la fiche entreprise.
`git grep -n -e 'criteria_details' -e 'recommendation' -e '\.calculated_at' -- resources/js app/Http app/Repository | grep -v -i vendeur`
→ `OpportunityScoreCard.tsx:17, 25, 132, 161, 167, 173` et `types/index.ts:49, 57`.

- L1 — Fiche `/entreprise/{siren}` : `CompanyController::show()` charge `opportunityScore` dans la
  prop `company` ; `OpportunityScoreCard` affiche score, niveau, confiance, le détail de chaque
  critère et « Calculé le … à … » depuis `calculated_at`. Sans cache.
  `sed -n 77,82p app/Http/Controllers/Company/CompanyController.php` ; `grep -n -E 'criterion\.details|calculated_at' resources/js/components/company/OpportunityScoreCard.tsx`
  ```
  $company = Company::where('siren', $siren) ->with([ 'bodaccAnnouncements' => …, 'opportunityScore', ])
  151: <p className="mt-0.5 text-xs text-muted-foreground truncate">{criterion.details}</p>
  167: {new Date(score.calculated_at).toLocaleDateString('fr-FR', {   173: {new Date(score.calculated_at).toLocaleTimeString('fr-FR', {
  ```
- L2 — Liste Opportunités (`/opportunites`, page `Entreprises`) et son export : `GET /api/opportunites`
  et `GET /api/opportunites/export` → `CompanyRepository::getPaginatedOpportunities()` : entreprises
  scorées (`whereHas`), ou toutes les cibles pour la carte (`include_unscored`) ; filtres
  `score_min`, `score_max`, `level` ; tri par score départagé par `siren` ; export : score, niveau,
  confiance ; KPI `stats` = `getOpportunitiesStats()` (cache `opportunities.stats`, 1800 s, sans
  réchauffage).
  `sed -n '254,271p;445,453p' app/Repository/CompanyRepository.php` ; `sed -n '174,176p' app/Http/Controllers/OpportunitiesController.php`
  ```
  if (! empty($filters['include_unscored'])) { $query->where('is_target', true); } else { $query->whereHas('opportunityScore'); }
  $query->join('opportunity_scores', …)->orderBy('opportunity_scores.score', $sortOrder)->orderBy('companies.siren')
  $company->opportunityScore->score ?? '', ->level_label ?? '', ->confidence ?? '',
  ```
- L3 — Tableau de bord Reprise `/tableau-de-bord` : `getDashboardStats()` (scorées, moyenne,
  `excellent`, `good`) et top 10 `getDashboardTopOpportunities()` → `getTopOpportunities(10)`, trié
  par score seul, sans départage ; caches `dashboard.stats` et `dashboard.top_opportunities_v2`
  (5400 s, réchauffés toutes les 30 min par `dashboard:warm`) ; `is_favorite` injecté hors cache.
  `sed -n 27,37p app/Repository/CompanyRepository.php` ; `git grep -n -e 'getTopOpportunities' -- app`
  ```
  ->whereHas('opportunityScore') ->with(['opportunityScore', 'valuation']) ->join('opportunity_scores', …) ->orderByDesc('opportunity_scores.score') ->limit($limit)
  CompanyRepository.php:107 (dashboard) · AnalyticsRepository.php:74 (Analytics) · CalculateOpportunityScoresCommand.php:163 (top 5 affiché)
  ```
- L4 — `/analytics` : `getAnalyticsIndexData()` (`total_scored`, `avg_score` sur toute la table,
  répartition par niveau, tranches, confiance, tops secteurs et départements « score ≥ 60 », carte
  par département, top NAF), cache `analytics.index` (5400 s, `analytics:warm`) et
  `analytics.top_naf_codes.v4` (3600 s). Le top 10 `getTopOpportunitiesData()` (cache
  `analytics.top_opportunities_v2`, réchauffé) est passé à la page avec `is_favorite`, mais la page
  ne l'affiche pas (B seul pour les favoris ; vérifié pour tout le top 10). Les tops départements
  prennent `SUBSTRING(postal_code, 1, 2)` : l'outre-mer y tient sous `97`.
  `sed -n '43,50p;139,163p' app/Repository/AnalyticsRepository.php` ; `grep -n 'score 60+' resources/js/pages/Analytics.tsx` ;
  `git grep -n -e 'topOpportunities' -- resources/js` ; `grep -c -i -E 'favori|is_favorite' resources/js/pages/Analytics.tsx`
  ```
  'total_scored' => OpportunityScore::count(),   'avg_score' => round(OpportunityScore::avg('score'), 1),
  142: ->where('opportunity_scores.score', '>=', 60)   161: ->where('opportunity_scores.score', '>=', 60)
  163: ->selectRaw('SUBSTRING(companies.postal_code, 1, 2) as department, …
  597: de reprises qualifiées (score 60+). Basé sur   617: {data.count} reprises qualifiées (score 60+)
  resources/js/pages/Dashboard.tsx:23, 26, 28, 176, 178   (aucun fichier d'Analytics)
  0
  ```
- L5 — Carte d'accueil `/` : tableau et export de la couche Reprises (`include_unscored` : toute
  cible, score « — » sinon) ; marqueurs `GET /api/analytics/companies-map` (`getCompaniesMap`, tri
  par score, cache 1 h), appelés par la carte d'accueil et par la carte d'Analytics. Écart A/B
  tranché : A les plaçait sous la carte d'accueil, B sous Analytics ; les deux pages l'appellent.
  La couche agrégée (`carte.opportunites_dept_famille.v4`) ne lit pas la table.
  `sed -n 882,883p app/Http/Controllers/CarteController.php` ; `git grep -n -e 'analytics/companies-map' -- resources/js | cut -c1-110`
  ```
  'score' => $c->opportunityScore?->score,   'level' => $c->opportunityScore?->level,
  resources/js/components/analytics/GeographicMap.tsx:189: apiEndpoint = '/api/analytics/companies-map',
  resources/js/components/carte/HomeMap.tsx:682: ? '/api/analytics/companies-map'
  ```
- L6 — Module Cessions : fiche cession (`CessionsRepository.php:1610-1618`, score et niveau),
  liste et export Entreprises (`EntreprisesController.php:66, 156`), analyse sectorielle
  (`CessionsRepository.php:182-185`, reprises et score moyen par famille, cache
  `analyse_sectorielle.v12.*`, 93600 s, `cessions:warm-analyse`), `GET /api/module-cessions/stats`
  (`StatsController.php:188`, sans appelant front, `rcs_changes_2025.md`, Q4 R4). (Corrigé après
  relecture (1) : cette lecture est dans `buildVueEnsembleData()`, qui sert la donnée `vue_ensemble`
  du tableau de bord Cessions et `GET /api/module-cessions/vue-ensemble`, en cache
  `module_cessions_vue_ensemble_{year}` de 600 s ; ses comptes de scores ne sont pas affichés.)
- L7 — Module Vendeur : `vendeur_potentiels.opportunity_score` et `opportunity_level`, copiés à la
  reconstruction (`RebuildVendeurPotentielsCommand.php:154-155, 165`) ; fiche vendeur en direct
  (`VendeurRepository.php:392, 540`).
- L8 — Recherche `GET /api/lookup` (widget du tableau de bord) et Mes données (`/mes-donnees`) :
  score, niveau, confiance (`CompanyLookupController.php:129, 161, 237-240` ;
  `MesDonneesController.php:38, 240-243`).
- L9 — Admin : `COUNT(*)` pour « Scores M&A calculés », « Score M&A calculé » rapporté aux cibles,
  et dénominateur de « Valorisation calculée » ; cache `admin.status.aggregates` (600 s, réchauffé
  toutes les 4 min).
  `sed -n '149p;193p;215p;220,221p' app/Services/AdminStatusService.php`
  ```
  UNION ALL SELECT 'opportunity_scores', COUNT(*) FROM opportunity_scores
  ['table' => 'opportunity_scores', 'label' => 'Scores M&A calculés', …
  $scored   = $tableCounts['opportunity_scores'] ?? 0;
  ['label' => 'Score M&A calculé', 'value' => $scored, 'total' => $isTarget, …   ['label' => 'Valorisation calculée', … 'total' => max(1, $scored), …
  ```
- L10 — Commandes : `valuation:calculate --min-score`, `enrich:top-opportunities`,
  `enrich:infogreffe`, `analyze:financial-patterns` (filtres par score, manuelles), et le top 5
  affiché en fin de W1 (inventaire de Q3).
- Tests : `SelectionScoresTest` fige « un score ancien n'est jamais refait » et « aucune passe
  `--force` planifiée » ; `NiveauSqlParityTest`, `ScorersGoldenTest`, `EffectifsTest`. Aucun test
  ne crée plus de 200 cibles : le saut de lots n'est pas couvert.
  `grep -n 'public function test' tests/Feature/Scoring/SelectionScoresTest.php | cut -c1-100`
  ```
  40: test_scoring_calculate_garde_aujourd_hui_un_score_ancien
  60: test_le_planning_n_a_aujourd_hui_aucune_passe_force_de_scoring_calculate
  ```

## Q5 — Fraîcheur

- Un seul cron, W1 à 00:00 Paris, sans `--force` : un score existant n'est jamais recalculé, alors
  que quatre critères lisent des données qui changent : la fraîcheur (`now()`), la taille
  (`effectifs`), l'état (`health_status`) et la gravité (nombre de raisons). (Corrigé après
  relecture (2) : cinq, le secteur lisant `companies.naf_code` (`SectorCriterion.php:21-37`), que
  réécrivent la synchronisation (`CompanyRepository.php:615`), l'Annuaire
  (`AnnuaireEntreprisesService.php:166`) et l'import DataInfogreffe
  (`ImportDatainfogreffeChiffresClesCommand.php:223`) ; prod : M17, section du 2026-10-25.)
  `grep -n "command('scoring:calculate" bootstrap/app.php` ; `grep -n 'now()' app/Services/Scoring/Criteria/TimelineCriterion.php` ;
  `grep -n -E 'effectifs|health_status|difficultyReasons\(\)->count' app/Services/Scoring/Criteria/SizeCriterion.php app/Services/Scoring/Criteria/HealthCriterion.php app/Services/Scoring/Criteria/DifficultyCriterion.php | cut -c1-120`
  ```
  46:        $schedule->command('scoring:calculate')
  45:        $monthsSince = $eventDate->diffInMonths(now());
  SizeCriterion.php:16: $effectifs = $company->effectifs ?? 0;   HealthCriterion.php:81: $status = $company->health_status ?? 'unknown';
  DifficultyCriterion.php:16: $reasonsCount = $company->difficultyReasons()->count();
  ```
- Saut d'un lot sur deux, prouvé en dev sur deux passes. Le 2026-10-20 (22:00), 1000 cibles
  attendaient : les lots 1, 3 et 5 sont notés (600), les lots 2 et 4 sautés (400). Le 2026-10-22
  (22:00), les 400 sautées et 62 cibles nouvelles attendent (462, le compte de D1d) : lots 1 et 3
  notés (262), lot 2 sauté (200). Les 200 cibles qui restent sans score (ids 354379 à 354778) ont été
  sautées deux fois. Aucune cible n'a été créée en dev depuis le 2026-10-22 09:03:16 (dev, 15:25).
  `echo "SELECT jour, COUNT(*), MIN(id), MAX(id) FROM (SELECT c.id, COALESCE(DATE_FORMAT(o.calculated_at, '%Y-%m-%d'), 'sans score') AS jour, ROW_NUMBER() OVER (ORDER BY c.id) - ROW_NUMBER() OVER (PARTITION BY COALESCE(DATE_FORMAT(o.calculated_at, '%Y-%m-%d'), 'sans score') ORDER BY c.id) AS bloc FROM companies c LEFT JOIN opportunity_scores o ON o.company_id = c.id WHERE c.is_target = 1 AND c.deleted_at IS NULL AND (o.calculated_at >= '2026-10-20' OR o.id IS NULL)) t GROUP BY jour, bloc ORDER BY MIN(id);" | $DB` ;
  `echo "WITH lot AS (SELECT c.id, IF(os.id IS NULL, 'sans_score', 'score_22') AS etat FROM companies c LEFT JOIN opportunity_scores os ON os.company_id = c.id WHERE c.is_target = 1 AND c.deleted_at IS NULL AND (os.id IS NULL OR DATE(os.calculated_at) = '2026-10-22')), rang AS (SELECT id, etat, ROW_NUMBER() OVER (ORDER BY id) AS r FROM lot) SELECT FLOOR((r - 1) / 200) + 1, etat, COUNT(*), MIN(id), MAX(id) FROM rang GROUP BY 1, 2 ORDER BY 1; SELECT MAX(created_at) FROM companies WHERE is_target = 1;" | $DB` (15:25)
  ```
  2026-10-20  20 + 9 + 171 = 200 (ids 10846 → 354181)     lot 1 du 20
  2026-10-22  3 + 1 + 196 (181917 → 354378) · sans score 4 (354379 → 354382)     lot 2 du 20, sauté ; lot 1 du 22
  2026-10-20  200 (354383 → 354582)                        lot 3 du 20
  sans score  196 (354583 → 354778) · 2026-10-22 4 (354779 → 354782)     lot 4 du 20, sauté ; lot 2 du 22, sauté
  2026-10-20  200 (354783 → 354983)                        lot 5 du 20
  2026-10-22  58 (354984 → 355054)                         cibles nouvelles, lot 3 du 22
  1 score_22 200 (181917 → 354378) | 2 sans_score 200 (354379 → 354778) | 3 score_22 62 (354779 → 355054)
  2026-10-22 09:03:16
  ```
  Les 4 cibles d'ids anciens notées le 22 (181917 à 237986) n'étaient pas dans la sélection du 20
  (supposé : devenues cibles entre les deux passes). Les 200 sans score ont été créées les
  2026-10-12 et 13 : `judicial_recovery` 134, `liquidation` 66 (M8a sur dev).
  `sed -n '/^M8a/p' $F`
  ```
  M8a 2026-10-12 2026-10-13 judicial_recovery 4 354379 354382 0 | M8a 2026-10-13 2026-10-13 judicial_recovery 130 354644 354778 0
  M8a 2026-10-13 2026-10-13 liquidation 57 354583 354753 0 | M8a 2026-10-13 2026-10-20 liquidation 9 354584 354609 0
  ```
- Prod : 371 cibles sans score le 2026-10-24 à 09:53 (CO3 de D1d : 356 `judicial_recovery`, 15
  `liquidation`), alors que la passe de la nuit (2026-10-23 à 22:00) n'a noté que 35 cibles (M4) :
  une file de plus de 200 cibles en aurait noté 200 au moins. Les 371 ne sont donc pas une file en
  attente de cette passe (déduit du mécanisme) : cibles qualifiées après elle (`bodacc:scan` est
  passé le 2026-10-24 à 09:11:39, CO2), ou cibles en erreur chaque nuit (exception attrapée, non
  journalisée, Q3), qui décalent les pages ; non départagé (M8). Les comptes de prod des 10 au 14
  octobre (200, 333, 200, 200, 200) sont ceux d'une file de 200 à 400 cibles, 533 le 11, traitée un
  lot sur deux, et les suivants (140, 117, 22…) ceux d'une file entièrement traitée (supposé : déduit
  du mécanisme, M8b le prouve en prod). (Corrigé par la prod : à 16:38 UTC, 344 des 371 cibles sans
  score ont été créées le 2026-10-24, après la dernière passe, et les 27 autres, créées le
  2026-05-26 (7) et le 2026-08-20 (20), ont été synchronisées le 2026-10-24 (M8a, `$Q` l. 58-61) ;
  aucune n'a été sautée : la file de la passe du 2026-10-23, qui a noté 35 cibles, comptait au plus
  35 + 27 = 62 cibles, une seule page (déduit). Les 27 sont qualifiées par le scan du jour ou en
  erreur à chaque passe : supposé le scan (synchronisées ce jour-là), le journal des erreurs
  n'existant pas (Q3). Le saut est prouvé en prod pour la passe du 2026-10-11 : les cibles d'ids
  627930 à 628129 (193 + 7), prises entre deux blocs notés ce soir-là (627762 à 627929 et 628130 à
  628262), ont attendu le 12 et le 13 (M8b, `$Q` l. 73-76) ; 200 + 133 = 333, le compte du 11.
  Prochaine passe, le 2026-10-24 à 22:00 : 371 cibles au moins en file, les 200 premières
  traitées, les 171 autres laissées à la nuit suivante (déduit du mécanisme). Dernière section.)
  (Corrigé par la prod : la passe du 2026-10-24 à 22:00 UTC a noté 200 cibles, 48335 scores le
  2026-10-25 à 03:52 UTC contre 48135, seule `scoring:calculate` créant des scores ; au moins 171
  attendent encore (déduit). Aucune cible de sa première page n'a échoué : 27 erreurs l'auraient
  ramenée à 173 cibles notées, sauf file d'exactement 400 (déduit du code) ; les 27 plus anciennes, en tête
  de cette page par leur id, ne sont donc pas en erreur à chaque passe (supposé : une erreur se
  répète d'une passe à l'autre) ; reste supposée leur qualification par le scan du jour. M17, M20a,
  `$T` l. 4 et 33 ; section du 2026-10-25.)
  `sed -n '94,96p' $E` ; `sed -n 92p $E` ; `sed -n '68,81p' $P`
  ```
  CO3	collective_procedure	1230 … 0 | CO3	judicial_recovery	16189 … 356 | CO3	liquidation	31087 … 15
  CO2	7	1	judicial_recovery	bodacc	2026-10-24 09:11:39	70	good	2026-08-20 13:16:19	11943	48135	0	0
  opportunity_scores 2026-10-10 200 · 10-11 333 · 10-12 200 · 10-13 200 · 10-14 200 · 10-15 140 · 10-16 117 · 10-17 22 · 10-18 28 · 10-19 7 · 10-20 31 · 10-21 12 · 10-22 13 · 10-23 35
  ```
- Dernier passage de W1 en dev : 2026-10-22 22:00:02 (`cron_runs`) ; les nuits suivantes n'ont pas
  tourné en dev (supposé : machine éteinte). Aucun écrivain de la table n'a tourné pendant les
  mesures de la fusion (dev, 15:24).
  `echo "SELECT command, status, ran_at FROM cron_runs WHERE ran_at >= '2026-10-22 00:00' AND command NOT REGEXP 'warm' ORDER BY ran_at;" | $DB`
  ```
  scoring:calculate success 2026-10-22 22:00:02 · vendeur:calculate-scores 2026-10-22 22:31:43 · vendeur:rebuild-potentiels 2026-10-22 22:45:36 · valuation:calculate 2026-10-22 23:01:40
  (rien d'autre qui écrive la table jusqu'à 2026-10-24 14:51:18, bodacc:reenrich-cession-naf)
  ```
- Caches qui portent la table : `dashboard.stats`, `dashboard.top_opportunities_v2`,
  `analytics.index`, `analytics.top_opportunities_v2` (5400 s, réchauffés toutes les 30 min),
  `opportunities.stats` (1800 s, sans réchauffage), `analytics.top_naf_codes.v4` (3600 s),
  `admin.status.aggregates` (600 s, toutes les 4 min), caches Cessions (93600 s, 11:45 et 11:50
  Paris), `module_cessions_stats_{year}` (3600 s), et la copie de `vendeur_potentiels` (00:45
  Paris). W1, W2 et `valuation:calculate` purgent les 5 clés de `ALL_SCORE_DEPENDENT`. (Corrigé
  après relecture (1) : le cache de la vue d'ensemble Cessions est
  `module_cessions_vue_ensemble_{year}`, 600 s, non `module_cessions_stats_{year}`. Corrigé après
  relecture (6) : W3 les vide aussi, et W2 vide en plus `vendeur.stats.v7` et `vendeurTop(10)`.)
  `grep -n -A6 'const ALL_SCORE_DEPENDENT' app/Support/CacheKeys.php` ; `grep -n -E 'DASHBOARD_TTL|ANALYTICS_TTL|TTL_SHORT =' app/Support/CacheKeys.php`
  ```
  self::DASHBOARD_STATS, self::DASHBOARD_TOP_OPPORTUNITIES, self::ANALYTICS_INDEX, self::ANALYTICS_TOP_OPPORTUNITIES, self::OPPORTUNITIES_STATS,
  const TTL_SHORT = 1800; · const DASHBOARD_TTL = 5400; · const ANALYTICS_TTL = 5400;
  ```

## Q6 — Historique

- 2025-12-10 (`8ac73ac`) : W1 lit toutes les cibles sans score d'un coup (`get()`), sans saut.
  2026-03-06 (`8ef7bc7`) : passage à `chunk(200)` sur la sélection `doesntHave`, origine du saut
  d'un lot sur deux.
  `git log -p --follow --format='COMMIT %h %ad' --date=short -- app/Console/Commands/CalculateOpportunityScoresCommand.php | grep -E '^COMMIT|^[-+].*(doesntHave|chunk\(|\$query->get\(\))'`
  ```
  COMMIT 8ef7bc7 2026-03-06   -        $companies = $query->get();   +        $query->chunk(200, function ($companies) use ($scorer, &$stats, $bar, $limit) {
  COMMIT 8ac73ac 2025-12-10   +            $query->doesntHave('opportunityScore');   +        $companies = $query->get();
  ```
- Planification : W1 entre le 2026-03-16 dans `app/Console/Kernel.php` (`41ab11d`), passe le
  2026-03-17 dans `bootstrap/app.php` (`eccf77e`), et `3d63a08` vide le `Kernel.php` le même soir ;
  jamais de `--force` depuis. Écart A/B tranché : A citait les trois commits, B le seul `eccf77e` ;
  les deux sont justes, sur deux fichiers.
  `git log --format='%h %ad %s' --date=iso -S"command('scoring:calculate" -- bootstrap/app.php routes/console.php app/Console/Kernel.php | cut -c1-60` ;
  `git show --stat --format='%h' 41ab11d -- app/Console/Kernel.php bootstrap/app.php | tail -1` ; `git show --stat --format='%h' 3d63a08 -- app/Console/Kernel.php bootstrap/app.php | tail -1`
  ```
  3d63a08 2026-03-17 23:44:49 +0100 · eccf77e 2026-03-17 23:25:01 +0100 · 41ab11d 2026-03-16 23:18:44 +0100
  1 file changed, 114 insertions(+), 35 deletions(-)   (41ab11d : app/Console/Kernel.php)
  1 file changed, 2 insertions(+), 182 deletions(-)    (3d63a08 : app/Console/Kernel.php)
  ```
- 2025-12-11 19:18:59 (dev, copie de la prod d'alors, supposé) : 107 scores créés la veille sont
  réécrits sans leurs critères ; `updated_at = calculated_at = 2025-12-11 19:18:59` sur les 107, et
  leur score diffère encore de la somme de leurs critères, de −5 à +10 points. Deux minutes et
  demie plus tard, `404921b` crée W3 : supposé, W3 lancée pendant son écriture. Aucune entreprise
  n'a plus de comptes `pappers`.
  `echo "SELECT COUNT(*), MIN(created_at), MAX(created_at), SUM(created_at < calculated_at) FROM opportunity_scores WHERE updated_at = '2025-12-11 19:18:59';" | $DB` (15:25) ;
  `sed -n '/^M10a/p' $F` (colonne `score_hors_somme_des_criteres`) ; relevé A, 14:31 (écart par valeur)
  ```
  107	2025-12-10 15:10:02	2025-12-10 15:10:17	107
  M10a	44622	0	0	107	100	18	27663	8211
  -5 47 · 2 1 · 3 4 · 5 38 · 7 1 · 8 1 · 10 15   (toutes à 2025-12-11 19:18:59, aucune entreprise à comptes pappers)
  ```
  La somme des maxima des cinq critères vaut 100 : le score doit égaler la somme des points.
  `sed -n 20,27p app/Services/Scoring/OpportunityScorer.php`
  ```
  $sectorCriterion, // 30 points · new SizeCriterion(), // 20 points · new HealthCriterion(), // 25 points · new TimelineCriterion(), // 15 points · new DifficultyCriterion(), // 10 points
  // Total max : 100 points — normalisé sur 100 via ($totalScore / $maxScore) * 100
  ```
- 2026-08-18 : bornes des niveaux passées de 75/60/40 à 75/65/55 (`44cc49b`, 19:40 UTC), W2 créée
  (`7313d00`, 20:40 UTC, « Reste a lancer en PROD »). En dev, le 2026-08-18 à 20:27:46, 15633 lignes
  ont `calculated_at` réécrit sans que `updated_at` bouge (resté du 2025-12-10 au 2026-08-16) :
  7801 de score 60 à 64 passées de `good` à `medium`, 7832 de score 40 à 54 de `medium` à `low`,
  aucune autre ; le reclassement des niveaux par une mise à jour qui ne pose aucune date (supposé :
  W2, seule de ce type, commitée 13 minutes plus tard).
  `echo "SELECT DATE_FORMAT(calculated_at, '%Y-%m-%d %H:%i:%s'), COUNT(*), MIN(updated_at), MAX(updated_at), SUM(score >= 60 AND score < 65 AND level = 'medium'), SUM(score >= 40 AND score < 55 AND level = 'low'), SUM(NOT ((score >= 60 AND score < 65) OR (score >= 40 AND score < 55))) FROM opportunity_scores WHERE calculated_at > updated_at GROUP BY 1;" | $DB` (15:25) ;
  `git show 44cc49b^:app/Services/Scoring/OpportunityScorer.php | grep -n -E "=> '(excellent|good|medium|low)'" | head -4` ;
  `git log -3 --format='%h %ad %s' --date=iso -- app/Console/Commands/RecomputeOpportunityLevelsCommand.php | tail -1` ; `git show -s --format=%B 7313d00 | grep -n PROD`
  ```
  2026-08-18 20:27:46	15633	2025-12-10 15:10:02	2026-08-16 22:00:01	7801	7832	0
  75: $score >= 75 => 'excellent',   76: $score >= 60 => 'good',   77: $score >= 40 => 'medium',
  7313d00 2026-08-18 22:40:56 +0200 fix(scoring): 39,7 % des niveaux stockes ne suivaient plus leurs bornes
  27:⚠️ Reste a lancer en PROD.
  ```
- 2026-08-20 13:16:19 : en prod, toutes les lignes sont recalculées ; c'est la plus petite date de
  `calculated_at` et d'`updated_at` (relevé du 2026-10-20), et celle de l'entreprise id 7. Supposé :
  le `scoring:calculate --force` de `DEPLOY.md` (« 4. Recalculer les scores M&A »), lancé à la main
  après la fusion sur `main` du 2026-08-20 à 10:29 UTC (`a731de4`) ; aucun cron ni `deploy.sh` ne le
  fait. 48135 − 5200 = 42935 scores (89,2 %) en datent, les 5200 autres de leur création (M2).
  (Corrigé par la prod : 42927 scores créés avant le 2026-08-20 ont été recalculés ce jour-là, de
  13:16:19 à 13:20:50 UTC, en 271 s ; les 8 d'écart avec 42935 sont des scores créés le 2026-08-20
  avant le recalcul, ou dont la création et le calcul diffèrent d'une seconde (supposé, non
  départagé) ; M22a, `$T` l. 43.)
  En dev, seuls 2000 scores (ids 1 à 28732) sont recalculés ce jour-là vers 11:22 (relevé B, 14:33).
  `grep '^opportunity_scores' $R | grep -o -E '"(calculated_at|updated_at)":\[[^]]*\]'` ; `sed -n 92p $E` ; `sed -n 20p $P` ;
  `sed -n 246p DEPLOY.md` ; `git log --merges --first-parent main --format='%h %ad %s' --date=iso --since=2026-08-17 --until=2026-08-22 | head -1`
  ```
  "calculated_at":["2026-08-20 13:16:19","2026-10-19 22:00:01"] "updated_at":["2026-08-20 13:16:19","2026-10-19 22:00:01"]
  CO2	7	1	judicial_recovery	bodacc	2026-10-24 09:11:39	70	good	2026-08-20 13:16:19	11943	48135	0	0
  opportunity_scores	48135	48078	0	57	0	5200	252	124.7	0
  docker exec laravel-inertia-app-prod php artisan scoring:calculate --force
  a731de4 2026-08-20 12:29:05 +0200 Merge pull request #122 from MaximeMonnier/preprod
  ```
  Ce recalcul a réécrit les deux dates de chaque ligne : il efface toute trace d'une réécriture par
  l'`ON UPDATE` antérieure. W2 n'a réécrit aucune ligne de prod depuis (0 ligne à `calculated_at`
  après `updated_at`, M2) : lancée avant, jamais, ou après sans ligne à reclasser (Q3, W2). Écart A/B
  tranché : B ne citait pas ce dernier cas ; le code (`$aReclasser === 0`) le permet.
- Libellé du critère fraîcheur à mois décimaux sur toutes les lignes de dev, de la plus ancienne
  (2025-12-10) à la plus récente : `diffInMonths()` rend un décimal sous Carbon 3 (3.15.0, version du
  projet) (B seul ; vérifié).
  `grep -n -A1 '"name": "nesbot/carbon"' composer.lock` ;
  `docker compose exec -T app php -r 'require "vendor/autoload.php"; var_dump(\Carbon\Carbon::parse("2026-08-01")->diffInMonths(\Carbon\Carbon::parse("2026-10-24 15:00:00")));'` ;
  `echo "SELECT JSON_UNQUOTE(JSON_EXTRACT(criteria_details, '\$.\"Fraîcheur de la procédure\".details')) REGEXP 'il y a -?[0-9]+\\\\.[0-9]+ mois', COUNT(*), MIN(LEAST(calculated_at, updated_at)), MAX(LEAST(calculated_at, updated_at)) FROM opportunity_scores GROUP BY 1;" | $DB` (15:33)
  ```
  2378:            "version": "3.15.0",
  float(2.7620967741935485)
  1	44622	2025-12-10 15:10:02	2026-10-22 22:00:02
  « Dernier événement il y a 0.029570765165771 mois - Très récente (< 3 mois) ⭐ »   (dernier score de dev)
  ```
- Depuis le 2026-08-20, aucune règle de calcul n'a changé : seul `5d996dc` touche ces fichiers, pour
  des commentaires.
  `git log --since=2026-08-20 --format='%h %ad %s' --date=short -- config/naf.php resources/naf/familles.json app/Services/Scoring app/Services/Valuation app/Support/NiveauOpportunite.php app/Support/AgeDirigeant.php app/Console/Commands/CalculateOpportunityScoresCommand.php` ;
  `git show 5d996dc -- app/Services/Scoring app/Console/Commands/CalculateOpportunityScoresCommand.php | grep -E '^[-+]' | grep -v -E '^(\+\+\+|---)' | grep -v -E '^[-+]\s*(\*|//|/\*\*|\*/|$)'`
  ```
  5d996dc 2026-09-22 chore(claude): rendre autonomes les commentaires qui renvoyaient vers la doc
  (vide)
  ```

## Q7 — Mesures de prod

- 2026-10-20 : 48044 lignes, 54,03 Mo, toutes les colonnes renseignées. 2026-10-24 : 48135 lignes ;
  `calculated_at` égal à `updated_at` sur 48078, jamais après lui, avant lui d'une seconde sur 57
  (deux `now()` à cheval sur une seconde, supposé ; dev : 27 lignes, 1 s au plus) ; 5200 lignes
  jamais recalculées depuis leur création ; écart création → calcul de 252 jours au plus, 124,7 en
  moyenne ; aucune ligne orpheline, d'entreprise retirée ni en double.
  `grep '^opportunity_scores' $R | cut -c1-100` ; `sed -n '20p;89p' $P` ;
  `echo "SELECT COUNT(*), MAX(TIMESTAMPDIFF(SECOND, calculated_at, updated_at)) FROM opportunity_scores WHERE calculated_at < updated_at;" | $DB` (relevé A, 14:31)
  ```
  25:opportunity_scores	{"lignes":48044,"taille_mo":54.03,"colonnes":{"id":48044,…,"calculated_at":48044,…
  opportunity_scores	48135	48078	0	57	0	5200	252	124.7	0
  opportunity_scores	48135	0	0	0
  27	1   (dev)
  ```
- Par mois de calcul (prod) : 2026-08 43256, 2026-09 3113, 2026-10 1766, aucun avant le
  2026-08-20 ; par mois de création : de 2025-12 (4588) à 2026-10 (1766). Par jour, du 10 au 23
  octobre : Q5.
  `sed -n '38,49p' $P`
  ```
  opportunity_scores calcul 2026-08 43256 | 2026-09 3113 | 2026-10 1766
  creation 2025-12 4588 | 2026-03 23403 | 2026-04 6358 | 2026-05 2153 | 2026-06 2228 | 2026-07 2674 | 2026-08 1852 | 2026-09 3113 | 2026-10 1766
  ```
- Dev, pour comparer (M2 et M3 de 14:17) : 44622 lignes ; 15633 calculs en avance sur `updated_at`,
  de 21705464 s au plus (251 jours) ; 26859 jamais recalculés ; mois du calcul de 2025-12 à 2026-10.
  `sed -n '21p;37,44p' $D`
  ```
  opportunity_scores	44622	28962	15633	27	0	26859	252	63.5	21705464
  calcul 2025-12 1323 | 2026-03 12426 | 2026-04 3886 | 2026-05 1981 | 2026-06 2047 | 2026-07 2245 | 2026-08 19070 (15633 en avance) | 2026-10 1644
  ```
- Mesures de D1d qui portent la table (prod, 2026-10-24) : entreprise au SIREN vide notée 70 `good`,
  11943 scores au-dessus d'elle (CO2) ; 371 cibles sans score (CO3) ; 24812 scores à la note de
  taille de 5 points pour 25252 entreprises à effectif 0, 412 à cette note alors que l'effectif est
  aujourd'hui renseigné, 2339 + 1982 = 4321 scores antérieurs à la dernière synchronisation de leur
  entreprise (CO5).
  `sed -n '99,101p' $E`
  ```
  mesure	effectifs_0	scores	note_taille_5	calcul_avant_derniere_synchro	bon_ou_excellent
  CO5	0	22883	412	2339	13616
  CO5	1	25252	24812	1982	6219
  ```
- L'écart de D1d entre la prod (4321 scores antérieurs à la dernière synchronisation sur 48135, 9 %)
  et la dev (16007 sur 44622, 36 %), laissé « non expliqué » (`reparations.md`, trouvaille pour
  D1e), vient du recalcul complet de prod du 2026-08-20 (Q6), que la dev n'a pas eu : 15882 des 16007
  scores de dev sont antérieurs au 2026-08-20 13:16:19, et 42916 des 44622 scores de dev en tout.
  Avec la vraie date de calcul (`updated_at` pour les 15633 lignes réécrites), 23040 scores de dev
  (52 %) précèdent la dernière synchronisation, et non 16007 (A). Écart A/B tranché : B écrivait
  15984 des 16007 ; sa propre sortie, par mois, totalise 15882, comme la commande ci-dessous.
  `echo "SELECT COUNT(*), SUM(o.calculated_at < c.last_synced_at), SUM(o.calculated_at < c.last_synced_at AND o.calculated_at < '2026-08-20 13:16:19'), SUM(LEAST(o.calculated_at, o.updated_at) < c.last_synced_at), SUM(o.calculated_at < '2026-08-20 13:16:19') FROM opportunity_scores o JOIN companies c ON c.id = o.company_id WHERE c.deleted_at IS NULL;" | $DB` (15:35)
  ```
  44622	16007	15882	23040	42916
  ```
- Mesures de production qui manquent (numérotées à la suite de M1 à M6 de `complement-scores.sql`,
  regroupées dans `database/audit/complement-scores-fusion.sql`, testées sur dev, sortie `$F`) :
  - **M7** — index, clés étrangères, empreinte des colonnes et compteurs des six tables : les index
    de prod sont-ils ceux de la dev (unique `company_id`, clé `CASCADE`) ? Dev : Q1. Faite : oui
    (dernière section).
  - **M8** — cibles sans score par jour de création, de synchronisation et état (M8a), et blocs d'id
    des cibles créées depuis le 2026-10-01 (M8b) : les 371 cibles sans score de prod sont-elles
    qualifiées après la dernière passe, sautées, ou en erreur chaque nuit ; le saut d'un lot sur
    deux se voit-il en prod ? Dev : Q5. Faite : 344 créées après la dernière passe, aucune sautée,
    saut prouvé le 2026-10-11 (dernière section) ; reste ouvert, faute de journal des erreurs : les
    27 plus anciennes sont-elles qualifiées le jour même ou en erreur chaque nuit (supposé : le
    jour même). (Corrigé par la prod : pas en erreur à la passe du 2026-10-24, qui a noté 200
    cibles ; reste supposée leur qualification le jour même ; Q5, section du 2026-10-25.)
  - **M9** — critères figés rejoués sur la donnée d'aujourd'hui : combien de scores de prod
    porteraient d'autres points de fraîcheur, de santé, de taille ou de gravité, et changeraient de
    niveau ? Dev : Q8 (2). Faite (dernière section).
  - **M10a** — scores de non-cibles, niveau hors palier, score différent de la somme de ses
    critères, ex aequo au score maximal, scores 60 à 64 comptés « 60+ » : Q8 (5), (7) et (8) sont-ils
    vrais en prod ? Dev : 0, 0, 107, 18 à 100, 8211 sur 27663. Faite (dernière section) ; reste non
    mesuré, M10a ne le comptant pas : le nombre de scores ex aequo à la dixième place du top 10.
    (Corrigé par la prod : 2 scores à 99 pour la dixième place ; M20b, `$T` l. 35.)
  - **M12b** — passages et échecs de `scoring:calculate` sur 35 jours (`cron_runs`) : la passe
    tourne-t-elle chaque nuit en prod ? Dev : Q5. Faite : 35 succès en 35 jours (dernière section).

## Q8 — Fiabilité

- (1) **Cibles sautées un lot sur deux.** Dev : 200 cibles sans score, créées les 2026-10-12 et 13,
  sautées par les passes du 20 et du 22 octobre (Q5, prouvé) ; à la passe suivante, elles seront le
  premier lot, et c'est un lot de cibles plus récentes qui sera sauté (déduit du code). Prod : 371
  cibles sans score le 2026-10-24, cause non départagée (Q5, M8) ; comptes de prod des 10 au 14
  octobre compatibles avec le saut (supposé). (Corrigé par la prod : les 371 ne sont pas des cibles
  sautées, 344 ont été créées après la dernière passe (M8a, `$Q` l. 60-61) ; le saut est prouvé en
  prod le 2026-10-11, 200 cibles reportées au 12 et au 13 (M8b, `$Q` l. 73-76) ; du 12 au 14, 200
  cibles notées par nuit, la file en comptant davantage (déduit des comptes de M4 et de l'ordre des
  blocs de M8b) ; il reprendra le 2026-10-24 au soir, 371 cibles au moins attendant (Q5, déduit).)
  (Corrigé par la prod : la passe du 2026-10-24 à 22:00 UTC a noté 200 cibles, le compte d'une
  file de 200 à 400 cibles, et au moins 171 attendent encore (déduit) ; M17, M20a, Q5.)
  Cause : `chunk(200)` par `OFFSET` sur une sélection
  `doesntHave` que l'écriture rétrécit (Q3 W1, depuis `8ef7bc7`, 2026-03-06) ; une cible en erreur,
  attrapée sans journal, reste dans la sélection. Rattachement : nouveau (même mécanisme que
  `enrich:boamp`, `procedure_timeline.md` Q3, porté par R8 pour la chronologie).
- (2) **Score figé à son premier calcul.** Aucun score n'est recalculé (Q5) ; prod : 42935 scores
  (89,2 %) datent du recalcul manuel du 2026-08-20, les 5200 autres de leur création (Q6).
  (Corrigé par la prod : 42927 recalculés ce jour-là ; M22a, Q6.) Dev,
  barèmes des quatre critères rejoués en SQL sur la donnée d'aujourd'hui (M9 sur dev ; la méthode
  redonne les points stockés de 43277 scores sur 44622 à la date de leur calcul) : la fraîcheur
  baisse pour 37411 scores (83,8 %) et monte pour 849 (événement arrivé depuis), 92158 points perdus,
  11 au plus ; 28722 scores affichent « Très récente (< 3 mois) » à tort ; 8697 niveaux changeraient
  par la seule fraîcheur (8502 en baisse, 195 en hausse), dont 2347 sortiraient de `good` ou
  `excellent`. Santé : 396 ; taille : 3855 ; gravité : 14503, toutes des raisons arrivées après le
  calcul, 6,7 jours après en moyenne ; 6449 niveaux changeraient par ces trois critères, 12071 par
  les quatre. Âge moyen d'un calcul : 186,3 jours (dev). Prod : M9. (Corrigé par la prod, M9, `$Q`
  l. 90 : la méthode redonne les points stockés de 48134 scores sur 48135 ; la fraîcheur baisse pour
  27409 scores (56,9 %), ne monte pour aucun, 49626 points perdus, 9 au plus ; 5200 scores affichent
  « Très récente » à tort ; santé 291, taille 1877, gravité 1372 (toutes des raisons arrivées après
  le calcul) ; 4528 niveaux changeraient par la fraîcheur, 1542 par les trois autres critères, 6035
  (12,5 %) par les quatre, dont 1875 sortiraient de `good` ou `excellent` ; âge moyen d'un calcul :
  61,0 jours. Les effectifs, lus par la taille, pouvaient changer pendant la mesure si
  `enrich:annuaire` tournait (supposé, non vérifié).) (Corrigé par la prod : le secteur, cinquième
  critère, que M9 ne rejoue pas, lit le NAF de l'entreprise : 47 scores sur 48335 porteraient
  d'autres points de secteur, 168 points perdus, 108 gagnés, et 20 niveaux changeraient par lui
  seul ; M17, `$T` l. 4 ; relecture (2).) (Corrigé après relecture (3) : la méthode n'est validée
  que sur la fraîcheur, dont elle redonne les points stockés de 48134 scores sur 48135 ; santé,
  taille et gravité sont rejouées sur la donnée du jour sans contrôle à la date du calcul.)
  `sed -n '/^M9/p' $F` ; `{ sed -n '1,/^)$/p' S/verif-fraicheur.sql; echo "SELECT COUNT(*), SUM(FIELD(lvl_now,'low','medium','good','excellent') < FIELD(level,'low','medium','good','excellent')), SUM(FIELD(lvl_now,'low','medium','good','excellent') > FIELD(level,'low','medium','good','excellent')), SUM(level IN ('good','excellent') AND lvl_now NOT IN ('good','excellent')) FROM n;"; } | $DB` (15:28 ; `S/verif-fraicheur.sql` : requête de la fusion, hors dépôt, reprise ci-dessous) ;
  `echo "WITH d AS (SELECT company_id, MIN(created_at) AS premiere, COUNT(*) AS n FROM difficulty_reasons WHERE deleted_at IS NULL GROUP BY company_id) SELECT CAST(SUBSTRING_INDEX(JSON_UNQUOTE(JSON_EXTRACT(o.criteria_details, '\$.\"Gravité des difficultés\".details')), ' ', 1) AS SIGNED) AS raisons_au_calcul, COUNT(*), SUM(d.n IS NOT NULL), SUM(d.premiere > LEAST(o.calculated_at, o.updated_at)), ROUND(AVG(IF(d.premiere > LEAST(o.calculated_at, o.updated_at), TIMESTAMPDIFF(HOUR, LEAST(o.calculated_at, o.updated_at), d.premiere) / 24, NULL)), 1), SUM(d.premiere > o.calculated_at) FROM opportunity_scores o JOIN companies c ON c.id = o.company_id AND c.deleted_at IS NULL LEFT JOIN d ON d.company_id = o.company_id GROUP BY 1 ORDER BY 1;" | $DB` (15:35)
  ```
  M9	44622	43277	37411	849	92158	11	28722	396	3855	14503	14503	8697	6449	12071	3628	186.3
  44622	8502	195	2347
  raisons_au_calcul 0 : 18339 scores, 14503 avec des raisons aujourd'hui, toutes arrivées après le calcul (6,7 j en moyenne ; 9531 selon calculated_at)
  raisons_au_calcul 1 : 22316 · 2 : 3854 · 3 : 113   (aucune raison arrivée depuis)
  ```
  Écart A/B tranché, fraîcheur : A comptait 38260 scores à fraîcheur « périmée », 87980 points de
  trop, 28722 « Très récente » à tort et 8697 niveaux changés ; B, 24670 scores, 56807 points perdus,
  5 au plus, et 8540 niveaux. A rejoue le barème sur la date d'aujourd'hui du dernier événement ;
  ses 38260 comptent les deux sens (37411 baisses, 849 hausses) et ses 87980 points sont un solde
  (92158 perdus moins les points gagnés). B vieillit les mois écrits dans le détail du nombre de
  jours depuis `calculated_at` : pour les 15633 lignes réécrites par l'`ON UPDATE`, cette date est
  le 2026-08-18, pas celle du calcul ; avec la vraie date, sa méthode donne 37941 baisses et 92937
  points, à moins de 1,5 % de A. Elle ignore les événements arrivés depuis (perte de 5 points au
  plus par le seul temps, d'où ses 8540 niveaux). Retenu : la méthode A, qui redonne les points
  stockés de 97 % des scores à la date de leur calcul ; le vieillissement seul, en appoint.
  ```sql
  -- S/verif-fraicheur.sql (extrait) : d = dernier événement de procedure_timeline, sinon procedure_date ;
  -- calc_reel = LEAST(calculated_at, updated_at) ; m0 = mois écrits dans le détail.
  p_calc  = barème(TIMESTAMPDIFF(MONTH, d, calc_reel))                          -- valide la méthode A
  p_now   = barème(TIMESTAMPDIFF(MONTH, d, NOW()))                              -- méthode A
  p_txt_c = barème(m0 + TIMESTAMPDIFF(DAY, calculated_at, NOW()) / 30.4375)     -- méthode B telle quelle
  p_txt_r = barème(m0 + TIMESTAMPDIFF(DAY, calc_reel, NOW()) / 30.4375)         -- méthode B, vraie date
  ```
  ```
  methode         44622  43277 reproduits au calcul, 1345 non
  A_aujourdhui    44622  37411 baisses  849 hausses  38260 différents  92158 points perdus  perte max 11  28722 très récente à tort  8697 niveaux
  B_tel_quel      44622  24670 baisses    0 hausse   24670             56807                perte max 5   19127                     8540
  B_date_reelle   44622  37941 baisses    0 hausse   37941             92937                perte max 5   28413                     8540
  A et B réel : 42629 identiques, 1993 différents (1267 où A est plus haut : événement arrivé depuis)   (dev, 15:27)
  ```
  Écart A/B tranché, taille : A comptait 9598 scores dont l'effectif a changé, B 3855 dont les points
  changeraient ; les deux sont justes : 5743 des 9598 restent dans le même palier. Retenu pour le
  score : 3855. Gravité (14503) et santé (396) : A et B concordent.
  `$DB` (15:29), barèmes de `SizeCriterion` et `DifficultyCriterion` :
  ```sql
  WITH dr AS (SELECT company_id, COUNT(*) AS n, SUM(reason = 'insolvency') AS insolv FROM difficulty_reasons WHERE deleted_at IS NULL GROUP BY company_id),
  s AS (
    SELECT CAST(JSON_EXTRACT(o.criteria_details, '$."Taille de l''entreprise".score') AS SIGNED) AS t_pts,
           CAST(SUBSTRING_INDEX(JSON_UNQUOTE(JSON_EXTRACT(o.criteria_details, '$."Taille de l''entreprise".details')), ' ', 1) AS SIGNED) AS t_eff,
           c.effectifs AS eff,
           CASE WHEN c.effectifs = 0 THEN 5 WHEN c.effectifs BETWEEN 1 AND 5 THEN 12 WHEN c.effectifs BETWEEN 6 AND 9 THEN 16
                WHEN c.effectifs BETWEEN 10 AND 20 THEN 20 WHEN c.effectifs BETWEEN 21 AND 50 THEN 19 WHEN c.effectifs BETWEEN 51 AND 100 THEN 15
                WHEN c.effectifs BETWEEN 101 AND 250 THEN 12 WHEN c.effectifs > 250 THEN 8 ELSE 10 END AS t_now,
           CAST(JSON_EXTRACT(o.criteria_details, '$."Gravité des difficultés".score') AS SIGNED) AS g_pts,
           CAST(SUBSTRING_INDEX(JSON_UNQUOTE(JSON_EXTRACT(o.criteria_details, '$."Gravité des difficultés".details')), ' ', 1) AS SIGNED) AS g_n,
           COALESCE(dr.n, 0) AS n,
           CASE WHEN COALESCE(dr.insolv, 0) > 0
                THEN GREATEST(2, CASE WHEN COALESCE(dr.n, 0) = 0 THEN 10 WHEN dr.n = 1 THEN 9 WHEN dr.n = 2 THEN 7 WHEN dr.n = 3 THEN 5 WHEN dr.n BETWEEN 4 AND 5 THEN 3 ELSE 2 END - 2 * dr.insolv)
                ELSE CASE WHEN COALESCE(dr.n, 0) = 0 THEN 10 WHEN dr.n = 1 THEN 9 WHEN dr.n = 2 THEN 7 WHEN dr.n = 3 THEN 5 WHEN dr.n BETWEEN 4 AND 5 THEN 3 ELSE 2 END END AS g_now
    FROM opportunity_scores o JOIN companies c ON c.id = o.company_id LEFT JOIN dr ON dr.company_id = o.company_id
    WHERE c.deleted_at IS NULL)
  SELECT COUNT(*), SUM(t_eff <> eff), SUM(t_pts <> t_now), SUM(t_eff <> eff AND t_pts = t_now),
         SUM(g_n <> n), SUM(g_pts <> g_now), SUM(g_n <> n AND g_pts = g_now) FROM s;
  ```
  ```
  44622	9598	3855	5743	14503	14503	0
  ```
  Cause : aucune passe `--force` planifiée, aucun recalcul à la requalification, à l'arrivée d'une
  raison ou d'un événement ; les raisons de difficulté arrivent après le premier calcul (Legifrance,
  14:00 Paris, après W1 de 00:00). Rattachement : #196 (D6 ; son « Avant » ne cite que la fraîcheur :
  à étendre à la santé, la taille et la gravité) ; même défaut que `companies.md` (13). (Corrigé
  après relecture (2) : et au secteur.)
- (3) **Date du calcul réécrite par MySQL.** Dev : 15633 scores (35 %) portent la date du
  reclassement du 2026-08-18 20:27:46 au lieu de celle de leur calcul, jusqu'à 251 jours d'écart
  (Q6, Q7) ; 107 portent celle de W3 (2025-12-11). Prod : 0 ligne aujourd'hui (M2 :
  `calc_apres_maj` = 0), le recalcul du 2026-08-20 ayant réécrit les deux dates. Défaut latent :
  toute mise à jour qui ne pose pas `calculated_at` la réécrit, dont W2, que `CLAUDE.md` impose après
  tout déplacement de borne. Cause : `ON UPDATE CURRENT_TIMESTAMP` hérité de MySQL 5.7 (Q1).
  Rattachement : nouveau ; la ligne d'`AMELIORATIONS.md` qui l'annonçait est à verser.
  (Corrigé après relecture (4) : M2 ne voit pas une mise à jour Eloquent qui omet `calculated_at`,
  car elle réécrit les deux dates à la même seconde, comme les 107 lignes de dev de W3 ; la
  conclusion tient, W3 n'ayant aucune entreprise à traiter en prod, EN4.)
  `grep -n -F 'à mesurer par D1e (#290)' AMELIORATIONS.md | cut -c1-90` ; `sed -n 20p $P`
  ```
  40:- `company_valuations.calculated_at` et `opportunity_scores.calculated_at` portent un `ON UPDATE
  opportunity_scores	48135	48078	0	57	0	5200	252	124.7	0
  ```
- (4) **Effectif 0 noté « Aucun employé ».** `SizeCriterion` donne 5 points sur 20 à `effectifs = 0`,
  et la branche « Effectifs inconnus » (10 points) n'est atteinte par aucun entier positif ou nul.
  Prod : 24812 scores sur les 25252 entreprises à effectif 0 (CO5) ; parmi les 25414 cibles à 0,
  86,1 % n'ont aucune tranche SIRENE connue (`companies.md`, EF1). Dev : 23347 scores à 5 points,
  tous « 0 employés - Aucun employé » (23114 à effectif 0 aujourd'hui, 233 dont l'effectif a été
  renseigné depuis, score figé) ; à 10 points, 12132 changeraient de niveau (borne haute : une partie
  des 0 est un vrai « aucun salarié ») (relevés A et B concordants, B 14:39).
  `sed -n 16,28p app/Services/Scoring/Criteria/SizeCriterion.php` ;
  `echo "SELECT SUM(JSON_EXTRACT(criteria_details, '\$.\"Taille de l''entreprise\".score') = 5), SUM(JSON_UNQUOTE(JSON_EXTRACT(criteria_details, '\$.\"Taille de l''entreprise\".details')) LIKE '0 employés%') FROM opportunity_scores;" | $DB` (relevé A, 14:30)
  ```
  $effectifs === 0 => [5, 'Aucun employé'], … default => [10, 'Effectifs inconnus'],
  23347	23347
  effectifs_0=1 : 23358 scores, 23114 à 5 points, 12132 changeraient de niveau | effectifs_0=0 : 21264 scores, 233 à 5 points   (relevé B)
  ```
  Rattachement : #195.
- (5) **Score différent de la somme de ses critères.** Dev : 107 (de −5 à +10), écrits par W3 le
  2025-12-11 (Q6). Prod : supposé 0 (toutes les lignes recalculées le 2026-08-20), M10a. (Corrigé
  par la prod : 0, aucun score de non-cible ni niveau hors palier, M10a, `$Q` l. 92.) Cause : W3
  modifie `score` sans `criteria_details`, et cumule ses bonus si on la rejoue (Q3). Rattachement :
  nouveau (commande manuelle).
- (6) **Libellé de fraîcheur à 13 décimales.** Toutes les lignes de dev (« il y a 0.029570765165771
  mois »), affiché tel quel par la fiche (Q4 L1, Q6). Cause : `diffInMonths()` décimal sous Carbon 3,
  écrit sans arrondi dans le détail. (Corrigé par la prod : toutes les 48335 lignes de prod aussi ;
  M20a, `$T` l. 33.) Rattachement : nouveau (mineur).
- (7) **Top 10 du tableau de bord sans départage.** `getTopOpportunities()` trie par score seul ;
  dev : 18 scores à 100 pour 10 places, l'ordre parmi eux est celui que choisit MySQL (Q4 L3 ;
  `CLAUDE.md`, « Tri paginé : toujours un départage »). Écart A/B tranché : A ajoutait que le top 10
  d'Analytics, caché à part, pouvait différer ; la page Analytics ne l'affiche pas (Q4 L4), seul le
  tableau de bord le montre. Prod : M10a. (Corrigé par la prod : 9 scores à 100, M10a, `$Q` l. 92 ;
  leur ordre d'affichage reste arbitraire, et la dixième place se prend parmi les scores de la
  valeur suivante, dont le nombre n'est pas mesuré.) (Corrigé par la prod : la dixième place vaut
  99, sous les 9 scores à 100, et se joue entre 2 scores à 99 ; M20b, `$T` l. 35.)
  `sed -n '/^M10a/p' $F` (colonnes `score_max`, `ex_aequo_au_score_max`)
  ```
  M10a	44622	0	0	107	100	18	27663	8211
  ```
  Rattachement : nouveau.
- (8) **« Score 60+ » écrit en dur dans Analytics.** Les tops secteurs et départements comptent les
  scores ≥ 60, ancienne borne de `good` (avant le 2026-08-18), restée en dur après le passage à
  75/65/55 : ils mêlent aux reprises « qualifiées » des scores `medium`. Dev : 8211 des 27663 scores
  ≥ 60 (29,7 %) sont `medium` ; prod : 7791 des 27626 (28,2 %), M10a, `$Q` l. 92. Le seuil date du
  2026-03-06 (`8ef7bc7`). Écart A/B tranché : A en
  faisait un défaut, B un point interne ; défaut retenu (faux), la page annonçant « reprises
  qualifiées » (invariant `getLevelRange()` de `CLAUDE.md`).
  `git log --format='%h %ad %s' --date=short -S"opportunity_scores.score', '>=', 60" -- app/Repository/AnalyticsRepository.php app/Http/Controllers` ;
  `echo "SELECT SUM(score >= 60), SUM(score >= 60 AND score < 65), SUM(score >= 65) FROM opportunity_scores o JOIN companies c ON c.id = o.company_id WHERE c.deleted_at IS NULL;" | $DB` (15:26)
  ```
  88cc511 2026-04-03 feat: exécution des tickets MT (MT-1 à MT-5)
  8ef7bc7 2026-03-06 refacto du code, T1, T2, T3 ok
  27663	8211	19452
  ```
  Rattachement : nouveau.
- (9) **Outre-mer regroupé dans le top départements d'Analytics** (`SUBSTRING(postal_code, 1, 2)`,
  Q4 L4) : dev, 833 scores ≥ 60 de cinq départements d'outre-mer comptés sous `97`. (Corrigé par
  la prod : 863 scores ≥ 60 de cinq départements d'outre-mer, tous sous `97`, aucun sous `98` ;
  M20c, `$T` l. 37.)
  `echo "SELECT SUBSTRING(c.postal_code, 1, 2), COUNT(*), COUNT(DISTINCT SUBSTRING(c.postal_code, 1, 3)) FROM companies c JOIN opportunity_scores o ON o.company_id = c.id WHERE c.deleted_at IS NULL AND o.score >= 60 AND SUBSTRING(c.postal_code, 1, 2) IN ('97', '98') GROUP BY 1;" | $DB` (15:54)
  ```
  97	833	5
  ```
  Rattachement : #192 (code département, `companies` (10)).
- (10) **Données d'entrée déjà fausses, reprises telles quelles** : état de santé (R19, R20 ; 25
  points sur 100), chronologie (R6, R8 ; fraîcheur), raison « insolvabilité » tirée de la seule
  procédure (R7 ; gravité), raisons non écrites (R4), effectifs (#195), entreprise au SIREN vide
  notée 70 `good` en prod (R1, CO2). Rattachement : R19, R20, R6, R8, R7, R4, R1, #195.
- (11) **Fabrique aux anciennes bornes et aux clés de critères fausses** (Q2) : sans effet en prod.
  Rattachement : nouveau (interne).

## Q9 — Conséquences

- Liste Opportunités, son export, tableau de bord, Analytics et Admin : une cible sans score n'y
  figure pas (`whereHas`) ; la carte d'accueil l'affiche à « — ». Dev : 200 cibles depuis au moins
  11 jours ; prod : 371 le 2026-10-24 (Q8 (1)). (Corrigé par la prod : en prod, une cible attend
  une nuit de plus quand la file dépasse 200, ce qui est arrivé du 10 au 14 octobre ; les 371 du
  2026-10-24 n'attendent que la passe du soir, qui en laissera 171 au moins pour la nuit suivante.)
  (Corrigé par la prod : elle en a noté 200 ; M17, M20a, Q5.)
- Partout où le score s'affiche, trie ou filtre (fiche, Opportunités, carte, tops, filtres de
  niveau, export, Cessions, Vendeur) : un score de procédure ancienne reste noté « Très récente »,
  une raison arrivée après le calcul ne compte pas ; dev : 12071 niveaux (27 %) changeraient (Q8 (2)) ;
  prod : 6035 (12,5 %), dont 1875 sortiraient de `good` ou `excellent`, et 5200 scores notés
  « Très récente » à tort (M9).
- Fiche entreprise de dev : « Calculé le 18 août 2026 à 22:27 » sur 15633 scores calculés jusqu'à
  huit mois plus tôt ; en prod, au prochain reclassement des niveaux par W2 (Q8 (3)). Détail du
  critère fraîcheur à 13 décimales (Q8 (6)). (Corrigé par la prod : sur toutes les lignes de prod ;
  M20a.)
- Score de taille et niveau de 24812 cibles de prod notés « Aucun employé », dont la plupart ont un
  effectif inconnu (Q8 (4)).
- Tableau de bord : top 10 arbitraire parmi les ex aequo (Q8 (7) ; prod : 9 scores à 100). (Corrigé par la prod : dixième place entre 2 scores à 99 ; M20b.) Analytics : tops « score 60+ »
  qui mêlent des `medium` et ne correspondent à aucun niveau affiché, outre-mer sous `97` (Q8 (8),
  (9)) ; le top 10 calculé et réchauffé toutes les 30 min n'est affiché nulle part (Q4 L4).
- Admin : « Score M&A calculé » 48135 sur 48506 cibles (CO3) ne dit pas que 89 % des scores datent
  du 2026-08-20 (Q6).
- Module Vendeur : `opportunity_score` copié à la reconstruction, figé en prod avec la table
  depuis le 2026-09-03 (`vendeur_potentiels.md`, Q8 (1)) ; le score du jour est le même, le score
  étant lui-même figé (`vendeur_potentiels.md`, M10c).

## Mesures de production du 2026-10-24

`database/audit/complement-scores-fusion.sql` (M7 à M15), lancée en prod en lecture seule, avec
l'accord de l'utilisateur, le 2026-10-24 (samedi) de 16:38:31 à 16:42:45 UTC (18:38 à 18:42 Paris) ;
sortie `$Q` = `database/audit/complement-scores-fusion-prod.txt` (187 lignes, numéros cités).
Lancée hors du créneau de son en-tête (un jour de semaine, 09:00 à 10:45 Paris) :
`enrich:annuaire` (12:00 Paris, verrou de 960 min, écrit les effectifs de `companies`) et
`bodacc:reenrich-cession-naf` (16:00 Paris, environ 3 h 45 à `--limit=3000 --delay=4500`, réécrit
NAF et forme juridique des SIREN à cession) pouvaient tourner pendant la mesure (supposé, non
vérifié). Seul chiffre de cette table qui en dépende : la taille de M9 (effectifs). Les crons qui
écrivent la table (00:00 Paris) ou qualifient les cibles (`bodacc:scan`, 11:00 Paris, passé à
09:11:39 UTC) n'ont pas tourné pendant la mesure. Mesures de cette table : M7, M8, M9, M10a, M12b.

- **M7, schéma.** Index, clé étrangère et empreinte des colonnes identiques à la dev, pour les six
  tables ; la table de prod a été créée le 2026-03-17 à 10:04:13, après ses premières lignes
  (2025-12-10) : recréée par un import (supposé : le dump de `DEPLOY.md`, d'où l'`ON UPDATE`, Q1) ;
  compteur 48136 pour un plus grand id de 48135 et 48135 lignes (M2) : aucun identifiant absent,
  donc aucun score supprimé ni insertion en échec depuis. Ferme la question M7 de Q7.
  `diff <(sed -n '2,49p' $F) <(sed -n '1,48p' $Q) && echo identiques` ; `sed -n '10,15p;41p;45p;52p' $Q`
  ```
  identiques
  M7a opportunity_scores opportunity_scores_company_id_score_index 0 company_id,score | …_company_id_unique 1 company_id | …_confidence_index 0 | …_level_index 0 | …_score_index 0 | PRIMARY 1 id
  M7b	opportunity_scores	opportunity_scores_company_id_foreign	companies	CASCADE
  M7c	opportunity_scores	10	1946496002
  M7d	opportunity_scores	48136	2026-03-17 10:04:13	48135
  ```
- **M8a, cibles sans score.** 371 en tout, comme CO3 à 09:53 : 344 créées le 2026-10-24, toutes
  après la dernière passe (colonne `creees_apres_la_derniere_passe`), et 27 créées le 2026-05-26
  (7) et le 2026-08-20 (20) ; toutes synchronisées le 2026-10-24. Aucune n'a pu être sautée : la
  passe du 2026-10-23 a noté 35 cibles, et une cible en erreur serait encore dans la file, qui
  comptait donc au plus 35 + 27 = 62 cibles, une page (déduit). Les 27 : qualifiées par le scan du
  jour, ou en erreur à chaque passe (supposé : le scan, synchronisation du jour ; pas de journal
  des erreurs, Q3). Tranche le « non départagé » de Q5 et la question M8 de Q7.
  `sed -n '57,61p' $Q`
  ```
  mesure	creee	synchronisee	health_status	cibles_sans_score	id_min	id_max	creees_apres_la_derniere_passe
  M8a	2026-05-26	2026-10-24	judicial_recovery	7	170760	345505	0
  M8a	2026-08-20	2026-10-24	judicial_recovery	20	389484	606302	0
  M8a	2026-10-24	2026-10-24	judicial_recovery	329	630825	631168	329
  M8a	2026-10-24	2026-10-24	liquidation	15	631035	631160	15
  ```
- **M8b, saut d'un lot sur deux en prod.** Parmi les cibles créées depuis le 2026-10-01, en ordre
  d'id : un bloc noté le 2026-10-11 (627762 à 627929), puis 200 cibles notées les 12 et 13 (627930 à
  628122, 193 ; 628123 à 628129, 7), puis un second bloc noté le 2026-10-11 (628130 à 628262, 133).
  `chunk()` lisant par id croissant, une seule passe ne note des ids plus hauts en laissant des ids
  plus bas que par le saut : la passe du 2026-10-11 a noté sa page 1 (167 de ces cibles et 33 plus
  anciennes, 333 − 300, déduit), sauté sa page 2 (les 200) et noté sa page 3 (133) ; 200 + 133 =
  333, son compte (M4).
  Les nuits du 12 au 14 notent 200 cibles chacune (M4) et les blocs suivent l'ordre des ids, la
  file dépassant 200 (déduit). Prouve le saut en prod (supposé jusqu'ici, Q8 (1)) ; ferme la
  question M8 de Q7.
  `sed -n '62p;72,78p;88p' $Q`
  ```
  mesure	jour	cibles	id_min	id_max
  M8b	2026-10-10	170	627590	627761
  M8b	2026-10-11	167	627762	627929
  M8b	2026-10-12	193	627930	628122
  M8b	2026-10-13	7	628123	628129
  M8b	2026-10-11	133	628130	628262
  M8b	2026-10-13	178	628263	628440
  M8b	2026-10-14	186	628441	628626
  M8b	sans score	344	630825	631168
  ```
- **M9, score figé.** La méthode redonne les points stockés de 48134 scores sur 48135 à la date de
  leur calcul. Fraîcheur : 27409 baisses (56,9 %), aucune hausse, 49626 points perdus, 9 au plus,
  5200 « Très récente » à tort ; santé 291, taille 1877 (effectifs lus pendant la mesure, voir plus
  haut), gravité 1372, toutes des raisons arrivées après le calcul ; niveaux changés : 4528 par la
  fraîcheur, 1542 par les trois autres critères, 6035 par les quatre, dont 1875 sortiraient de
  `good` ou `excellent` ; âge moyen d'un calcul 61,0 jours. Chiffre Q8 (2) en prod ; ferme la
  question M9 de Q7.
  `sed -n '89,90p' $Q`
  ```
  mesure scores methode_reproduit_au_calcul fraicheur_baisse fraicheur_hausse points_de_fraicheur_perdus perte_max tres_recente_a_tort sante_perimee taille_perimee gravite_perimee raisons_arrivees_apres_le_calcul niveau_change_par_la_fraicheur niveau_change_par_sante_taille_gravite niveau_change_par_les_quatre sortiraient_de_good_ou_excellent age_moyen_du_calcul_j
  M9	48135	48134	27409	0	49626	9	5200	291	1877	1372	1372	4528	1542	6035	1875	61.0
  ```
- **M10a, cohérence.** Aucun score de non-cible, aucun niveau hors palier, aucun score différent de
  la somme de ses critères (Q8 (5) : 0 en prod, les 107 de dev n'y existent pas) ; 9 scores au
  maximum de 100 (Q8 (7)) ; 27626 scores ≥ 60, dont 7791 `medium` (Q8 (8)). Ferme la question M10a
  de Q7, sauf le nombre d'ex aequo à la dixième place, que M10a ne compte pas.
  `sed -n '91,92p' $Q`
  ```
  mesure	scores	scores_de_non_cibles	niveau_hors_palier	score_hors_somme_des_criteres	score_max	ex_aequo_au_score_max	score_60_et_plus	dont_niveau_medium
  M10a	48135	0	0	0	100	9	27626	7791
  ```
- **M12b, passages de `scoring:calculate`.** 35 succès sur 35 jours, du 2026-09-19 22:00:03 au
  2026-10-23 22:00:02, aucun échec inscrit ; une cible en erreur n'en fait pas échouer la tâche
  (exception attrapée, Q3). Ferme la question M12b de Q7.
  `sed -n '131p;133p' $Q`
  ```
  mesure	command	status	passages	premier	dernier
  M12b	scoring:calculate	success	35	2026-09-19 22:00:03	2026-10-23 22:00:02
  ```
- Précisé dans le corps : Q1 (schéma de prod, date de création), Q5 et Q8 (1) (les 371, saut prouvé
  le 2026-10-11), Q7 (liste des mesures), Q8 (2), (5), (7) et (8), Q9.


## Q10 — Aucun chantier B1

- « Aucun » tient. Une ligne par cible (index unique `company_id` en prod, M7a), toutes les
  colonnes de données lues (fiche entreprise pour `criteria_details`, `recommendation` et
  `calculated_at`), et chacun des défauts (1) à (11) tient au calcul, à sa planification ou à
  ses sources, non à la structure. Les trois changements que les défauts appellent sont traités
  ci-dessous ; aucun n'est un chantier de structure.
  `sed -n '10,15p' database/audit/complement-scores-fusion-prod.txt` ;
  `git grep -l -e 'opportunity_scores' -e 'OpportunityScore\b' -e 'opportunityScore' -- app routes resources/js | wc -l`
  ```
  M7a opportunity_scores …company_id_score_index 0 company_id,score | …company_id_unique 1 company_id | …confidence_index | …level_index | …score_index | PRIMARY
  27   (fichiers ; tous rangés dans la fiche, la vue d'ensemble Cessions sous un mauvais nom : relecture (1))
  ```

## Q10 — Retrait de l'`ON UPDATE` de `calculated_at` (défaut (3))

- Touche : la définition de `calculated_at` en prod et en dev (`timestamp NOT NULL DEFAULT
  CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`, M1). La base de test, construite par les
  migrations sous MySQL 8.4 (`explicit_defaults_for_timestamp` = 1), a déjà la colonne sans défaut
  ni `ON UPDATE` : la migration y est sans effet, et aucun test ne peut voir l'`ON UPDATE`.
  `sed -n 22p database/migrations/2025_12_10_150511_create_opportunity_scores_table.php`
  ```
  $table->timestamp('calculated_at');
  ```
- Casse (liste exhaustive des écrivains et lecteurs de la colonne) :
  `git grep -n "calculated_at" -- app database/factories database/seeders database/migrations resources/js tests | grep -v -i vendeur`
  ```
  CalculateOpportunityScoresCommand.php:112 'calculated_at' => now()   (W1, inchangé)
  OpportunityScoreFactory.php:34 · SelectionScoresTest.php:47           (posent la date, inchangés)
  OpportunityScoreCard.tsx:26, 167, 173 · types/index.ts:58             (seul affichage, inchangé)
  Models/OpportunityScore.php:20, 25                                     ($fillable, cast)
  ```
  - `RecalculateScoresWithFinancials.php:82-85` (`scores:recalculate-with-financials`, à la main) :
    `update(['score', 'level'])` par Eloquent, sans `calculated_at`. Aujourd'hui l'`ON UPDATE`
    avance la date ; après le retrait, le score changera sans que « Calculé le … » bouge. La
    commande doit alors poser `calculated_at`, ou être retirée (prod : aucune entreprise à
    comptes Pappers, EN4 de `complement-entreprises-prod.txt`).
  - `RecomputeOpportunityLevelsCommand.php:93-95` (`scoring:recompute-levels`) : `DB::table()->update()`
    du seul niveau ; la date du calcul ne sera plus réécrite, ce que vise le changement.
  - Lecteurs hors application : `complement-scores.sql` M1 (sa colonne `reecrit_a_chaque_update`
    passera à 0), M2, M3 ; `complement-scores-fusion.sql` M9 (`LEAST(calculated_at, updated_at)`) ;
    `complement-entreprises.sql:191, 234` (CO2, CO5) : inchangés.
  - Aucun cache ne porte la date (`dashboard.top_opportunities_v2` sérialise score, niveau et
    libellé, `CompanyRepository.php:104-124`) ; `RebuildVendeurPotentielsCommand.php:154-155` ne lit
    que `score` et `level` ; `AdminStatusService.php:149` compte les lignes.
  - Documents : ligne d'`AMELIORATIONS.md` « à mesurer par D1e (#290) » ; Q1 de ce fichier.
- Préalables : aucune reprise de prod (M2 : 0 ligne à `calculated_at` après `updated_at`, et
  `scores:recalculate-with-financials` sans entreprise à traiter depuis le recalcul du
  2026-08-20). Dev : les 15633 dates réécrites restent fausses (reprise de dev seulement, par
  `calculated_at = updated_at` là où `calculated_at > updated_at`). Écrire la colonne entière dans
  la migration (`$table->timestamp('calculated_at')->useCurrent()->change()`) : `change()`
  redéfinit tous les attributs de la colonne. Vérifier sur dev le SQL produit et exiger
  `ALGORITHM=INSTANT`, qui échoue au lieu de recopier la table si l'opération n'est pas
  instantanée (supposé instantanée, simple changement d'attribut ; non rejoué : il faudrait
  écrire).
- Façon de le mener : migration jouée par `deploy.sh` à l'étape 5 (`deploy.sh:130-133`), après le
  `down` (`:73`) et avant le démarrage de nginx, du scheduler et de la queue (`:167-169`) : aucune
  requête ouverte sur la table, donc pas d'attente du verrou de métadonnées (verrou sur la
  structure de la table, qu'un `ALTER` attend et qui bloque les requêtes suivantes ; attente
  maximale `lock_wait_timeout` de 31536000 s en dev, M22). (Corrigé par la prod : 31536000 s aussi en
  prod, soit 365 jours ; M22b, `$T` l. 45.) 48135 lignes, 54.03 Mo : sans enjeu de
  place, sans lot.

## Q10 — Passe `--force` planifiée (défauts (1) et (2), #196)

- Touche : les 48135 lignes, réécrites à chaque passe (score, niveau, confiance, détail,
  recommandation, `calculated_at`, `updated_at`).
- Casse :
  - Valeurs : 6035 niveaux changent, dont 1875 sortent de `good` ou `excellent`, et la
    fraîcheur perd 49626 points (M9) ; s'y ajoute le secteur (relecture (2), M17). (Corrigé par la
    prod : le secteur change 47 scores et 20 niveaux ; M17, `$T` l. 4.)
  - Pages qui changent : fiche (`CompanyController.php:77-82`), Opportunités et export
    (`CompanyRepository.php:244-275, 445-464`, `OpportunitiesController.php:129-182`), tableau de
    bord (`CompanyRepository.php:27-37, 48-98`), Analytics (`AnalyticsRepository.php:43-50,
    139-163`), carte d'accueil (`CarteController.php:882-883`), Cessions (`CessionsRepository.php:182-185,
    1610-1618`, `EntreprisesController.php:66, 156`), copie vendeur
    (`RebuildVendeurPotentielsCommand.php:154-155`, fiche vendeur `VendeurRepository.php:392, 540`),
    recherche et Mes données (`CompanyLookupController.php:129, 161, 237-240`,
    `MesDonneesController.php:38, 240-243`), Admin (`AdminStatusService.php:149, 193, 220-221`).
  - Caches : la passe vide les 5 clés de `ALL_SCORE_DEPENDENT`
    (`CalculateOpportunityScoresCommand.php:133-135`) ; gardent l'ancien score jusqu'à leur durée :
    `analytics.top_naf_codes.v4` et `analytics.companies_map.v2.*` (3600 s), `carte.*` (5400 s,
    réchauffés toutes les 30 min), `analyse_sectorielle.v12.*` et `module_cessions_synthese.v4.*`
    (93600 s, réchauffés à 11:45 et 11:50 Paris), `module_cessions_vue_ensemble_{year}` (600 s),
    `admin.status.aggregates` (600 s).
  - Tests qui figent le comportement d'aujourd'hui et échoueront par construction :
    `tests/Feature/Scoring/SelectionScoresTest.php:40` et `:60`.
  - Liste écrite en dur de l'Admin (`AdminStatusService.php:432`, R16) ; `DEPLOY.md:246`
    (« 4. Recalculer les scores M&A », à la main).
  - Recouvrement : la reconstruction de 00:45 Paris lit la table par un `INSERT … SELECT`, qui en
    `REPEATABLE READ` (niveau d'isolation de la dev ; prod : M22) pose un verrou partagé sur chaque
    ligne lue (`RebuildVendeurPotentielsCommand.php:165`). Une passe qui déborderait sur 00:45
    Paris attendrait ces verrous jusqu'à `innodb_lock_wait_timeout` (50 s en dev), puis
    échouerait cible par cible, l'exception étant attrapée, affichée et non journalisée
    (`CalculateOpportunityScoresCommand.php:121-124`). (Corrigé par la prod : isolation
    `REPEATABLE-READ` et `innodb_lock_wait_timeout` de 50 s en prod aussi ; M22b, `$T` l. 45.)
  `grep -n 'public function test' tests/Feature/Scoring/SelectionScoresTest.php | sed -n 1,2p` ; M22 sur dev (19:40 et 19:48 UTC)
  ```
  40: test_scoring_calculate_garde_aujourd_hui_un_score_ancien · 60: test_le_planning_n_a_aujourd_hui_aucune_passe_force_de_scoring_calculate
  D1	2000	2026-08-20 11:22:01	2026-08-20 11:22:20	19   (dev : 2000 scores recalculés en 19 s)
  D2	REPEATABLE-READ	50	31536000	ROW	0
  ```
- Préalables : mesurer la durée d'une passe complète en prod (M22, D1 : durée du recalcul du
  2026-08-20) (Corrigé par la prod : 42927 scores recalculés en 271 s, 158 par seconde ; M22a, `$T`
  l. 43) ; corriger d'abord les entrées fausses (R6, R7, R8, R19, R20, #195), que la passe
  propagerait ; fréquence à trancher avec #196 ; R16 pour l'Admin. Sans sauvegarde (#125
  abandonnée), les anciens détails sont écrasés, ce que veut le recalcul.
- Façon de le mener : à 00:00 Paris si elle finit avant 00:45 Paris (supposé : environ 8 min au
  débit de dev, 105 scores par seconde) (Corrigé par la prod : environ 5 min pour les 48335 scores
  au débit du 2026-08-20, 158 par seconde, supposé constant : elle finirait avant 00:45 Paris ;
  M22a) ; sinon après la valorisation de 01:00 Paris. Jamais
  pendant `bodacc:scan` (11:00 Paris, qualifie les cibles) ni `enrich:legifrance` (14:00 Paris,
  écrit les raisons).

## Q10 — Index `(company_id, score)` (hors défaut)

- Touche : l'index secondaire `opportunity_scores_company_id_score_index`.
- Casse : la clé étrangère reste servie par l'index unique `company_id` (M7a, l. 10-11) ; lecteurs
  qui peuvent s'en servir comme index couvrant (jointure sur `company_id`, lecture de `score`) :
  `AnalyticsRepository.php:139-163`, `CompanyRepository.php:27-37, 552-580`,
  `RebuildVendeurPotentielsCommand.php:154, 165`, `VendeurRepository.php:392, 540`,
  `CessionsRepository.php:182-185`, `StatsController.php:180-189`. Dev : l'index sert, lu 1874166
  fois en 10 h 11 min de service, requêtes d'audit du jour comprises (M18 sur dev, 19:29 UTC).
  ```
  I1	opportunity_scores	opportunity_scores_company_id_score_index	1874166	1874166
  I1	opportunity_scores	opportunity_scores_company_id_unique	9241589	9241589
  I1b	36705   (secondes depuis le démarrage du serveur de dev)
  ```
- Préalables : M18 en prod ; le garder tant que M18 ne le montre pas inutile (place gagnée faible,
  table de 54.03 Mo). (Corrigé par la prod : l'index a servi 10590672 lectures de ligne en 196621 s
  de service, environ 2 j 6 h 37 min ; il sert : à garder ; M18, `$T` l. 17 et 29.)
- Façon de le mener : retrait par migration à l'étape 5 de `deploy.sh` (opération sur les seules
  métadonnées, supposé).

## Relecture neutre du 2026-10-24

1. **Imprécise** — Lue par : « `GET /api/module-cessions/stats`, qu'aucun écran n'appelle ». La
   lecture citée (`StatsController.php:188`) est dans `buildVueEnsembleData()`, non dans `index()`
   (`/stats`, l. 30-35, qui ne lit pas la table). Elle sert la prop `vue_ensemble` du tableau de bord
   Cessions (`/module-cessions`, l. 141-142) et `GET /api/module-cessions/vue-ensemble`, en cache
   `module_cessions_vue_ensemble_{year}` (600 s, l. 165) ; ses comptes du module Reprise ne sont pas
   affichés. Correction : « vue d'ensemble du tableau de bord Cessions (prop `vue_ensemble`, cache
   de 600 s), dont les comptes de scores ne sont pas affichés ». Même correction dans les preuves,
   Q4 L6, et Q5 (le cache est `module_cessions_vue_ensemble_{year}`, 600 s, non
   `module_cessions_stats_{year}`, 3600 s).
   `sed -n '165p;180,191p' app/Http/Controllers/ModuleCessions/StatsController.php` ;
   `grep -n -o -E "vue_ensemble\.[a-z_]+(\.[a-z_]+)?" resources/js/pages/ModuleCessions/Dashboard.tsx | sort -u`
   ```
   return Cache::remember(CacheKeys::cessionsVueEnsemble($year), 600, function () use ($year) {
   … FROM opportunity_scores ") ;   $valorisees = DB::table('company_valuations')->count();
   168:vue_ensemble.signaux_recents · 246:vue_ensemble.intersection.pct_cessions · 249:vue_ensemble.intersection.pct_cessions
   ```
   Corrigée : fiche (Lue par) ; preuves Q4 L6 et Q5. Vérifié le 2026-10-25 par
   `sed -n '30,35p;141,145p;165p;180,191p' app/Http/Controllers/ModuleCessions/StatsController.php`
   (`index()` lit `CacheKeys::cessionsStats`, la page passe `vue_ensemble`, dont le cache de 600 s
   compte `opportunity_scores`) et `grep -n -E 'vue_ensemble\.' resources/js/pages/ModuleCessions/Dashboard.tsx`
   (seuls `signaux_recents` et `intersection` sont affichés).
2. **Imprécise** — Fiabilité (2) : « Or quatre critères lisent des données qui changent : la
   fraîcheur (date du jour), la taille (effectif), l'état de santé et la gravité ». Le cinquième, le
   secteur (30 points), lit `companies.naf_code` (`SectorCriterion.php:21-37`), réécrit à chaque
   synchronisation (`CompanyRepository.php:615`, `upsertFromDto()`) et par
   `datainfogreffe:import-chiffres-cles` (`ImportDatainfogreffeChiffresClesCommand.php:223`). M9 ne le
   rejoue pas : les 6035 niveaux sont un minimum. Correction : « cinq critères … : le secteur (NAF
   réécrit à chaque synchronisation), la fraîcheur, … » ; chiffre de prod : M17 (Corrigé par la
   prod : 47 scores sur 48335 à d'autres points de secteur, 168 points perdus, 108 gagnés, 20
   niveaux changés ; `$T` l. 4) ; rattachement
   #196 à étendre aussi au secteur.
   `echo "SELECT COUNT(*), SUM(JSON_UNQUOTE(JSON_EXTRACT(o.criteria_details, '\$.\"Attractivité du secteur\".details')) REGEXP '\\\\(NAF [0-9]{2}\\\\)\$' AND c.naf_code <> '' AND REGEXP_SUBSTR(JSON_UNQUOTE(JSON_EXTRACT(o.criteria_details, '\$.\"Attractivité du secteur\".details')), '[0-9]{2}\\\\)\$') <> CONCAT(LEFT(REPLACE(c.naf_code, '.', ''), 2), ')')) FROM opportunity_scores o JOIN companies c ON c.id = o.company_id AND c.deleted_at IS NULL;" | $DB` (dev, 19:29 UTC) ; M17 sur dev (19:29 UTC)
   ```
   44622	569      (dev : division NAF du détail différente de celle d'aujourd'hui)
   S1	44622	710	2033	2299	321   (dev : scores à d'autres points de secteur, points perdus, gagnés, niveaux changés ; mêlé des barèmes d'avant le 2026-08-20)
   ```
   Corrigée : fiche (2), cinq critères et chiffre de prod de M17 (47 scores, 20 niveaux) ; preuves
   Q5 et Q8 (2), rattachement #196 étendu au secteur. Vérifié le 2026-10-25 par
   `grep -n naf_code app/Services/Scoring/Criteria/SectorCriterion.php` (l. 21, 29, 30),
   `sed -n 615p app/Repository/CompanyRepository.php` et
   `sed -n 223p app/Console/Commands/ImportDatainfogreffeChiffresClesCommand.php` ; l'Annuaire
   l'écrit aussi (`AnnuaireEntreprisesService.php:166`).
3. **Imprécise** — Fiabilité (2) : « (méthode qui redonne les points stockés de 48134 scores sur
   48135) ». La validation ne porte que sur la fraîcheur ; santé, taille et gravité sont rejouées
   sur la donnée du jour sans contrôle à la date du calcul. Correction : « (méthode validée sur la
   fraîcheur : elle en redonne les points stockés pour 48134 scores sur 48135 à la date du calcul) ».
   `sed -n 179p database/audit/complement-scores-fusion.sql`
   ```
          SUM(f_calc = f_pts) AS methode_reproduit_au_calcul,
   ```
   Corrigée : fiche (2) et preuves Q8 (2).
4. **Imprécise** — Fiabilité (3) : « l'attribut est là, mais aucune ligne n'est touchée (0 à
   `calculated_at` après `updated_at`) ». M2 ne voit que les mises à jour qui laissent `updated_at`
   en place (`DB::table`, W2). Une mise à jour Eloquent qui omet `calculated_at` réécrit les deux
   dates à la même seconde et reste invisible : c'est le cas des 107 lignes de dev de
   `scores:recalculate-with-financials` (preuves Q6, `updated_at = calculated_at`). La conclusion
   tient parce que cette commande n'a aucune entreprise à traiter en prod (EN4). Correction : ajouter
   « (M2 ne voit pas une mise à jour Eloquent sans date, qui réécrirait les deux dates ; la seule,
   `scores:recalculate-with-financials`, n'a rien à traiter en prod) ».
   `sed -n '55,57p' database/audit/complement-scores.sql` ; `sed -n 82,85p app/Console/Commands/RecalculateScoresWithFinancials.php`
   ```
   -- Une mise à jour par DB::table() qui ne pose ni calculated_at ni updated_at (celle de
   -- scoring:recompute-levels) laisse updated_at en place : seul un ON UPDATE y avance
   $company->opportunityScore->update([ 'score' => $newScore, 'level' => $this->getLevel($newScore), ]);
   ```
   Corrigée : fiche (3) et preuves Q8 (3).
5. **Imprécise** — Fiabilité (1) : « la passe du 2026-10-24 à 22:00 UTC (00:00 Paris le 25) en notera
   200 et laissera les 171 autres à la nuit suivante (déduit du code) ». Au plus 200, et au moins 171
   attendront : une cible créée avant 22:00 UTC (visite `/entreprise/{siren}`, `SyncCompanyJob`)
   allonge la file, et si les 27 plus anciennes sont en erreur à chaque passe (non départagé, M8a)
   elles occupent 27 places de la première page sans être notées. Correction : « en notera au plus
   200 et en laissera au moins 171 », comme les preuves (Q9). (Corrigé par la prod : elle en a noté
   exactement 200, et aucune des 27 plus anciennes n'a échoué, sauf file d'exactement 400 cibles
   (déduit) ; M17, M20a, Q5.)
   `sed -n '92,93p;99,104p;121,124p' app/Console/Commands/CalculateOpportunityScoresCommand.php`
   Corrigée par la prod, qui prime sur la correction proposée : la passe en a noté exactement 200
   (48335 scores le 2026-10-25, M17, M20a), au moins 171 attendent encore, et les 27 plus anciennes
   n'ont pas échoué, sauf file d'exactement 400 cibles (déduit) ; fiche (1) et preuves Q5, Q8 (1),
   Q9.
6. **Forme** — Lue par : « `scoring:calculate`, `scoring:recompute-levels` et `valuation:calculate`
   vident les 5 caches qui dépendent des scores ». `scores:recalculate-with-financials` les vide
   aussi, et `scoring:recompute-levels` vide en plus `vendeur.stats.v7` et `vendeurTop(10)`.
   `git grep -n ALL_SCORE_DEPENDENT -- app` ; `sed -n 66,69p app/Console/Commands/RecomputeOpportunityLevelsCommand.php`
   ```
   CalculateOpportunityScoresCommand.php:133 · CalculateValuationsCommand.php:79 · RecalculateScoresWithFinancials.php:113 · RecomputeOpportunityLevelsCommand.php:67
   Cache::deleteMultiple(array_merge( CacheKeys::ALL_SCORE_DEPENDENT, [CacheKeys::VENDEUR_STATS, CacheKeys::vendeurTop(10)] ));
   ```
   Corrigée : fiche (Lue par) et preuves Q5. Vérifié le 2026-10-25 par
   `git grep -n ALL_SCORE_DEPENDENT -- app` (quatre commandes, dont
   `RecalculateScoresWithFinancials.php:113`) et `sed -n 66,69p app/Console/Commands/RecomputeOpportunityLevelsCommand.php`.
7. **Forme** — « prod non mesuré » ((6) et (9)), « dont le nombre n'est pas mesuré » ((7)),
   « (utilité non mesurée) » (hors défaut) : contraire à la décision du 2026-10-22 de #290 (« une
   mesure qui manque se fait par une requête complémentaire, non plus par « non mesuré » »).
   Mesures M20 et M18 proposées, testées sur dev (19:29 à 19:31 UTC). (Corrigé par la prod : M20a
   48335 libellés décimaux sur 48335 ; M20b, dixième place à 99 entre 2 ex aequo, sous 9 scores à
   100 ; M20c, 863 scores ≥ 60 sous `97` ; M18, 10590672 lectures de l'index `(company_id, score)` ;
   `$T` l. 17, 33, 35 et 37.)
   ```
   P3	44622	44622          (dev : libellés de fraîcheur à mois décimaux)
   P4	100	0	18           (dev : dixième place à 100, aucun score au-dessus, 18 ex aequo à cette valeur)
   P5	97	833	5            (dev : scores ≥ 60 sous 97, départements regroupés)
   ```
   Corrigée : chiffres de prod de M18, M20a, M20b et M20c dans la fiche ((6), (7), (9), hors
   défaut) et dans les preuves (Q7, Q8, Q10, section du 2026-10-25) ; il ne reste aucun « non
   mesuré » dans la fiche.

## Mesures de production du 2026-10-25

`database/audit/complement-scores-relecture.sql` (M16 à M23), demandée par la relecture neutre,
lancée en prod en lecture seule, avec l'accord de l'utilisateur, le 2026-10-25 (dimanche) de
03:52:33 à 03:54:50 UTC (04:52 à 04:54 Paris, à l'heure d'hiver depuis 03:00 Paris cette nuit-là) ;
sortie `$T` = `database/audit/complement-scores-relecture-prod.txt` (49 lignes, numéros cités) ;
sortie de dev `$G` (2026-10-24 à 20:01 UTC, hors dépôt). Le sens de chaque colonne citée est
vérifié contre la requête. Lancée hors du créneau de son en-tête (09:15 à 10:45 Paris) : pouvaient
tourner les enrichissements SIRENE de `bodacc_scan` partis à 23:30, 02:00 et 03:00 Paris (environ
6 h chacun, `bootstrap/app.php:130-144` et `:276-279`), `enrich:geocode` (04:00 Paris, coordonnées
de `companies`) et un passage d'`enrich:annuaire` parti le 2026-10-24 à 12:00 Paris (verrou de
960 min ; il écrit NAF et code postal de `companies`, `AnnuaireEntreprisesService.php:155, 166`)
(supposé, non vérifié). Chiffres de cette table qui en dépendent : M17 (NAF) et M20c (code
postal), au rythme d'un appel de l'Annuaire par entreprise, effet supposé négligeable. L'écrivain
de la table (00:00 Paris) n'a pas tourné pendant la mesure : sa passe du 2026-10-24 à 22:00 UTC l'a
précédée. Les compteurs de M18 courent depuis le démarrage du serveur, 196621 s plus tôt (M18b,
`$T` l. 29), soit 2 j 6 h 37 min : le 2026-10-22 vers 21:16 UTC (déduit). Mesures de cette table :
M17, M18, M20, M22a, M22b.

- **Passe du 2026-10-24 à 22:00 UTC (00:00 Paris le 25).** M17 et M20a comptent 48335 scores, 200
  de plus que les 48135 du 2026-10-24 (M2, M7d). Seule `scoring:calculate` crée des scores, et
  `companies:purge` ne passe que le 1er du mois : la passe a noté 200 cibles, le compte que donne le
  saut pour une file de 200 à 400 cibles (Q3, W1). 371 attendaient à 16:38 UTC (M8a) : au moins 171
  attendent encore (déduit). Aucune cible de sa première page n'a échoué : k erreurs auraient
  ramené la passe à 200 − k cibles notées, sauf file d'exactement 400 (déduit du code). Les 27 plus
  anciennes, d'ids 170760 à 606302, inférieurs à ceux des 344 autres (630825 et plus, M8a), étaient
  dans cette page : elles ne sont donc pas en erreur à chaque passe (supposé : une erreur se répète
  d'une passe à l'autre) ; reste supposée leur qualification par le scan du jour. Sert la
  relecture (5), Q5, Q7 (M8) et Q8 (1).
  `sed -n '3,4p;32,33p' $T`
  ```
  mesure	scores	secteur_perime	points_perdus	points_gagnes	niveau_change_par_le_secteur
  M17	48335	47	168	108	20
  mesure	scores	mois_decimaux
  M20a	48335	48335
  ```
- **M17, critère secteur rejoué sur le NAF d'aujourd'hui** (relecture (2) ; Q8 (2) ; Q10 « Passe
  `--force` planifiée »). Le barème de `config/naf.php`, recopié en SQL, est rejoué sur
  `companies.naf_code` : 47 scores sur 48335 (0,1 %) porteraient d'autres points de secteur, 168
  points perdus et 108 gagnés, et 20 niveaux changeraient par le seul secteur. Les 48288 autres
  retrouvent leurs points stockés, ce qui valide la recopie du barème (déduit : aucun barème n'a
  changé depuis le recalcul du 2026-08-20, Q6). En prod, le secteur vieillit donc à peine ; dev :
  710 scores et 321 niveaux, mêlés de barèmes d'avant le 2026-08-20 (relecture (2)). M9 et M17 ne
  sont pas combinés : un niveau peut ne changer que par leur somme ; ordre de grandeur, 6035 + 20
  niveaux. `secteur_perime` compare les points stockés du critère « Attractivité du secteur » au
  barème du NAF d'aujourd'hui ; `niveau_change_par_le_secteur`, le niveau stocké à celui du score
  corrigé du seul secteur. Extrait : `$T` l. 4, ci-dessus.
- **M18, usage des index** (Q10 « Index `(company_id, score)` » ; relecture (7)). Lignes lues par
  chaque index depuis le démarrage du serveur : `(company_id, score)` 10590672, unique `company_id`
  12713107, `score` 55411591, `level` et `confidence` 5295226 chacun, clé primaire 1 ; parcours de
  la table sans index : 11216679 lignes. `count_read` compte des lignes lues, non des requêtes.
  Aucun index n'est sans usage, et `(company_id, score)` sert : à garder (Q10). Ses 10590672
  lectures font environ 220 parcours complets des 48135 lignes, quatre par heure (supposé : par les
  réchauffages de 30 min, requêtes non attribuées). Dev : 2097281 en 38608 s (`$G`).
  `sed -n '16,22p;28,29p' $T`
  ```
  M18	opportunity_scores	NULL	11216679	11216679
  M18	opportunity_scores	opportunity_scores_company_id_score_index	10590672	10590672
  M18	opportunity_scores	opportunity_scores_company_id_unique	12713107	12713107
  M18	opportunity_scores	opportunity_scores_confidence_index	5295226	5295226
  M18	opportunity_scores	opportunity_scores_level_index	5295226	5295226
  M18	opportunity_scores	opportunity_scores_score_index	55411591	55411591
  M18	opportunity_scores	PRIMARY	1	1
  mesure	secondes_depuis_le_demarrage
  M18b	196621
  ```
- **M20, libellé, top 10 et outre-mer** (relecture (7) ; défauts (6), (7) et (9)).
  - M20a : les 48335 scores ont un libellé de fraîcheur en mois décimaux, comme en dev : le défaut
    (6) touche toutes les lignes de prod.
  - M20b : le dixième score vaut 99 ; 9 scores sont au-dessus (les 9 à 100, M10a) et 2 valent 99 :
    la dixième place du tableau de bord se joue entre ces 2 ex aequo, et l'ordre des 9 premiers
    entre eux, sans départage (défaut (7)). `au_dessus` compte les scores strictement supérieurs au
    dixième, `ex_aequo_a_la_dixieme` ceux qui l'égalent, sur les entreprises non retirées, comme la
    requête du tableau de bord, qui passe par le modèle `Company` (Q2). Dev : 100, 0 et 18.
  - M20c : 863 scores d'au moins 60, de cinq départements d'outre-mer (préfixes distincts de 3
    caractères), tombent sous la clé `97` ; aucun sous `98`, faute de ligne (défaut (9)). Dev : 833.
  `sed -n '32,37p' $T`
  ```
  mesure	scores	mois_decimaux
  M20a	48335	48335
  mesure	score_dixieme	au_dessus	ex_aequo_a_la_dixieme
  M20b	99	9	2
  mesure	cle	scores_60_et_plus	departements_regroupes
  M20c	97	863	5
  ```
- **M22a, durée du recalcul complet du 2026-08-20** (Q10 « Passe `--force` planifiée », préalable ;
  Q6). 42927 scores créés avant le 2026-08-20 ont été recalculés ce jour-là, de 13:16:19 à
  13:20:50 UTC, en 271 s, soit 158 par seconde (dev : 2000 en 19 s, 105 par seconde). Une passe
  complète des 48335 scores d'aujourd'hui durerait environ 5 min à ce débit (supposé : même débit
  qu'au 2026-08-20) : lancée à 00:00 Paris, elle finirait bien avant 00:45 Paris. Précise Q6 :
  42927, non 42935 (48135 − 5200) ; les 8 d'écart sont des scores créés le 2026-08-20 avant le
  recalcul, ou dont la création et le calcul diffèrent d'une seconde (supposé, non départagé).
  `sed -n '42,43p' $T`
  ```
  mesure	scores_recalcules	debut	fin	duree_s
  M22a	42927	2026-08-20 13:16:19	2026-08-20 13:20:50	271
  ```
- **M22b, réglages des verrous** (Q10 « Retrait de l'`ON UPDATE` » et « Passe `--force`
  planifiée »). Isolation `REPEATABLE-READ`, attente d'un verrou de ligne 50 s
  (`innodb_lock_wait_timeout`), attente d'un verrou de métadonnées 31536000 s, soit 365 jours
  (`lock_wait_timeout`) : les valeurs de dev. Les deux Q10 tiennent : la migration joue site fermé,
  à l'étape 5 de `deploy.sh`, sans requête ouverte qui la ferait attendre ; une passe `--force` qui
  déborderait sur la reconstruction de 00:45 Paris attendrait 50 s chaque verrou, puis échouerait
  cible par cible.
  `sed -n '44,45p' $T`
  ```
  mesure	isolation	attente_verrou_ligne_s	attente_verrou_metadonnees_s
  M22b	REPEATABLE-READ	50	31536000
  ```
- Précisé dans le corps : Q5, Q6, Q7 (M8, M10a), Q8 (1), (2), (6), (7) et (9), Q9, Q10 (« Retrait
  de l'`ON UPDATE` », « Passe `--force` planifiée », « Index »), relecture (2), (5) et (7).

## Écarts A/B tranchés par la fusion (2026-10-24)

Liste des écarts entre les relevés indépendants A et B (gardés hors dépôt) qui portent sur cette table : 13 des 34 de la fusion, numérotés comme elle. Chacun a été tranché par une commande, dont la sortie est à la question citée ; seuls certains y portent la mention « Écart A/B tranché ». Ajoutée le 2026-10-25 après la revue. Les mesures de production versées plus haut priment sur ce qu'elles corrigent (« Corrigé par la prod »).

1. opportunity_scores Q1 — `add_missing_indexes` réécrite deux fois (A) ou copies suivies par `--follow` (B) : B (`git log --follow --name-status` montre C052 et C057 ; sans `--follow`, un seul commit `a61da44`).
2. opportunity_scores Q8 (2) — fraîcheur figée : A 38260 / 87980 / 8697, B 24670 / 56807 / 8540 : A retenu, précisé (38260 = 37411 baisses + 849 hausses, 87980 = solde de 92158 perdus) ; B vieillissait depuis `calculated_at`, avancé par l'ON UPDATE sur 15633 lignes (avec la vraie date : 37941 baisses, 92937 points).
3. opportunity_scores Q8 (2) — taille figée : A 9598, B 3855 : les deux justes (effectif changé / points changés, 5743 restent dans le palier) ; 3855 retenu pour le score.
4. opportunity_scores Q7 — scores de dev antérieurs au recalcul de prod du 2026-08-20 : B écrivait 15984 sur 16007, sa propre sortie et la commande de la fusion donnent 15882.
5. opportunity_scores Q8 (2) — raisons arrivées après le calcul : B 9531 (5,4 j) mesurés sur `calculated_at` ; sur la vraie date, 14503 (toutes les gravités figées), 6,7 j.
6. opportunity_scores Q8 (7) — top 10 d'Analytics « pouvant différer » de celui du tableau de bord (A) : la page Analytics n'affiche aucun top 10 (`git grep topOpportunities -- resources/js` : Dashboard seul).
7. opportunity_scores Q8 (8) — « score 60+ » : défaut (A) ou interne (B) : défaut (faux) ; 60 est l'ancienne borne de `good` (`44cc49b^`), seuil posé le 2026-03-06, et 8211 des 27663 scores ≥ 60 sont `medium` (dev).
8. opportunity_scores Q4 — `/api/analytics/companies-map` sous la carte d'accueil (A) ou Analytics (B) : les deux pages l'appellent (`GeographicMap.tsx:189`, `HomeMap.tsx:682`).
9. opportunity_scores Q6 — entrée du cron : `41ab11d`, `eccf77e`, `3d63a08` (A) ou `eccf77e` (B) : les deux (`Kernel.php` le 2026-03-16, `bootstrap/app.php` le 2026-03-17, `Kernel.php` vidé le même soir).
10. opportunity_scores Q6 — W2 jamais rejouée en prod depuis le 2026-08-20 « lancée avant, ou jamais » (B) : ajouté « ou après, sans ligne à reclasser » (`$aReclasser === 0`).
11. opportunity_scores Q8 (6) — libellé de fraîcheur à 13 décimales (B seul) : vérifié (Carbon 3.15.0, `diffInMonths` décimal, 44622 lignes de dev sur 44622).
12. opportunity_scores Q2 — fabrique aux anciennes bornes (B seul) et portées `byLevel`/`minScore` jamais appelées (A seul) : vérifiés.
13. opportunity_scores Q3 — `scores:recalculate-with-financials` cumule ses bonus si on la rejoue (A seul) : vérifié (`$newScore = $score + $bonusPoints`, score stocké).
