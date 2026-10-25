# vendeur_scores

Preuves fusionnées des relevés A et B (#290, étape 3 de `database/audit/METHODE.md`), 2026-10-24.
Sources : relevé A (mesures de dev de 14:24 à 15:01 UTC) et relevé B (14:25 à 15:15 UTC), gardés
hors dépôt ; fusion : chaque écart tranché par une commande lancée de 15:24 à 16:05 UTC, heure
donnée avec chaque extrait. `$DB` = `{ echo 'SET SESSION TRANSACTION READ ONLY; SET time_zone = "+00:00"; SET SESSION information_schema_stats_expiry = 0;'; cat; } | docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; une requête s'écrit
`echo "…" | $DB`. Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, le
2026-10-20 à 08:16 UTC) ; `$P` = `database/audit/complement-scores-prod.txt` (M1 à M6, lancée vers
14:22 UTC le 2026-10-24) ; `$V` = `database/audit/verification-urgents-prod.txt` ; `$Q` =
`database/audit/complement-scores-fusion-prod.txt` (M7 à M15, 2026-10-24 de 16:38:31 à 16:42:45
UTC ; lecture : section « Mesures de production du 2026-10-24 », que désignent les renvois
« dernière section ») ; `$T` = `database/audit/complement-scores-relecture-prod.txt` (M16 à M23,
2026-10-25 de 03:52:33 à 03:54:50 UTC ; lecture : section « Mesures de production du 2026-10-25 »).
Dev : `$D` = sortie
de dev de `complement-scores.sql` (2026-10-24, 14:17 UTC) et `$F` = sortie de dev de
`database/audit/complement-scores-fusion.sql` (M7 à M15, 2026-10-24 de 15:49:19 à 15:49:44 UTC),
et `$G` = sortie de dev de `database/audit/complement-scores-relecture.sql` (M16 à M23, 2026-10-24 à
20:01 UTC), gardées hors dépôt. Heures en UTC, sauf « Paris » ; l'application tourne en UTC (`config/app.php`) ;
en octobre 2026 avant le 25, 22:00 Paris = 20:00 UTC et 00:30 Paris = 22:30 UTC. Un chiffre de dev
est marqué « dev ». Les crons de dev ont passé pour la dernière fois la nuit du 2026-10-22 au 23 ;
aucun scan BODACC n'a tourné en dev depuis le 2026-10-22 19:12 : la population de dev mesurée ici
est celle de la passe du 2026-10-22 22:30 (`opportunity_scores.md`, Q5). La population vendeur =
SIREN à modification BODACC sur 24 mois, hors SIREN à cession de 2024-2025 (Q3). Commandes lancées
depuis la racine du dépôt.

## Q1 — Schéma

- 10 colonnes (dev, 15:39) : `siren` `varchar(9)` unique, `score` `tinyint unsigned`, `level` ENUM
  (`tres_probable`, `probable`, `possible`, `faible`), `confidence` ENUM (`high`, `medium`, `low`),
  `details` json et `recommendation` text obligatoires, `calculated_at` `timestamp NOT NULL` sans
  défaut ni `ON UPDATE` ; index `score`, `level` ; aucune clé étrangère (rattachement par SIREN, le
  SIREN d'un vendeur n'étant pas toujours dans `companies`).
  `echo "SELECT GROUP_CONCAT(CONCAT(column_name, ' ', column_type, IF(is_nullable = 'NO', ' NN', ''), IF(column_default IS NOT NULL, CONCAT(' =', column_default), ''), IF(extra <> '', CONCAT(' [', extra, ']'), '')) ORDER BY ordinal_position SEPARATOR ' | ') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'vendeur_scores'; SELECT index_name, IF(non_unique = 0, 'unique', ''), GROUP_CONCAT(column_name) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'vendeur_scores' GROUP BY index_name, non_unique;" | $DB`
  ```
  id bigint unsigned NN [auto_increment] | siren varchar(9) NN | score tinyint unsigned NN | level enum('tres_probable','probable','possible','faible') NN |
  confidence enum('high','medium','low') NN | details json NN | recommendation text NN | calculated_at timestamp NN | created_at timestamp | updated_at timestamp
  PRIMARY unique id | vendeur_scores_level_index level | vendeur_scores_score_index score | vendeur_scores_siren_unique unique siren
  ```
- Prod (M1) : `calculated_at` sans défaut ni `ON UPDATE`, comme la dev ; index de prod non mesurés
  (M7). (Corrigé par la prod : index et empreinte des colonnes identiques à la dev ; table créée en
  prod le 2026-05-26 à 13:33:11 par sa migration, deux minutes avant sa première ligne (13:35:49) ;
  compteur 339029 pour 339028 lignes, ids 1 à 339028 : aucune ligne supprimée en prod ; `$Q` l.
  34-37, 48 et 56 ; dernière section.)
  `sed -n '14,16p' $P`
  ```
  vendeur_scores	calculated_at	timestamp	0	NULL	0
  vendeur_scores	created_at	timestamp	1	NULL	0
  ```
- Une migration (`7e79f70`, 2026-05-21, lot 26 en dev), jamais modifiée, jouée sous MySQL 8.0
  (`explicit_defaults_for_timestamp` à ON) : contre-épreuve de la cause supposée de l'`ON UPDATE`
  d'`opportunity_scores`. `2026_10_08_000001_drop_backup_tables` supprime `vendeur_scores_avant_force`,
  copie « créée à la main » (supposé : avant la première passe `--force`), absente de dev.
  `git log --follow --format='%h %ad' --date=short -- database/migrations/2026_05_21_000002_create_vendeur_scores_table.php` ;
  `sed -n '9p;16p' database/migrations/2026_10_08_000001_drop_backup_tables.php`
  ```
  7e79f70 2026-05-21
  Schema::dropIfExists('vendeur_scores_avant_force');
  ```
- Identifiants 1 à 288798 contigus, compteur à 288799 : aucune ligne supprimée en dev depuis la
  restauration du 2026-08-17 (15:12:09) (dev, 15:34).
  `echo "SELECT MIN(id), MAX(id), COUNT(*) FROM vendeur_scores; SELECT auto_increment, create_time FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'vendeur_scores';" | $DB`
  ```
  1	288798	288798
  288799	2026-08-17 15:12:09
  ```

## Q2 — Modèle

- Aucun modèle Eloquent (seulement le DTO `App\Services\Scoring\DTOs\VendeurScore`) : écritures et
  lectures par `DB::table` et SQL brut. Valeurs écrites dans les ENUM : `level` par
  `VendeurScorer::resolveLevel()` (70 / 50 / 30), `confidence` par `resolveConfidence()` ; écriture
  par `updateOrInsert`, sans `INSERT IGNORE`. Score = critères de base normalisés sur 100, plus les
  bonus (annonce, dissolution), plafonné à 100.
  `git grep -n -E "class VendeurScore\b|table = 'vendeur_scores'" -- app` ; `sed -n '46,96p' app/Services/Scoring/VendeurScorer.php | grep -E 'isBonus|baseMax|bonusRaw|min\(100|=> .(tres_probable|probable|possible|faible).'`
  ```
  app/Services/Scoring/DTOs/VendeurScore.php:5:class VendeurScore   (aucun modèle)
  if ($criterion->isBonus()) { $bonusRaw += $result['score']; } else { $baseScore += $result['score']; $baseMax += $result['max']; }
  $score = min(100, $baseNormalized + $bonusRaw);
  $score >= 70 => 'tres_probable', $score >= 50 => 'probable', $score >= 30 => 'possible', default => 'faible',
  ```
- Dev : niveaux et confiances dans leurs bornes, et chaque `score` égal à la règle du scorer
  appliquée à ses `details` (relevé A, 14:47:53).
  ```
  tres_probable 1228 70 97 · probable 32519 50 69 · possible 82019 30 49 · faible 173032 10 29
  high 151040 · medium 35951 · low 101807
  288798 lignes, 0 score différent de la règle
  ```
- Clés lues par les critères : `code_naf`, `company_id`, `date_creation_entreprise`,
  `date_naissance_dirigeant`, `nb_signaux`, `siren`, `types_signaux` ; trois critères relisent la
  base : `DissolutionAmiableCriterion` (`bodacc_scan` sur 36 mois, `LOWER(bodacc_raw) LIKE` sur tout
  le JSON, motif coupé à 80 octets par `substr`), `ListingDetectedCriterion` (`listings`),
  `RetardDepotCriterion` (`financial_data`) ; âge, ancienneté et retard de dépôt dépendent de la date
  du jour.
  `git grep -ho "data\['[a-z_]*'\]" -- app/Services/Scoring/Criteria/Vendeur | sort -u | tr '\n' ' '` ;
  `grep -n -E 'WINDOW_MONTHS = |LOWER\(bodacc_raw\)|substr\(' app/Services/Scoring/Criteria/Vendeur/DissolutionAmiableCriterion.php`
  ```
  data['code_naf'] data['company_id'] data['date_creation_entreprise'] data['date_naissance_dirigeant'] data['nb_signaux'] data['siren'] data['types_signaux']
  WINDOW_MONTHS = 36;   ->whereRaw('LOWER(bodacc_raw) LIKE ?', ['%dissolution%'])   '"' . substr(strip_tags((string) $descriptif), 0, 80) . '"'
  ```
- Notes « sans donnée » : retard de dépôt 0 sur 15 et âge 0 sur 30 quand la donnée manque, mais
  ancienneté inconnue 5 sur 15 (« score neutre »), types de signaux inconnus 0 sur 20 ; tous
  comptés au dénominateur (Q8 (9)).
  `grep -rn -E "'score' => [0-9]+, 'max' => [0-9]+, 'details' => '(Âge|Aucune donnée|Données comptables|Ancienneté inconnue|Types de signaux)" app/Services/Scoring/Criteria/Vendeur | cut -d: -f1,2,3 | sed 's|app/Services/Scoring/Criteria/Vendeur/||'`
  ```
  RetardDepotCriterion.php:21 (0/15, entreprise non identifiée) · :29 (0/15, aucune donnée comptable)
  TypeSignauxCriterion.php:21 (0/20) · AncienneteCriterion.php:19 (5/15, score neutre) · AgeDirigeantCriterion.php:29 (0/30, inconnu) · :39 (0/30, invalide)
  ```

## Q3 — Écrivains

Inventaire : `git grep -n -e 'vendeur_scores' -- app routes bootstrap database/seeders database/factories`
(écritures : `CalculateVendeurScoresCommand.php:144`, `ResolveListingSirensCommand.php:177`,
`SyncVendeursToCompaniesCommand.php:273`, `VendeurEnrichmentController.php:199`) ; aucune
suppression, aucune écriture SQL brute.

- W1 — `vendeur:calculate-scores`, cron quotidien à 00:30 Paris (`withoutOverlapping()`, 1440 min) :
  population = SIREN à `modification` publiée depuis 24 mois, `scan_year` des trois dernières
  années, hors SIREN à `cession_fonds` de 2024-2025 (écrits en dur ; ce sont des acquéreurs, R11) ;
  sans `--force`, `LEFT JOIN vendeur_scores … whereNull('vs.siren')` ; agrégation par SIREN,
  `orderBy('m.siren')->chunk(500)` ; `updateOrInsert` sur `siren` avec `calculated_at`, `updated_at`
  et `created_at = now()` ; `details` par `json_encode(…, JSON_INVALID_UTF8_IGNORE) ?: '{}'` ; une
  exception est attrapée et seulement affichée ; purge de `VENDEUR_STATS` et `vendeurAnalyse('')`.
  `sed -n '34,42p;84,96p;134p;140,156p;160,162p;174,175p' app/Console/Commands/CalculateVendeurScoresCommand.php` ; `sed -n 69,75p bootstrap/app.php`
  ```
  $cutoff = now()->subMonths(24)->format('Y-m-d'); $scanYears = $this->resolveScanYears();
  ->where('type_annonce', 'cession_fonds') ->whereIn('scan_year', [2024, 2025])
  if (! $this->option('force')) { $query->leftJoin('vendeur_scores AS vs', 'vs.siren', '=', 'm.siren') ->whereNull('vs.siren'); }
  $query->orderBy('m.siren')->chunk(500, function ($rows) use ($scorer, &$stats, &$processed, $bar, $limit) {
  DB::table('vendeur_scores')->updateOrInsert( ['siren' => $data['siren']], [ … 'details' => json_encode($vendeurScore->criteria, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE) ?: '{}',
      … 'calculated_at' => now(), 'updated_at' => now(), 'created_at' => now(), ] );
  } catch (\Throwable $e) { $stats['errors']++; $this->error("\nErreur pour {$row->siren}: {$e->getMessage()}"); }
  Cache::forget(CacheKeys::VENDEUR_STATS); Cache::forget(CacheKeys::vendeurAnalyse(''));
  $schedule->command('vendeur:calculate-scores') ->dailyAt('00:30') ->timezone('Europe/Paris') ->withoutOverlapping() ->runInBackground()
  ```
  `updateOrInsert` met à jour avec toutes les valeurs, `created_at` compris (Laravel 12.70.1).
  `grep -n -A16 'public function updateOrInsert' vendor/laravel/framework/src/Illuminate/Database/Query/Builder.php | grep -E 'exists|insert|update\('` ; `grep -n -A1 '"name": "laravel/framework"' composer.lock`
  ```
  4270- $exists = $this->where($attributes)->exists();   4277- return $this->insert(array_merge($attributes, $values));   4284- return (bool) $this->limit(1)->update($values);
  1306- "version": "v12.70.1",
  ```
- Le parcours saute un lot de 500 sur deux, comme `scoring:calculate` (`opportunity_scores.md`, Q3) :
  chaque SIREN noté sort de `whereNull('vs.siren')`, la page suivante, à `OFFSET` croissant, saute
  500 SIREN. Preuve : Q5.
- W2 — la même commande avec `--force`, cron hebdomadaire le dimanche à 22:00 Paris
  (`withoutOverlapping(180)`, « 3 h de verrou pour ~1 h 07 mesurées en prod ») : toute la
  population, sans saut (aucun filtre sur la table écrite) ; chaque page relance l'agrégation entière
  avec un `OFFSET` croissant (code).
  `sed -n '64,67p;77,84p' bootstrap/app.php`
  ```
  // La passe complète coûte **1 h 07 en prod** (226 155 SIREN, ~56/s le 19/08/2026) : elle ne tient donc pas dans les 15 minutes qui séparent 00:30 du rebuild de 00:45.
  $schedule->command('vendeur:calculate-scores --force') ->weeklyOn(0, '22:00') ->timezone('Europe/Paris') ->withoutOverlapping(180) // 3 h de verrou pour ~1 h 07 mesurées en prod
  ```
- W3 — `listings:resolve-sirens --source=all --limit=200`, cron quotidien à 08:00 Paris : au plus
  200 SIREN dont une annonce vient d'être rattachée, présents en `modification` sur 24 mois, sans
  `types_signaux` ni exclusion des cessions ; garde `created_at`.
  `sed -n '121p;150,156p;167,169p;187p' app/Console/Commands/ResolveListingSirensCommand.php` ; `sed -n 465,468p bootstrap/app.php`
  ```
  $this->recalculateVendeurScores(array_slice($resolvedSirens, 0, 200), $vendeurScorer);
  ->whereIn('m.siren', $sirens) … ->where('m.type_annonce', 'modification') ->whereDate('m.date_publication', '>=', $thresholdDate)
  $existingCreatedAtBySiren = DB::table('vendeur_scores') … ->pluck('created_at', 'siren');
  'created_at' => $existingCreatedAtBySiren->get($row->siren, $timestamp),
  $schedule->command('listings:resolve-sirens --source=all --limit=200') ->dailyAt('08:00')
  ```
- W4 — `bodacc:sync-vendeurs` (manuel, aucun cron) : les 500 premiers SIREN nouvellement insérés
  dans `companies`, sans `types_signaux`, sans exclusion des cédants, `created_at = now()`.
  `sed -n '214p;273p;283p' app/Console/Commands/SyncVendeursToCompaniesCommand.php` ; `grep -c 'sync-vendeurs' bootstrap/app.php`
  ```
  $toScore = array_slice($newSirens, 0, 500);   DB::table('vendeur_scores')->updateOrInsert(   'created_at' => now(),
  0
  ```
- La clé `types_signaux` n'est fournie que par W1 et W5 (#196).
  `git grep -c -e 'AS types_signaux' -- app/Console/Commands/ResolveListingSirensCommand.php app/Console/Commands/SyncVendeursToCompaniesCommand.php app/Console/Commands/CalculateVendeurScoresCommand.php app/Http/Controllers/ModuleVendeur/VendeurEnrichmentController.php`
  ```
  app/Console/Commands/CalculateVendeurScoresCommand.php:1
  app/Http/Controllers/ModuleVendeur/VendeurEnrichmentController.php:1
  ```
- W5 — bouton « Recalculer le score » de la fiche vendeur,
  `POST /api/module-vendeur/vendeurs/{siren}/recalculate-score`
  (`VendeurEnrichmentController::recalculateVendeurScore`, `throttle:10,1`) : exclut les cédants,
  mais classe les signaux par `LIKE` sur tout `bodacc_raw` (W1 : sur `modificationsgenerales`) ;
  `json_encode($result->criteria)` sans option ; garde `created_at` ; toute exception rend une
  erreur 500 (« Erreur lors du recalcul du score »).
  `sed -n '173,182p;199,211p;219,223p' app/Http/Controllers/ModuleVendeur/VendeurEnrichmentController.php` ; `grep -n 'recalculate-score' resources/js/pages/ModuleVendeur/VendeurDetail.tsx`
  ```
  WHEN LOWER(COALESCE(m.bodacc_raw, '')) LIKE '%dirigeant%' OR … THEN 'direction'
  'details' => json_encode($result->criteria),
  'created_at' => DB::table('vendeur_scores')->where('siren', $siren)->exists() ? DB::raw('created_at') : now(),
  } catch (\Exception $e) { Log::error('Exception recalcul score vendeur', …); return $this->apiError('Erreur lors du recalcul du score.', 500); }
  635: url={`/api/module-vendeur/vendeurs/${vendeur.siren}/recalculate-score`}
  ```
  Un motif de dissolution coupé à 80 octets au milieu d'un caractère accentué fait rendre `false` à
  `json_encode` sans option (vérifié) ; ce que MySQL fait de `false` dans une colonne JSON n'est pas
  rejoué (il faudrait écrire) : supposé, écriture en échec puis réponse 500. Dev : 41 SIREN dont la
  dissolution la plus récente a un motif coupé ainsi, 26 vendeurs affichés (relevé B, 14:53:46 ;
  supposé : `strip_tags` non rejoué en SQL).
  `docker compose exec -T app php -r 'var_dump(json_encode(["d" => "\"" . substr("Dissolution anticipée", 0, 20) . "\""]), json_last_error_msg());'`
  ```
  bool(false)
  string(56) "Malformed UTF-8 characters, possibly incorrectly encoded"
  ```

## Q4 — Lecteurs

Inventaire de Q3 (lectures : `RebuildVendeurPotentielsCommand.php:166`, `VendeurRepository.php:56,
393, 541, 943, 1498, 1679, 1773`, `AdminStatusService.php:162-164`). Aucun lecteur de `created_at`,
`updated_at` ni `calculated_at`.
`git grep -n -E "vs\.(created_at|updated_at|calculated_at)|vendeur_scores\.(created_at|updated_at|calculated_at)" -- app resources/js` (vide).

- L1 — `vendeur:rebuild-potentiels` : `MAX(vs.score)`, `MAX(vs.level)`, `MAX(vs.confidence)` copiés dans
  `vendeur_potentiels` à 00:45 Paris (pages Vendeurs, carte d'accueil, recherche, export de la
  carte) (`RebuildVendeurPotentielsCommand.php:156-158, 166`).
- L2 — Fiche vendeur `/module-vendeur/vendeurs/{siren}` (`getVendeurDetail`, `buildFallbackDetail`) :
  score, niveau, confiance, détail des critères et recommandation, en direct, sans cache
  (`VendeurRepository.php:393, 436-440, 541`).
- L3 — Tableau de bord vendeur (`getStats`) et Analyse (`getAnalyseAggregates`) : jointure sur
  `vendeur_potentiels` non patrimoniale, caches `vendeur.stats.v7` et `vendeur.analyse.v9.*` (93600 s,
  réchauffés par la reconstruction, purgés par W1). Le code dit pourquoi : la table « déborde de la
  fenêtre 24 mois ». (Corrigé après relecture (5) : W1 ne vide que `vendeur.stats.v7` et la vue par
  défaut de l'Analyse, `vendeurAnalyse('')`, non les vues par famille.)
  `sed -n '48,58p' app/Repository/VendeurRepository.php`
  ```
  // ⚠️ Jointure obligatoire : `vendeur_scores` ignore le drapeau patrimonial ET déborde de la fenêtre 24 mois (177 738 scores pour 152 555 potentiels). …
  SELECT COUNT(*) AS nb_scores, SUM(vs.level = 'tres_probable') AS nb_tres_probable FROM vendeur_scores vs JOIN vendeur_potentiels vp ON vp.siren = vs.siren AND vp.is_patrimonial = 0
  ```
- L4 — Carte du module (`getVendeurCompaniesMap`, `:1498`, cache 3600 s) ; annonces et listings
  (`:1679`, `:1773`, cache `vendeur.annonces_base.v2` 1800 s) ; tableau des annonces de la carte
  d'accueil (`CarteController.php:987-988`). (Corrigé après relecture (5) : ce cache ne porte que les
  annonces « plan de cession », `:1670` ; les listings, `:1730-1776`, sont lus sans cache.)
- L5 — Admin : « Scores vendeur calculés » = toute la table, « Très probables (cession) » et
  couvertures du module Vendeur sur toute la table, sans filtre de population ; cache
  `admin.status.aggregates` (600 s).
  `sed -n '162,164p;206,207p;239,249p' app/Services/AdminStatusService.php | cut -c1-120`
  ```
  UNION ALL SELECT 'vendeur_scores', COUNT(*) FROM vendeur_scores   UNION ALL SELECT 'vendeur_tres_probable', COUNT(*) FROM vendeur_scores WHERE level = 'tres_probable'
  ['table' => 'vendeur_scores', 'label' => 'Scores vendeur calculés', …   ['table' => 'vendeur_scores', 'label' => 'Très probables (cession)', …
  ['label' => 'Score probabilité calculé', 'value' => $nbVendeurScores, 'total' => max(1, $scanSirens), …
  ```
- Tests : `VendeurScoresHorsScorerTest` fige « types de signaux à zéro » pour W3 et W4 ;
  `SelectionScoresTest` fige l'exclusion des seules cessions de 2024-2025 ; `ScorersGoldenTest`.
  Aucun test du saut de lots.

## Q5 — Fraîcheur

- Saut d'un lot sur deux, prouvé en dev : la passe incrémentale du 2026-10-22 (22:30:31 → 22:31:43)
  a noté les pages impaires de 500 SIREN et sauté les pages paires : 4096 notés, 4000 laissés sans
  score ; population rejouée à la fenêtre de la passe (2024-10-22, années 2024 à 2026). Les 4000 ont
  des modifications insérées du 2026-08-21 au 2026-10-22 (relevé B, 14:55). M11b sur dev redonne le
  même partage.
  `echo "WITH pop AS (SELECT DISTINCT m.siren FROM bodacc_scan m LEFT JOIN (SELECT DISTINCT siren AS cs FROM bodacc_scan WHERE type_annonce = 'cession_fonds' AND scan_year IN (2024, 2025) AND siren IS NOT NULL AND siren != '') cessed ON cessed.cs = m.siren WHERE m.scan_year IN (2024, 2025, 2026) AND m.type_annonce = 'modification' AND m.date_publication >= '2024-10-22' AND m.siren IS NOT NULL AND m.siren != '' AND cessed.cs IS NULL), lot AS (SELECT pop.siren, CASE WHEN vs.id IS NULL THEN 'sans_score' WHEN vs.calculated_at BETWEEN '2026-10-22 22:30:00' AND '2026-10-22 22:32:00' THEN 'score_22' ELSE 'autre' END AS etat FROM pop LEFT JOIN vendeur_scores vs ON vs.siren = pop.siren), sel AS (SELECT siren, etat FROM lot WHERE etat IN ('sans_score', 'score_22')), rang AS (SELECT siren, etat, ROW_NUMBER() OVER (ORDER BY siren) AS r FROM sel) SELECT etat, COUNT(DISTINCT FLOOR((r - 1) / 500)), COUNT(*), GROUP_CONCAT(DISTINCT FLOOR((r - 1) / 500) + 1 ORDER BY FLOOR((r - 1) / 500)) FROM rang GROUP BY etat; SELECT MIN(calculated_at), MAX(calculated_at), COUNT(*) FROM vendeur_scores WHERE calculated_at BETWEEN '2026-10-22 22:00:00' AND '2026-10-22 23:00:00';" | $DB` (15:25) ; `sed -n '/^M11b/p' $F`
  ```
  sans_score	8	4000	2,4,6,8,10,12,14,16
  score_22	9	4096	1,3,5,7,9,11,13,15,17
  2026-10-22 22:30:31	2026-10-22 22:31:43	4096
  M11b	2026-10-22 22:30:31	notes_par_la_passe	4096	9	4096	1	17
  M11b	2026-10-22 22:30:31	sans_score	4000	8	0	2	16
  ```
- Les passes incrémentales de dev notent des comptes de la forme k × 500 + reste (2793, 5500, 3776,
  6061, 5350, 4096) ; en prod, celles du 2026-10-21 et du 2026-10-23 valent 1500 et 2000, des
  multiples de 500 (supposé : même saut, M11b) ; la table vendeur figée de prod compte 1500 vendeurs
  sans score (236758 − 235258), autre multiple de 500. (Corrigé par la prod : saut prouvé pour la
  passe du 2026-10-23, commencée à 22:30:41 : 2000 SIREN notés, tous dans les pages impaires 1, 3,
  5 et 7, et 1680 sans score, tous dans les pages paires 2, 4, 6 et 8 ; M11b, `$Q` l. 108-109 ; les
  1680 sont toute la population sans score, M11a.)
  `sed -n '/^M12a/p' $F | tail -8` ; `sed -n '82,87p' $P` ; `grep '^vendeur_potentiels\s' $R | grep -o -E '"(id|vendeur_score)":[0-9]+'`
  ```
  M12a 2026-10-03 22 2793 · 2026-10-04 20 133886 · 2026-10-08 22 5500 · 2026-10-09 22 3776 · 2026-10-19 22 6061 · 2026-10-20 22 5350 · 2026-10-22 22 4096
  vendeur_scores 2026-10-18 208500 · 10-19 82658 · 10-20 2365 · 10-21 1500 · 10-22 1832 · 10-23 2000
  "id":236758   "vendeur_score":235258
  ```
- Passe complète du dimanche (W2). Dev : le 2026-10-04 de 20:01:04 à 20:30:10, 133886 lignes,
  interrompue (aucun passage de `vendeur:calculate-scores` inscrit ce soir-là dans `cron_runs`,
  supposé : machine éteinte). Prod : le 2026-10-18, 208500 lignes datées du 18 et 82658 du 19, la
  dernière à 01:37:47 (relevé du 2026-10-20, lu avant 08:16 UTC) : au moins 5 h 37 après l'heure
  prévue (20:00 UTC), contre « 1 h 07 » et un verrou de 3 h dans `bootstrap/app.php`, en recouvrant
  la passe de 22:30 et la reconstruction de 22:45 (supposé : heure de début non lue, M12) ; 291158
  lignes à 14,4 par seconde, contre 56 le 2026-08-19. Supposé : chaque page de 500 relance toute
  l'agrégation de `bodacc_scan` avec un `OFFSET` croissant (Q3 W2). (Corrigé par la prod : passe
  du 2026-10-18 prouvée de 20:00:44, première ligne, à 01:37:47, dernière ligne et fin inscrite
  dans `cron_runs`, soit 5 h 37 min 03 s, de 48500 à 56000 lignes par heure ; la passe de 22:30 a
  tourné en même temps et fini à 22:31:15 ; les passes des dimanches précédents ont fini à 21:44:16
  (2026-09-20), 21:59:43 (09-27), 22:07:55 (10-04) et 21:56:20 (10-11), soit 1 h 44 à 2 h 08
  après 20:00 (départ lu à 20:00:26 les 09-20 et 09-27, supposé à 20:00 les 10-04 et 10-11, leurs
  lignes ayant été réécrites) : celle du 10-18 a duré 2,6 à 3,2 fois plus ; M12a, `$Q` l. 117-126 ;
  M12c, l. 139, 147, 155, 163, 171 et 172. Cause de cet allongement inconnue (supposé, sans preuve :
  première passe après le passage de la prod à MySQL 8.4, commit `ef773c6` du 2026-10-16, date de
  mise en prod non lue).)
  `sed -n '/^M12c/p' $F` ; `grep '^vendeur_scores' $R | grep -o '"calculated_at":\[[^]]*\]'` ; `sed -n '82,83p' $P`
  ```
  M12c vendeur:calculate-scores success 2026-10-03 22:32:03 · 10-08 22:31:42 · 10-09 22:30:52 · 10-19 22:32:22 · 10-20 22:31:20 · 10-22 22:31:43   (rien le 10-04)
  "calculated_at":["2026-05-26 13:35:49","2026-10-19 01:37:47"]
  vendeur_scores	2026-10-18	208500
  vendeur_scores	2026-10-19	82658
  ```
- Un SIREN déjà noté n'est recalculé que par la passe du dimanche : entre deux passes, un signal
  arrivé depuis (dissolution, annonce) n'entre pas dans son score. Écart A/B tranché : B chiffrait ce
  retard à 3584 vendeurs de dev « en dissolution » dans la table vendeur sans le bonus de 12 points
  ; 3432 d'entre eux ont été notés avant le correctif de casse du bonus (`a733bbf`, 2026-08-18 20:50
  UTC) et jamais refaits en dev, faute de passe complète achevée ; 625 seulement ont une annonce de
  dissolution insérée ou réécrite après leur score (152 notés après le correctif). Le chiffre de B
  est donc surtout un effet de la dev ; en prod, la passe du 2026-10-18 a refait toute la population
  (supposé : achevée). (Corrigé par la prod : achevée, fin inscrite le 2026-10-19 à 01:37:47, M12c,
  `$Q` l. 172.)
  `echo "WITH x AS (SELECT vp.siren, vs.calculated_at FROM vendeur_potentiels vp JOIN vendeur_scores vs ON vs.siren = vp.siren WHERE vp.en_dissolution = 1 AND JSON_EXTRACT(vs.details, '\$.dissolution_amiable.score') = 0), d AS (SELECT x.siren, x.calculated_at, MIN(m.created_at) AS premiere_insertion, MAX(m.updated_at) AS derniere_maj FROM x JOIN bodacc_scan m ON m.siren = x.siren AND m.type_annonce = 'modification' AND m.date_publication >= '2024-10-22' AND LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '\$.fields.modificationsgenerales')), '')) REGEXP 'dissolution|liquidation amiable' GROUP BY x.siren, x.calculated_at) SELECT (calculated_at < '2026-08-18 20:50:18'), (premiere_insertion > calculated_at OR derniere_maj > calculated_at), COUNT(*), MIN(calculated_at), MAX(calculated_at) FROM d GROUP BY 1, 2 ORDER BY 1, 2;" | $DB` (15:32) ;
  `git log -1 --format='%h %ad %s' --date=iso a733bbf`
  ```
  0	1	152	2026-08-18 22:32:08	2026-10-19 22:32:17
  1	0	2959	2026-05-28 13:25:18	2026-08-18 12:15:56
  1	1	473	2026-05-26 14:08:42	2026-08-18 12:15:56
  a733bbf 2026-08-18 22:50:18 +0200 fix(vendeur): le bonus dissolution ratait 31,5 % des cas, faute de casse
  ```
- Hors population : un SIREN sorti de la fenêtre de 24 mois, ou entré parmi les cessions de
  2024-2025, garde son dernier score ; aucun écrivain ne le retire (Q3). Dev : 40714 scores (14 %)
  sans ligne dans la table vendeur reconstruite le 2026-10-22, calculés du 2026-05-26 au 2026-08-18
  16:16:25, dont 568 « très probables » ; la table vendeur de dev a la même population que les scores
  (M11a : 0 absent, 0 en trop). Prod : 40173 scores calculés avant la passe complète du 2026-10-18
  (mai 23927, août 8266, septembre 7980), donc hors population ce jour-là (déduit ; M11a le mesure).
  (Corrigé par la prod : 40063 scores hors de la population d'aujourd'hui, dont 628 des 3210
  « très probables », calculés du 2026-05-26 au 2026-09-27 21:56:11 ; M11a, `$Q` l. 106. Les 110
  autres scores d'avant octobre, 40173 − 40063, sont dans la population d'aujourd'hui avec un score
  ancien (supposé : SIREN revenus dans la fenêtre après la passe du 2026-10-18 par une nouvelle
  modification, la passe de 00:30 ne refaisant pas un score existant). Aucun score n'est
  daté du 1er au 17 octobre : les modifications de 2024 n'étant gardées que pour les derniers jours
  de chaque mois (`bodacc_scan.md`, Q8-1), aucun SIREN n'a quitté la fenêtre entre les passes du
  2026-10-04 et du 2026-10-18 (déduit, comme les 0 ligne restante des passes des 09-06 et 09-13).)
  `echo "SELECT (vp.siren IS NOT NULL), COALESCE(vp.is_patrimonial, -1), COUNT(*), SUM(vs.level = 'tres_probable'), MIN(vs.calculated_at), MAX(vs.calculated_at) FROM vendeur_scores vs LEFT JOIN vendeur_potentiels vp ON vp.siren = vs.siren GROUP BY 1, 2;" | $DB` (15:37) ; `sed -n '/^M11a/p' $F` ; `sed -n '50,53p' $P`
  ```
  1	0	212664	622	2026-05-26 13:57:25	2026-10-22 22:31:43
  0	-1	40714	568	2026-05-26 13:35:49	2026-08-18 16:16:25
  1	1	35420	38	2026-05-28 13:25:18	2026-10-22 22:30:56
  M11a	252084	0	0	4000	40714	1228	568	622	2026-05-26 13:35:49	2026-08-18 16:16:25	0	0	0	644
  vendeur_scores calcul 2026-05 23927 · 2026-08 8266 · 2026-09 7980 · 2026-10 298855
  ```
- Caches : `vendeur.stats.v7` et `vendeur.analyse.v9.*` (93600 s, purgés par W1 à 00:30, réchauffés par
  la reconstruction de 00:45 si elle réussit) ; `vendeur.annonces_base.v2` (1800 s) ;
  `vendeur.companies_map.v3.*` (3600 s) ; `admin.status.aggregates` (600 s). (Corrigé après
  relecture (5) : W1 ne purge que `vendeur.stats.v7` et `vendeurAnalyse('')`, la vue par défaut de
  l'Analyse.)

## Q6 — Historique

- 2026-05-21 (`7e79f70`) : table, W1, `chunk(500)`, `whereNull` et `created_at = now()` dès l'origine :
  le saut d'un lot sur deux et l'écrasement de `created_at` existent depuis la première version ;
  cessions exclues sur 2024-2025 écrites en dur. 2026-05-26 (`9c5f2a4`) : `JSON_INVALID_UTF8_IGNORE`
  et repli `'{}'` ajoutés à W1, W3 et W4, pas à W5 (B seul ; vérifié).
  `git log -p --follow --format='COMMIT %h %ad' --date=short -- app/Console/Commands/CalculateVendeurScoresCommand.php | grep -E "^COMMIT|^[-+].*(chunk\(500|whereNull\('vs.siren'\)|'created_at'|whereIn\('scan_year', \[2024)"` ;
  `git log --format='%h %ad %s' --date=iso -S'JSON_INVALID_UTF8_IGNORE' -- app/Console/Commands app/Http/Controllers/ModuleVendeur` ; `git show 9c5f2a4 --stat --format= | head -4`
  ```
  COMMIT 7e79f70 2026-05-21   + ->whereIn('scan_year', [2024, 2025])   + ->whereNull('vs.siren');   + $query->orderBy('m.siren')->chunk(500, …   + 'created_at' => now(),
  9c5f2a4 2026-05-26 23:03:31 +0200 feature: maj calcule score vendeur
   app/Console/Commands/CalculateVendeurScoresCommand.php  | 2 +-
   app/Console/Commands/ResolveListingSirensCommand.php    | 2 +-
   app/Console/Commands/SyncVendeursToCompaniesCommand.php | 2 +-
   3 files changed, 3 insertions(+), 3 deletions(-)
  ```
- 2026-05-26 13:35 : 46 lignes de dev à « Types de signaux inconnus » (0 sur 20), à la minute où sont
  créées les premières entreprises `bodacc_sync` (13:35:11) : supposé, le premier
  `bodacc:sync-vendeurs` (W4). Toutes de SIREN à cession 2024-2025, donc hors population et jamais
  refaites (dev, 16:04).
  `echo "SELECT COUNT(*), MIN(vs.calculated_at), MAX(vs.calculated_at), SUM(vp.siren IS NULL), SUM(EXISTS (SELECT 1 FROM bodacc_scan b WHERE b.siren = vs.siren AND b.type_annonce = 'cession_fonds' AND b.scan_year IN (2024, 2025))) FROM vendeur_scores vs LEFT JOIN vendeur_potentiels vp ON vp.siren = vs.siren WHERE JSON_UNQUOTE(JSON_EXTRACT(vs.details, '\$.type_signaux.details')) = 'Types de signaux inconnus'; SELECT MIN(created_at) FROM companies WHERE source = 'bodacc_sync';" | $DB`
  ```
  46	2026-05-26 13:35:49	2026-05-26 13:35:51	46	46
  2026-05-26 13:35:11
  ```
- 2026-08-18 : passe `--force` hebdomadaire ajoutée (`94ffea9`, 16:20 UTC) ; correctifs du barème
  secteur (`30e98c4`, 19:29 UTC) et de la casse du bonus dissolution (`a733bbf`, 20:50 UTC). Avant,
  aucun score ne se recalculait. Les scores hors population de dev, calculés au plus tard le
  2026-08-18 à 16:16:25, gardent les règles d'avant ces correctifs (A seul ; vérifié).
  `git log --format='%h %ad %s' --date=iso -S"vendeur:calculate-scores --force" -- bootstrap/app.php` ;
  `git log --format='%h %ad %s' --date=iso -- app/Services/Scoring/Criteria/Vendeur app/Services/Scoring/VendeurScorer.php | sed -n '2,3p'`
  ```
  94ffea9 2026-08-18 18:20:23 +0200 fix(vendeur): le score ne suivait jamais sa donnee — passe --force hebdomadaire
  a733bbf 2026-08-18 22:50:18 +0200 fix(vendeur): le bonus dissolution ratait 31,5 % des cas, faute de casse
  30e98c4 2026-08-18 21:29:52 +0200 fix(vendeur): le bareme secteur ne suivait aucun volume de cession mesurable
  ```
- Le commentaire du cron prouve l'ancien gel par « 217 237 des 217 238 lignes avaient `created_at` =
  `calculated_at` » : mesure sans portée, W1 réécrivant `created_at` à chaque écriture ; en prod le
  2026-10-24, 339023 lignes sur 339028 sont encore égales, passes `--force` comprises.
  `sed -n '57,59p' bootstrap/app.php` ; `sed -n 22p $P`
  ```
  //    dépourvus de score. Un SIREN déjà scoré n'est donc JAMAIS repris — mesuré le 18/08/2026,
  //    217 237 des 217 238 lignes avaient `created_at` = `calculated_at`. …
  vendeur_scores	339028	339026	0	2	0	339023	0	0.0	0
  ```

## Q7 — Mesures de prod

- 2026-10-20 : 331331 lignes, 568,89 Mo, toutes les colonnes renseignées. 2026-10-24 : 339028
  lignes ; `created_at` égal à `calculated_at` sur 339023 ; 154140 SIREN (45,5 %) sans ligne
  `companies` (attendu : rattachement par SIREN) ; aucun doublon ; par jour de calcul : 2026-10-18
  208500, 10-19 82658, 10-20 2365, 10-21 1500, 10-22 1832, 10-23 2000 ; mois de création = mois de
  calcul, ligne à ligne (M3).
  `grep '^vendeur_scores' $R | cut -c1-80` ; `sed -n '22p;50,57p;82,87p;92p' $P`
  ```
  39:vendeur_scores	{"lignes":331331,"taille_mo":568.89,…
  vendeur_scores	339028	339026	0	2	0	339023	0	0.0	0
  calcul 2026-05 23927 · 2026-08 8266 · 2026-09 7980 · 2026-10 298855 | creation 2026-05 23927 · 2026-08 8266 · 2026-09 7980 · 2026-10 298855
  vendeur_scores	339028	154140	0	0
  ```
- Dev : 288798 lignes ; 109655 SIREN sans `companies` ; `created_at` égal à `calculated_at` sur
  288793 ; 5 lignes différentes, dont une recalculée le 2026-06-30 vers 04:00, hors heure d'un cron
  (supposé : W5) (dev, 15:35).
  `sed -n '23p;75p' $D` ;
  `echo "SELECT DATE_FORMAT(calculated_at, '%Y-%m-%d %H'), COUNT(*), MIN(created_at), SUM(updated_at = calculated_at) FROM vendeur_scores WHERE created_at <> calculated_at GROUP BY 1;" | $DB`
  ```
  vendeur_scores	288798	288794	0	4	0	288793	32	0.0	0
  vendeur_scores	288798	109655	0	0
  2026-10-04 20 1 2026-10-04 20:08:46 0 · 2026-05-28 13 3 2026-05-28 13:40:25 0 · 2026-06-30 04 1 2026-05-28 13:31:56 1
  ```
- Critères des scores de dev (population non patrimoniale, 212664) : ancienneté de 120 ans et plus
  (création au 1900-01-01) 555 ; ancienneté inconnue 102941 ; secteur inconnu 99582 ; âge du
  dirigeant inconnu 124707 (relevé B, 14:50 ; lignes 2026 de dev jamais enrichies). Population
  entière : 644 anciennetés de 120 ans et plus, 0 « types de signaux inconnus » (M11a). Retard de
  dépôt à 0 sur 15 pour 288142 scores, dont 287695 sans donnée ; âge à 0 sur 30 pour 137838,
  inconnu ou invalide ; ancienneté inconnue, notée 5 sur 15, pour 106332 (dev, 15:34).
  (Corrigé par la prod : 314720, 299853, 187476 et 97987 sur 340028 scores ; M21a, `$T` l. 39,
  Q8 (9).)
  `echo "SELECT COUNT(*), SUM(JSON_EXTRACT(details, '\$.retard_depot.score') = 0), SUM(JSON_UNQUOTE(JSON_EXTRACT(details, '\$.retard_depot.details')) IN ('Aucune donnée comptable disponible', 'Données comptables indisponibles (entreprise non identifiée)')), SUM(JSON_EXTRACT(details, '\$.age_dirigeant.score') = 0), SUM(JSON_UNQUOTE(JSON_EXTRACT(details, '\$.age_dirigeant.details')) IN ('Âge dirigeant inconnu', 'Âge dirigeant invalide')), SUM(JSON_UNQUOTE(JSON_EXTRACT(details, '\$.anciennete.details')) LIKE 'Ancienneté inconnue%') FROM vendeur_scores;" | $DB`
  ```
  288798	288142	287695	137838	137838	106332
  ```
- Mesures de production qui manquent (numérotation commune aux six fichiers, à la suite de M1 à M6
  de `complement-scores.sql`, regroupées dans `database/audit/complement-scores-fusion.sql`, sortie
  de dev `$F`) :
  - **M7** — index et compteur de la table : unique `siren` en prod ? Dev : Q1. Faite : oui
    (dernière section).
  - **M11a** — population vendeur d'aujourd'hui face à la table : population sans score, scores
    hors population (40173 déduits), très probables de la table, hors population et du module,
    types de signaux inconnus et anciennetés de 120 ans dans la population. Dev : Q5. Faite : 1680,
    40063, 3210, 628, 2640, 0 et 763 (dernière section).
  - **M11b** — pages de 500 SIREN de la dernière passe du soir : le saut d'un lot sur deux se
    voit-il en prod ? Dev : pages impaires notées, paires sautées. Faite : oui, passe du 2026-10-23
    (dernière section).
  - **M12** — heures à plus de 1000 lignes (M12a) et passages de `vendeur:calculate-scores` sur 35
    jours (M12b, M12c) : début, fin et durée de la passe du dimanche, échecs. Dev : Q5. Faite :
    5 h 37 le 2026-10-18, aucun échec (dernière section) ; reste non mesurable : l'heure de début
    des passes des 10-04 et 10-11, dont les lignes ont été réécrites.

## Q8 — Fiabilité

- (1) **Vendeurs sautés un lot sur deux.** Dev : 4000 SIREN de la population (1,6 %) sans score
  après la passe du 2026-10-22, toutes les pages paires (Q5, prouvé) ; la passe suivante en notera
  une partie et en sautera d'autres, la passe du dimanche les rattrape tous (déduit du code). Prod :
  1500 vendeurs sans score dans la table figée du 2026-09-03 et passes de 1500 et 2000, des multiples
  de 500 (supposé : même cause, M11b). (Corrigé par la prod : prouvé, 1680 SIREN de la population
  sans score, toutes les pages paires de la passe du 2026-10-23 ; M11b, `$Q` l. 108-109.) (Précisé
  par la prod : la passe suivante, du 2026-10-24 à 22:30 UTC, a noté 1000 SIREN, multiple de 500,
  et au moins 680 attendent encore (déduit) ; M21a, section du 2026-10-25.) Cause :
  `chunk(500)` par `OFFSET` sur une sélection
  `whereNull('vs.siren')` que l'écriture rétrécit, depuis `7e79f70` (Q3, Q6). Rattachement :
  nouveau, à joindre à `opportunity_scores` (1).
- (2) **Scores hors population jamais retirés.** Dev : 40714 (14 %), dont 568 des 1228 « très
  probables » ; prod : 40173 (11,8 %) déduits, M11a. (Corrigé par la prod : 40063 sur 339028
  (11,8 %), dont 628 des 3210 « très probables », calculés du 2026-05-26 au 2026-09-27 ; M11a, `$Q`
  l. 106.) Calculés sous les règles d'avant le 2026-08-18 en dev (Q6) ; en prod, une partie aussi
  (23927 scores datent de mai, M3). Lus par l'Admin, la fiche vendeur ouverte par lien direct, les annonces et les plans
  de cession (Q4). Cause : aucun écrivain ne supprime. Rattachement : R16 pour les comptes de
  l'Admin ; suppression : nouveau.
- (3) **Passe complète du dimanche plus longue que son créneau.** Prod : au moins 5 h 37 le
  2026-10-18 (supposé : départ à 20:00 non lu), pour 1 h 07 et un verrou de 3 h écrits. (Corrigé
  par la prod : 5 h 37 prouvées, de 20:00:44 à 01:37:47 ; les dimanches précédents, 1 h 44 à 2 h 08,
  déjà plus que les 1 h 07 écrites ; M12a et M12c, `$Q` l. 117-126 et 139-172.) Elle
  recouvre la passe de 00:30 et la reconstruction de 00:45 Paris, qui copie alors des scores à moitié
  refaits (sans effet en prod tant que la reconstruction échoue, #296). Cause supposée : agrégation
  relancée à chaque page, à `OFFSET` croissant (Q3 W2). Dev : passe interrompue le 2026-10-04.
  Prod : M12. Rattachement : nouveau (interne).
- (4) **Score en retard d'au plus une semaine.** Seule la passe du dimanche recalcule un SIREN déjà
  noté (Q5) : âge, ancienneté, retard de dépôt, dissolution ou annonce arrivés dans la semaine
  attendent. Dev : 625 vendeurs « en dissolution » ont une annonce postérieure à leur score (Q5 ; le
  reste des 3584 de B tient à la dev). (Corrigé après relecture (4) : la requête compte une annonce
  de dissolution insérée ou réécrite après le score, le scan du soir réécrivant chaque nuit les
  annonces du mois courant et du précédent ; 152 seulement des 625 ont été notés après le correctif
  du bonus, `a733bbf`, cause plus probable pour les 473 autres ; prod non mesuré, la table vendeur de
  prod étant figée, relecture (6).) Rattachement : #196.
- (5) **Écrivains sans types de signaux ni exclusion des cédants** (W3, W4) : 0 sur 20 au critère
  « Types de signaux » jusqu'au dimanche ; dev : 46 lignes, toutes hors population (Q6), 0 dans la
  population (M11a) ; prod : M11a. (Corrigé par la prod : 0 SIREN de la population à « Types de
  signaux inconnus », la passe du dimanche les ayant refaits ; M11a, `$Q` l. 106.) Rattachement :
  #196.
- (6) **Population fausse à la source.** L'exclusion des « déjà cédés » retire des acquéreurs (le
  SIREN d'une annonce de cession est celui de l'acquéreur, R11 ; dev : 7240 SIREN, `bodacc_scan.md`)
  et ignore les cessions de 2026 (années écrites en dur, #196). (Corrigé par la prod : 8052 des
  308697 SIREN à modification sur 24 mois (2,6 %) sont retirés comme « déjà cédés », dont 7861
  (97,6 %) acquéreurs d'au moins une de ces cessions ; M23, `$T` l. 49.) Rattachement : R11, #196.
- (7) **Bouton « Recalculer » de la fiche** (W5) : signaux classés sur tout le JSON (+22,3 % de
  « direction » en dev, `bodacc_scan.md` Q9-12), donc un autre score que la passe de nuit, qui le
  contredit ensuite (Corrigé après relecture (3) : seule la passe complète du dimanche le remplace,
  celle de 00:30 Paris ne refaisant pas un score existant) ; `json_encode` sans option rend `false` sur un motif coupé au milieu d'un
  caractère (vérifié), d'où, supposé, une écriture en échec et une erreur 500 (dev : 41 SIREN, 26
  vendeurs affichés, supposé). Rattachement : nouveau.
- (8) **`created_at` réécrit à chaque calcul** par W1 et W4 : prod, 339023 lignes sur 339028 à
  `created_at = calculated_at` (Q7) ; la date du premier score est perdue, et le commentaire du cron
  en tire une preuve fausse (Q6). Aucun lecteur (Q4). Rattachement : nouveau (interne).
- (9) **Critères sans donnée comptés au dénominateur** : dev, 288142 scores sur 288798 (99,8 %) à 0
  sur 15 au retard de dépôt, dont 287695 faute de comptes ou d'entreprise ; 137838 à 0 sur 30 à l'âge
  (inconnu ou invalide), alors qu'une ancienneté inconnue vaut 5 sur 15, « score neutre » (Q2, Q7) :
  le manque de donnée abaisse tous les scores, inégalement selon le critère. Choix de barème, sans
  défaut de code (A seul ; vérifié). (Corrigé par la prod : sur 340028 scores, 314720 (92,6 %) à 0
  au retard de dépôt, dont 299853 (88,2 %) faute de comptes ou d'entreprise ; 187476 (55,1 %) à
  l'âge inconnu ou invalide, noté 0 sur 30 ; 97987 (28,8 %) à l'ancienneté inconnue, notée 5 sur
  15 ; M21a, `$T` l. 39.) Rattachement : nouveau (à trancher).
- (10) **Données d'entrée** : date de création au 1900-01-01 notée 15 sur 15 en ancienneté (R18 ;
  dev : 555 scores de la population non patrimoniale, 644 de la population entière ; prod : 763 de
  la population entière, M11a, `$Q` l. 106) ; dirigeant au
  code INPI `40` (liquidateur) dans l'âge (#194, R31 ; `vendeur_potentiels.md`, Q8 (5)) ; secteur et
  ancienneté « inconnus » où le scan a vidé les champs SIRENE (R3, supposé). Rattachement : R18,
  #194, R31, R3.

## Q9 — Conséquences

- Liste et carte du module Vendeur, carte d'accueil, recherche : vendeur sans score (« — »), rangé
  en fin de tri par score, jusqu'au dimanche (dev : 4000) ; en prod, 1500 dans la table figée depuis
  le 2026-09-03, et 1680 vendeurs de la population sans score après la passe du 2026-10-23 (M11b)
  (Q8 (1)).
- Admin : « Scores vendeur calculés » et « Très probables (cession) » comptent les scores hors
  population : dev, 1228 très probables contre 622 au tableau de bord du module ; prod, 3210
  contre 2640 (M11a) (Q8 (2)).
- Fiche vendeur ouverte par un lien direct, annonces et plans de cession : score périmé, sous
  d'anciennes règles, d'un SIREN sorti de la population (dev : 3 des 436 SIREN d'annonces actives,
  relevé A, 14:52) (Corrigé par la prod : 3 SIREN hors population ont une annonce active et 6 un
  plan de cession ; M16, `$T` l. 2) ; bouton « Recalculer » qui donne un autre score que la nuit, ou une erreur (Q8
  (2), (7)).
- Probabilité de cession en retard d'une semaine au plus (Q8 (4)), abaissée par les critères sans
  donnée (Q8 (9)), faussée pour les vendeurs touchés par R3, R11, R18 et #196 (Q8 (6), (10)).
- Prod : la fiche lit le score de la dernière passe, la liste celui du 2026-09-03 ; la carte montre
  deux scores pour un même SIREN selon la couche (Vendeurs : copie ; Annonces : direct)
  (`vendeur_potentiels.md`, Q9) ; score différent pour 31006 vendeurs de la liste, niveau différent
  pour 6754 (M11a).

## Mesures de production du 2026-10-24

`database/audit/complement-scores-fusion.sql` (M7 à M15), lancée en prod en lecture seule, avec
l'accord de l'utilisateur, le 2026-10-24 (samedi) de 16:38:31 à 16:42:45 UTC (18:38 à 18:42 Paris) ;
sortie `$Q` = `database/audit/complement-scores-fusion-prod.txt` (187 lignes, numéros cités).
Lancée hors du créneau de son en-tête (un jour de semaine, 09:00 à 10:45 Paris) :
`enrich:annuaire` (12:00 Paris, verrou de 960 min, écrit les effectifs de `companies`) et
`bodacc:reenrich-cession-naf` (16:00 Paris, environ 3 h 45, réécrit NAF, forme juridique, nom et
date de création des SIREN à cession dans `bodacc_scan`) pouvaient tourner pendant la mesure
(supposé, non vérifié). M11 et M12 ne lisent aucune de ces colonnes (la population ne dépend que
du type, de l'année, de la date et du SIREN des annonces) : sans effet. Les écrivains de la table
(00:30 Paris, 08:00 Paris, dimanche 22:00 Paris) n'ont pas tourné pendant la mesure. Mesures de
cette table : M7, M11a, M11b, M12a, M12b, M12c.

- **M7, schéma.** Index (unique `siren`) et empreinte des colonnes identiques à la dev
  (`opportunity_scores.md`, dernière section, pour la comparaison des six tables) ; table créée en
  prod le 2026-05-26 à 13:33:11, sous MySQL 8.0, par sa migration : la contre-épreuve de l'`ON
  UPDATE` vaut aussi en prod ; compteur 339029, plus grand id 339028, 339028 lignes : aucune ligne
  supprimée ni insertion en échec. Ferme la question M7 de Q7.
  `sed -n '34,37p;48p;56p' $Q`
  ```
  M7a vendeur_scores PRIMARY 1 id | vendeur_scores_level_index 0 level | vendeur_scores_score_index 0 score | vendeur_scores_siren_unique 1 siren
  M7c	vendeur_scores	10	993894452
  M7d	vendeur_scores	339029	2026-05-26 13:33:11	339028
  ```
- **M11a, population.** 300645 SIREN dans la population ; 1680 sans score ; 40063 scores hors
  population, calculés du 2026-05-26 au 2026-09-27 21:56:11 ; 3210 « très probables » dans la
  table (le compte de l'Admin), dont 628 hors population, et 2640 au tableau de bord du module
  (jointure à la liste non patrimoniale) ; score de la liste différent de celui de la fiche pour
  31006 vendeurs, niveau pour 6754 ; 0 « types de signaux inconnus » et 763 anciennetés de 120 ans
  et plus dans la population. Lecture vérifiée contre la requête : `population_sans_score` compte
  les SIREN de la population sans ligne `vendeur_scores`, `scores_hors_population` les lignes
  `vendeur_scores` hors de la population, `tres_probables_du_module` les « très probables » joints
  à une ligne non patrimoniale de la liste. Tranche Q5 et Q8 (2), (5) et (10) en prod ; ferme la
  question M11a de Q7.
  `sed -n '105,106p' $Q`
  ```
  mesure population population_absente_de_la_liste liste_hors_population population_sans_score scores_hors_population tres_probables_de_la_table tres_probables_hors_population tres_probables_du_module hors_population_calcul_min hors_population_calcul_max score_liste_different_fiche niveau_liste_different_fiche population_types_de_signaux_inconnus population_anciennete_120_ans_et_plus
  M11a	300645	71839	7952	1680	40063	3210	628	2640	2026-05-26 13:35:49	2026-09-27 21:56:11	31006	6754	0	763
  ```
- **M11b, saut d'un lot sur deux.** Passe du soir lue : celle commencée le 2026-10-23 à 22:30:41 ;
  2000 SIREN notés, tous dans les pages impaires 1, 3, 5 et 7 ; 1680 sans score, tous dans les pages
  paires 2, 4, 6 et 8 (500 + 500 + 500 + 180). Prouve le saut en prod (supposé jusqu'ici, Q5, Q8
  (1)) ; ferme la question M11b de Q7.
  `sed -n '107,109p' $Q`
  ```
  mesure	debut_de_la_passe	etat	sirens	pages	dans_une_page_impaire	premiere_page	derniere_page
  M11b	2026-10-23 22:30:41	notes_par_la_passe	2000	4	2000	1	7
  M11b	2026-10-23 22:30:41	sans_score	1680	4	0	2	8
  ```
- **M12a et M12c, passe du dimanche.** Le 2026-10-18, première ligne à 20:00:44, dernière à
  01:37:47, de 48500 à 56000 lignes par heure, 291158 en tout ; fin inscrite dans `cron_runs` à
  01:37:47 ; la passe de 22:30 a tourné en même temps (fin à 22:31:15). Fins des passes des
  dimanches précédents : 21:44:16, 21:59:43, 22:07:55 et 21:56:20 ; départs lus à 20:00:26 les
  2026-09-20 et 09-27. Les heures à plus de 1000 lignes des passes d'août et de septembre sont les
  scores des SIREN sortis de la population juste après (Q5). Prouve la durée de Q5 et Q8 (3) ; ferme
  la question M12 de Q7.
  `sed -n '117,126p;139p;147p;155p;163p;171,172p' $Q`
  ```
  M12a	2026-09-20 20	1958	2026-09-20 20:00:26	2026-09-20 20:59:59
  M12a	2026-09-20 21	1582	2026-09-20 21:00:00	2026-09-20 21:43:55
  M12a	2026-09-27 20	1880	2026-09-27 20:00:26	2026-09-27 20:59:59
  M12a	2026-09-27 21	2560	2026-09-27 21:00:13	2026-09-27 21:56:11
  M12a	2026-10-18 20	51500	2026-10-18 20:00:44	2026-10-18 20:59:40
  M12a	2026-10-18 21	56000	2026-10-18 21:00:08	2026-10-18 21:59:36
  M12a	2026-10-18 22	52500	2026-10-18 22:00:09	2026-10-18 22:59:29
  M12a	2026-10-18 23	48500	2026-10-18 23:00:04	2026-10-18 23:59:34
  M12a	2026-10-19 00	51500	2026-10-19 00:00:10	2026-10-19 00:59:56
  M12a	2026-10-19 01	31158	2026-10-19 01:00:32	2026-10-19 01:37:47
  M12c	vendeur:calculate-scores	success	2026-09-20 21:44:16
  M12c	vendeur:calculate-scores	success	2026-09-27 21:59:43
  M12c	vendeur:calculate-scores	success	2026-10-04 22:07:55
  M12c	vendeur:calculate-scores	success	2026-10-11 21:56:20
  M12c	vendeur:calculate-scores	success	2026-10-18 22:31:15
  M12c	vendeur:calculate-scores	success	2026-10-19 01:37:47
  ```
- **M12b, passages.** `vendeur:calculate-scores` : 40 succès en 35 jours (35 passes de 00:30 et 5
  du dimanche), aucun échec inscrit ; `listings:resolve-sirens` : 35 succès. Ferme la question M12
  de Q7 pour les échecs.
  `sed -n '132p;135p' $Q`
  ```
  M12b	listings:resolve-sirens	success	35	2026-09-20 06:26:08	2026-10-24 06:03:01
  M12b	vendeur:calculate-scores	success	40	2026-09-19 22:31:08	2026-10-23 22:33:23
  ```
- Précisé dans le corps : Q1 (schéma, création et compteur de prod), Q5 (saut prouvé, durée de la
  passe du dimanche, scores hors population), Q7 (liste des mesures), Q8 (1), (2), (3), (5) et (10),
  Q9.


## Q10 — Purge des scores hors population (chantier B1)

- Touche : 40063 lignes sur 339028 (M11a), puis chaque semaine les scores des SIREN sortis de la
  fenêtre.
- Casse (inventaire : `git grep -n -e 'vendeur_scores' -- app routes bootstrap config database resources/js ':!database/audit'`, 38 lignes, toutes rangées ici) :
  - **Tableau de bord, Analyse et carte du module** : ils joignent `vendeur_potentiels` non
    patrimoniale (`VendeurRepository.php:48-58`, `:926-946`, `:1496-1510`). Tant que la table est
    figée (#296), elle garde 7952 SIREN sortis de la population (M11a) : la purge retirerait leurs
    scores du compte « scores » et des « très probables » du tableau de bord (2640 aujourd'hui), de
    la distribution de l'Analyse et des points de la carte du module. Sans effet après #296, la
    table reconstruite ne contenant que la population. Ampleur en prod : M16. (Corrigé par la prod :
    7952 des 40063 scores hors population sont de SIREN de la table figée, dont 6070 non
    patrimoniaux, ceux que joignent ces écrans : la purge retirerait 6070 scores du tableau de bord
    et de l'Analyse, 127 des 2640 « très probables » et jusqu'à 46 points de la carte du module ;
    M16, `$T` l. 2.)
  - Admin : « Scores vendeur calculés » et « Très probables (cession) »
    (`AdminStatusService.php:162-164, 206-207`) baissent ; les couvertures du module Vendeur
    (`:239-249`) changent de dénominateur ; cache de 600 s.
  - Fiche vendeur (`VendeurRepository.php:385-445`, `:525-560`) : plus de score ; le bouton
    « Recalculer » répond alors « Aucune donnée trouvée pour ce SIREN. » (404), sa sélection
    appliquant la population (`VendeurEnrichmentController.php:156-195`).
  - Annonces « plan de cession » (`VendeurRepository.php:1668-1700`, cache de 1800 s), listings
    actifs du module et tableau des annonces de la carte d'accueil (`:1730-1776`, sans cache ;
    `CarteController.php:987-999`) : colonne et tri par score vendeur vides pour ces SIREN (dev :
    3 SIREN à annonce active, 5 à plan de cession, M16 sur dev). (Corrigé par la prod : 3 et 6 ;
    M16.)
  - Sans effet : la reconstruction (`RebuildVendeurPotentielsCommand.php:166`, population seule) ;
    la passe de 00:30 Paris (`CalculateVendeurScoresCommand.php:91-94`) renote un SIREN purgé qui
    revient, une page sur deux par nuit (défaut (1)).
  - Écrivains qui recréeraient des scores hors population : `listings:resolve-sirens`
    (`ResolveListingSirensCommand.php:139-187`, sans exclusion des cessions ; prod : aucune ligne
    écrite du 2026-10-19 au matin du 2026-10-24, déduit : chaque total du jour de M4 égale celui des
    heures des passes de nuit de M12a, 82658 le 10-19 et 2365, 1500, 1832, 2000 du 10-20 au 10-23),
    `bodacc:sync-vendeurs` (`SyncVendeursToCompaniesCommand.php:237-283`, à la main). Le bouton
    « Recalculer » ne le fait pas (population appliquée).
  - Tests inchangés (ils vérifient ce que la passe écrit) : `SelectionScoresTest.php:75-96`,
    `AnneesEcritesEnDurTest.php:69-87`, `VendeurScoresHorsScorerTest.php:53, 87` ; une purge dans la
    commande demande son propre test.
  - Requêtes d'audit : M2 à M5, M11, M12a donneraient d'autres comptes si on les relançait (non
    cassées).
  M16 sur dev (19:51:57 → 19:52:01 UTC)
  ```
  M16	40685	32	0	0	0	0	3	5   (hors population, dont sortis par la seule exclusion des cessions, dans la liste, non patrimoniaux, très probables, points de carte, annonce active, plan de cession ; dev)
  ```
- Préalables :
  - #296 d'abord, ou compter l'effet sur la table figée (M16 en prod) (Corrigé par la prod : 6070
    scores, 127 « très probables » et jusqu'à 46 points, ci-dessus) ;
  - R11 de préférence avant : l'exclusion des « déjà cédés » retire des acquéreurs (dev : 7140 des
    7314 SIREN retirés, M23 sur dev), dont la purge supprimerait les scores que R11 ferait revenir
    (dev : 32 des 40685 scores hors population ne sortent que par cette exclusion) (Corrigé par la
    prod : 7861 acquéreurs des 8052 SIREN retirés, M23 ; 33 des 40063 scores hors population, M16) ;
  - sans sauvegarde (#125 abandonnée) : suppression définitive, mais un score se recalcule depuis
    `bodacc_scan` quand son SIREN revient dans la population ;
  - décider du sort des SIREN à annonce active ou à plan de cession hors population ;
  - aligner les comptes de l'Admin (R16).
- Façon de le mener :
  - définir la population exactement comme la passe de nuit (`CalculateVendeurScoresCommand.php:33-91`,
    seuil en date `now()->subMonths(24)->format('Y-m-d')`) : la reconstruction et
    `bodacc:sync-vendeurs` comparent à `DATE_SUB(NOW(), INTERVAL 24 MONTH)` et perdent le jour seuil
    (relecture (6) de `vendeur_potentiels`) ; une autre définition supprimerait des scores que la
    passe recréerait la nuit même ;
  - calculer la liste des SIREN par un `SELECT`, puis supprimer par lots de 1000 SIREN
    (`WHERE siren IN (…)`, index unique `siren`) en transactions courtes ; jamais un seul `DELETE`
    à sous-requête sur `bodacc_scan` : en `REPEATABLE READ` (dev ; prod M22), les lignes lues par
    la sous-requête prennent un verrou partagé et bloqueraient les écrivains de `bodacc_scan`
    (scan de 21:00 Paris, enrichissements SIRENE de 23:30, 02:00 et 03:00 Paris) (Corrigé par la
    prod : `REPEATABLE-READ` aussi en prod ; M22b, `$T` l. 45) ;
  - hors de 00:30 à 00:50 Paris (passe et reconstruction, dont l'`INSERT … SELECT` verrouille les
    lignes lues de la table), de 08:00 à 08:15 Paris, de 21:00 à 21:20 Paris (le scan change la
    population) et du dimanche 22:00 Paris à la fin de la passe complète (03:37 Paris le
    2026-10-18) ;
  - pas de verrou de métadonnées (simples suppressions) ; place libérée dans le fichier de la
    table, environ 67 Mo des 568.89 Mo (supposé proportionnel au nombre de lignes), réutilisée par
    la croissance ; pas d'`OPTIMIZE TABLE`, qui demanderait autant d'espace libre que la table et
    un verrou de métadonnées ;
  - la purge hebdomadaire en tâche distincte, après la passe du dimanche plutôt que dedans, la
    passe durant déjà 5 h 37 ; `monitor:cron-digest` la verra (il lit `$schedule->events()`), la
    liste de l'Admin non (R16).

## Relecture neutre du 2026-10-24

1. **Fausse** — Chantier B1 : « sans effet sur la reconstruction de `vendeur_potentiels`, le tableau
   de bord et l'Analyse du module, qui ne lisent que la population » et « la carte du module (cache
   de 3600 s ; effet non vérifié) ». Tableau de bord, Analyse et carte du module joignent
   `vendeur_potentiels`, qui en prod est figée et garde 7952 SIREN sortis de la population (M11a) :
   la purge retirerait leurs scores de ces trois écrans tant que #296 n'est pas corrigé. L'effet sur
   la carte se lit dans le code (même jointure), il n'est plus « non vérifié ». Correction :
   « … le tableau de bord, l'Analyse et la carte du module, qui joignent `vendeur_potentiels` :
   sans effet une fois la reconstruction rétablie (#296) ; d'ici là, ils perdent les scores des
   7952 SIREN de la table figée sortis de la population (ampleur : M16) ». Q10 ci-dessus. (Corrigé
   par la prod : 6070 non patrimoniaux, 127 « très probables », jusqu'à 46 points ; M16, `$T` l. 2.)
   `sed -n '56,57p;943,944p;1498p;1508,1509p' app/Repository/VendeurRepository.php` ; `sed -n 106p database/audit/complement-scores-fusion-prod.txt | cut -f1-5`
   ```
   FROM vendeur_scores vs   JOIN vendeur_potentiels vp ON vp.siren = vs.siren AND vp.is_patrimonial = 0   (getStats, puis getAnalyseAggregates)
   ->join('vendeur_scores AS vs', 'vs.siren', '=', 'c.siren')   ->join('vendeur_potentiels AS vp', function ($j) { $j->on('vp.siren', '=', 'c.siren')->where('vp.is_patrimonial', 0);
   M11a	300645	71839	7952	1680
   ```
   Corrigée : chantier B1 de la fiche, réécrit d'après Q10 et M16 : tant que #296 n'est pas corrigé,
   la purge retirerait 6070 scores non patrimoniaux, dont 127 « très probables », et jusqu'à 46
   points de la carte du module ; aucun ensuite ; purge placée après #296.
2. **Imprécise** — Fiabilité (1) : « seule la passe du dimanche les rattrape (déduit du code) ». Les
   passes suivantes de 00:30 Paris en notent une partie (une page sur deux de leur propre file) ;
   seule la passe du dimanche est sûre de les noter tous, comme le disent les preuves (Q8 (1)).
   Correction : « les passes suivantes en notent une partie, la passe du dimanche les rattrape
   tous ». `sed -n 91,94p app/Console/Commands/CalculateVendeurScoresCommand.php`
   Corrigée : fiche (1), avec la passe du 2026-10-24, qui a noté 1000 SIREN et en a laissé au moins
   680 (M21a, section du 2026-10-25) ; les preuves Q8 (1) le disaient déjà.
3. **Imprécise** — Fiabilité (7) : « donc un autre score, que la passe suivante contredit ». La passe
   de 00:30 Paris ne refait pas un score existant ; seule la passe du dimanche le remplace.
   Correction : « que la passe complète du dimanche contredit ». Même preuve.
   Corrigée : fiche (7) et preuves Q8 (7).
4. **Imprécise** — Fiabilité (4) : « Dev : 625 vendeurs « en dissolution » ont une annonce postérieure à
   leur score, sans le bonus de 12 points ». La requête compte une annonce insérée ou réécrite
   après le score (`MAX(m.updated_at) > calculated_at`) ; or le scan du soir réécrit chaque nuit les
   annonces du mois courant et du précédent, et 473 des 625 ont été notés avant le correctif de
   casse du bonus (`a733bbf`, 2026-08-18 20:50 UTC), cause plus probable pour eux. Correction :
   « Dev : 625 vendeurs « en dissolution » sans le bonus ont une annonce de dissolution insérée ou
   réécrite après leur score ; 152 seulement ont été notés après le correctif du bonus ».
   Preuves Q5, sortie de la requête du 15:32 UTC : `0 1 152 · 1 0 2959 · 1 1 473`.
   Corrigée : fiche (4) et preuves Q8 (4).
5. **Forme** — Lue par : « annonces et listings du module (cache `vendeur.annonces_base.v2`, 1800 s) »
   et « caches `vendeur.stats.v7` et `vendeur.analyse.v9.*` … vidés par la passe de 00:30 Paris ». Le
   cache ne porte que les annonces « plan de cession » ; les listings sont lus sans cache. La passe
   ne vide que `vendeur.stats.v7` et la vue par défaut de l'Analyse (`vendeurAnalyse('')`), pas les
   vues par famille. `grep -n -E "Cache::remember" app/Repository/VendeurRepository.php | sed -n '/1670/p'` ; `sed -n 1730,1776p app/Repository/VendeurRepository.php | grep -c Cache::` ; `sed -n 174,175p app/Console/Commands/CalculateVendeurScoresCommand.php`
   ```
   1670:        return Cache::remember(CacheKeys::VENDEUR_ANNONCES_BASE, CacheKeys::TTL_SHORT, function () {
   0
   Cache::forget(CacheKeys::VENDEUR_STATS);   Cache::forget(CacheKeys::vendeurAnalyse(''));
   ```
   Corrigée : fiche (Lue par) et preuves Q4 L3, L4 et Q5. Vérifié le 2026-10-25 par
   `sed -n 1670p app/Repository/VendeurRepository.php`, `sed -n 1730,1776p app/Repository/VendeurRepository.php | grep -c 'Cache::'`
   (0) et `sed -n 174,175p app/Console/Commands/CalculateVendeurScoresCommand.php`.
6. **Forme** — « prod non mesuré » ((4), (6) et (9)) : contraire à la décision du 2026-10-22. Mesures
   proposées : M21 pour (9), M23 pour (6) ; (4) demande une requête sur `insertion` et non sur
   `updated_at` (relecture (4)), non proposée faute d'expression fiable du « en dissolution »
   d'aujourd'hui (la table vendeur de prod est figée). Dev, M21 (19:30:45 UTC) :
   `P6	288798	288142	287695	137838	106332` ; M23 (19:43:49 → 19:44:11 UTC) : `R11	261629	7314	7140`. (Corrigé par la prod :
   M21a, 340028, 314720, 299853, 187476 et 97987 ; M23, 308697, 8052 et 7861 ; `$T` l. 39 et 49.)
   Corrigée : (6) et (9) chiffrés en prod par M23 et M21a, dans la fiche et les preuves Q7, Q8 (6)
   et Q8 (9) ; (4) reste non mesuré en prod, avec sa raison écrite dans la fiche : aucune liste « en
   dissolution » à jour, la table vendeur de prod étant figée (#296).

## Mesures de production du 2026-10-25

`database/audit/complement-scores-relecture.sql` (M16 à M23), demandée par la relecture neutre,
lancée en prod en lecture seule, avec l'accord de l'utilisateur, le 2026-10-25 (dimanche) de
03:52:33 à 03:54:50 UTC (04:52 à 04:54 Paris, heure d'hiver) ; sortie `$T` (49 lignes, numéros
cités), sortie de dev `$G` ; le sens de chaque colonne citée est vérifié contre la requête. Lancée
hors du créneau de son en-tête (09:15 à 10:45 Paris). Des tâches qui pouvaient tourner
(`opportunity_scores.md`, même section), seule `enrich:geocode` (04:00 Paris) écrit une colonne lue
ici : les coordonnées de `companies`, que compte `points_de_la_carte_du_module` (M16), pour au
plus 500 entreprises sans coordonnées, effet supposé négligeable. La population (type, année, date
et SIREN des annonces), la table, `vendeur_potentiels`, `listings` et `bodacc_announcements` ne
sont écrits par aucune d'elles. Les écrivains de la table (00:30 Paris, 08:00 Paris, dimanche 22:00
Paris) n'ont pas tourné pendant la mesure : la passe du 2026-10-24 à 22:30 UTC l'a précédée.
Compteurs de M18 sur 196621 s de service (2 j 6 h 37 min depuis le démarrage du serveur, le
2026-10-22 vers 21:16 UTC, déduit). Mesures de cette table : M16, M18, M21a, M22b, M23.

- **Passe du 2026-10-24 à 22:30 UTC (00:30 Paris le 25).** M21a compte 340028 scores, 1000 de plus
  que les 339028 du 2026-10-24 (M2, M7d). Seule cette passe a tourné, parmi les écrivains
  planifiés, entre les deux mesures (supposé : aucun recalcul à la demande par le bouton
  « Recalculer ») : elle a noté 1000 SIREN, multiple de 500, le compte que donne le saut pour une
  file de 1500 à 2000 SIREN (Q3, W1). 1680 attendaient à 16:38 UTC (M11b) : au moins 680 attendent
  encore (déduit). Sert la relecture (2) : une passe de 00:30 Paris en note une partie.
- **M16, ce que la purge retirerait** (Q10 « Purge des scores hors population » ; relecture (1)).
  40063 scores hors population, comme M11a. 33 n'en sortent que par l'exclusion des cessions de
  2024-2025 (leur SIREN a une modification dans la fenêtre), les 40030 autres par la fenêtre de 24
  mois. 7952 sont de SIREN encore dans la table vendeur figée, dont 6070 non patrimoniaux : ceux que
  joignent le tableau de bord, l'Analyse et la carte du module. Parmi ces 6070, 127 « très
  probables », des 2640 du tableau de bord (M11a), et 46 entreprises géocodées, soit au plus 46
  points de la carte du module. 3 SIREN hors population ont une annonce active (`listings`), 6 une
  annonce BODACC qui cite un « plan de cession » (`bodacc_announcements`). Chaque colonne compte
  des scores hors population ; `dans_la_liste_non_patrimoniale` et les deux suivantes ne portent que
  sur les SIREN non patrimoniaux de la table figée ; `avec_plan_de_cession` cherche « plan de
  cession » dans le texte des annonces de l'entreprise. Dev : 40685, 32, 0, 0, 0, 0, 3 et 5, table
  de dev reconstruite la veille. Tranche le préalable « #296 d'abord, ou compter l'effet sur la
  table figée » : tant que #296 n'est pas corrigé, la purge retirerait 6070 scores du tableau de
  bord et de l'Analyse, 127 « très probables » et jusqu'à 46 points de la carte du module ; après
  #296, aucun, la table reconstruite ne portant que la population.
  `sed -n '1,2p' $T`
  ```
  mesure	scores_hors_population	sortis_par_la_seule_exclusion_des_cessions	dans_la_liste	dans_la_liste_non_patrimoniale	tres_probables_du_module	points_de_la_carte_du_module	avec_annonce_active	avec_plan_de_cession
  M16	40063	33	7952	6070	127	46	3	6
  ```
- **M21a, critères sans donnée** (relecture (6) ; défaut (9)). Sur 340028 scores : retard de dépôt
  à 0 sur 15 pour 314720 (92,6 %), dont 299853 (88,2 %) faute de comptes ou d'entreprise ; âge du
  dirigeant inconnu ou invalide, noté 0 sur 30, pour 187476 (55,1 %) ; ancienneté inconnue, notée 5
  sur 15, pour 97987 (28,8 %). `retard_depot_a_0` lit le score du critère, les trois autres colonnes
  ses libellés « sans donnée » (Q2). Dev : 288142, 287695, 137838 et 106332 sur 288798. Le défaut
  (9) est chiffré en prod : le manque de donnée abaisse presque tous les scores.
  `sed -n '38,39p' $T`
  ```
  mesure	scores	retard_depot_a_0	retard_depot_sans_donnee	age_inconnu_ou_invalide	anciennete_inconnue
  M21a	340028	314720	299853	187476	97987
  ```
- **M23, SIREN retirés comme « déjà cédés »** (relecture (6) ; défaut (6), R11). 308697 SIREN à
  modification sur 24 mois ; 8052 (2,6 %) en sont retirés pour une cession de fonds de 2024-2025,
  dont 7861 (97,6 %) parce qu'ils sont l'acquéreur d'au moins une de ces cessions (`siren_acheteur`
  égal au SIREN de l'annonce). 308697 − 8052 = 300645, la population de M11a. `dont_acquereurs`
  vaut 1 si l'une des cessions du SIREN le donne pour acheteur. Dev : 261629, 7314 et 7140.
  `sed -n '48,49p' $T`
  ```
  mesure	sirens_modifies	retires_comme_cedes	dont_acquereurs
  M23	308697	8052	7861
  ```
- **M18, usage des index** (Q10 « Purge », façon de le mener). Lignes lues depuis le démarrage du
  serveur : l'index unique `siren`, par lequel passeraient les lots de la purge, 7091832 ; `score`
  277290320, `level` 34937802, clé primaire 1 ; parcours sans index 3728309 lignes. Aucun index
  n'est sans usage ; la façon de mener ne change pas.
  `sed -n '23,27p' $T`
  ```
  M18	vendeur_scores	NULL	3728309	3728309
  M18	vendeur_scores	PRIMARY	1	1
  M18	vendeur_scores	vendeur_scores_level_index	34937802	34937802
  M18	vendeur_scores	vendeur_scores_score_index	277290320	277290320
  M18	vendeur_scores	vendeur_scores_siren_unique	7091832	7091832
  ```
- **M22b, réglages des verrous** (Q10 « Purge », façon de le mener). `REPEATABLE-READ`, 50 s et
  31536000 s, les valeurs de dev (`$T` l. 45, extrait dans `opportunity_scores.md`, même section) :
  un `DELETE` à sous-requête sur `bodacc_scan` y bloquerait bien ses écrivains ; les lots courts par
  `siren` restent la façon de mener.
- Précisé dans le corps : Q7, Q8 (1), (6) et (9), Q9, Q10, relecture (1) et (6).

## Écarts A/B tranchés par la fusion (2026-10-24)

Liste des écarts entre les relevés indépendants A et B (gardés hors dépôt) qui portent sur cette table : 3 des 34 de la fusion, numérotés comme elle. Chacun a été tranché par une commande, dont la sortie est à la question citée ; seuls certains y portent la mention « Écart A/B tranché ». Ajoutée le 2026-10-25 après la revue. Les mesures de production versées plus haut priment sur ce qu'elles corrigent (« Corrigé par la prod »).

21. vendeur_scores Q5 — 3584 vendeurs « en dissolution » sans bonus, signe du score figé jusqu'au dimanche (B) : 3432 notés avant le correctif de casse `a733bbf` et jamais refaits en dev ; 625 seulement ont une annonce postérieure à leur score ; effet surtout de la dev.
22. vendeur_scores Q3 — bouton « Recalculer » en échec sur un motif coupé (B seul) : `json_encode` rend `false` (vérifié en PHP) ; écriture et réponse 500 non rejouées (supposé) ; 41 SIREN de dev (supposé).
23. vendeur_scores Q8 (9) — critères sans donnée notés 0 (A seul) : vérifié (288142 retards à 0 dont 287695 sans donnée, 137838 âges à 0) ; ancienneté inconnue notée 5 sur 15 (106332) : barème incohérent, à trancher.
