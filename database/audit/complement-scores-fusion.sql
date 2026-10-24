-- Complément de l'audit des tables des scores et des données des utilisateurs (#290), demandé par
-- la fusion des deux relevés : opportunity_scores, company_valuations, vendeur_scores,
-- vendeur_potentiels, favorites, saved_searches ; en lecture seule.
--
-- Neuf mesures, numérotées M7 à M15 à la suite de M1 à M6 de `complement-scores.sql`. Chacune est
-- nommée, avec la question qu'elle tranche, à la fin de Q7 du fichier de preuves de sa table
-- (`database/audit/preuves/<table>.md`, liste « Mesures de production qui manquent »). Aucune
-- valeur de texte des données ne sort : comptes, identifiants, dates et durées. Les noms de
-- tables, de colonnes et d'index qui sortent sont ceux du schéma ; `health_status`, `level` et
-- `command` sont des codes fixés par l'application. Toutes les dates sont en UTC (`time_zone` posé
-- plus bas). Ni le relevé du 2026-10-20 (`mesures-prod-2026-10-20.txt`), ni `complement-scores.sql`,
-- ni VA1 (`complement-entreprises-relecture-prod.txt` : 4465 valorisations de non-cibles) ne sont
-- remesurés ici.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-scores-fusion.sql > database/audit/complement-scores-fusion-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-scores-fusion.sql
--
-- Sans `-t` : colonnes séparées par des tabulations ; mysql met une ligne d'en-tête avant chaque
-- résultat.
--
-- Coût : M11, M13 et M14 agrègent les modifications de 24 mois de bodacc_scan (326793 lignes en
-- prod, mesure P4c de `complement-bodacc-scan-prod.txt`), par l'index (scan_year, type_annonce),
-- M11 deux fois ; M12a lit toute vendeur_scores (339028 lignes, 569 Mo en prod, comme M2 et M3) ;
-- M9 lit les scores avec leurs entreprises, procedure_timeline et difficulty_reasons ; M10d lit
-- les annonces de cession des cibles valorisées par l'index siren de bodacc_scan ; le reste lit
-- les six tables, companies par sa clé primaire ou son siren, cron_runs par ses index,
-- information_schema. Sur dev le 2026-10-24 (44622 scores, 288798 scores vendeur, 252084
-- vendeurs) : M11 9 à 10 s, M14 4,5 s, M13 3 à 8 s, M9 et M10 1 s, chacune des autres moins
-- d'une seconde ; 24,8 s en tout, de 15:49:19 à 15:49:44 UTC (`complement-scores-fusion-dev.txt`,
-- gardée hors dépôt). Durée attendue en prod : quelques minutes au plus (supposé : volumes de même
-- ordre, P4c).
-- La lancer un jour de semaine autre que le lundi, entre 09:00 et 10:45 Paris (`bootstrap/app.php`) :
-- après scoring:calculate (00:00), vendeur:calculate-scores (00:30), vendeur:rebuild-potentiels
-- (00:45), valuation:calculate (01:00), les enrichissements SIRENE de bodacc_scan (23:30, 02:00,
-- 03:00, jusqu'à environ 6 h chacun), bodacc:fix-naf (06:00) et listings:resolve-sirens (08:00,
-- écrit vendeur_scores) ; avant bodacc:scan (11:00, qualifie les cibles), enrich:annuaire (12:00,
-- écrit les effectifs), enrich:boamp (13:00) et enrich:legifrance (14:00, écrit les raisons de
-- difficulté), et hors de la passe vendeur:calculate-scores --force du dimanche (22:00, plus de
-- 5 h 37 le 2026-10-18) et de decp:import (lundi 07:30). bodacc:enrich-inpi (05:00, verrou de
-- 6 h) peut encore écrire le dirigeant de quelques lignes de bodacc_scan pendant la mesure (une
-- centaine par jour en prod d'après P5a de `complement-bodacc-scan-prod.txt`) : effet négligeable
-- sur M13. M11b lit la dernière passe du soir : un lundi, elle lirait la passe complète du
-- dimanche, sans saut à montrer.

SET SESSION TRANSACTION READ ONLY;
SET SESSION information_schema_stats_expiry = 0;
SET SESSION group_concat_max_len = 65536;
SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- M7. Schéma de prod des six tables (Q1) : index, clés étrangères, colonnes, compteurs
-- AUTO_INCREMENT et date de création. Dev le 2026-10-24 : 36 index ; clés étrangères CASCADE sur
-- company_valuations, favorites et opportunity_scores ; empreintes des colonnes dans la sortie de
-- dev. Un compteur au-dessus du plus grand id dit qu'une ligne a été supprimée (favori retiré,
-- recherche supprimée, cascade) ou qu'une insertion a échoué.
SELECT 'M7a' AS mesure, table_name, index_name, (non_unique = 0) AS est_unique,
       GROUP_CONCAT(column_name ORDER BY seq_in_index) AS colonnes
FROM information_schema.statistics
WHERE table_schema = DATABASE()
  AND table_name IN ('opportunity_scores', 'company_valuations', 'vendeur_scores',
                     'vendeur_potentiels', 'favorites', 'saved_searches')
GROUP BY table_name, index_name, non_unique
ORDER BY table_name, index_name;

SELECT 'M7b' AS mesure, table_name, constraint_name, referenced_table_name, delete_rule
FROM information_schema.referential_constraints
WHERE constraint_schema = DATABASE()
  AND table_name IN ('opportunity_scores', 'company_valuations', 'vendeur_scores',
                     'vendeur_potentiels', 'favorites', 'saved_searches')
ORDER BY table_name;

SELECT 'M7c' AS mesure, table_name, COUNT(*) AS colonnes,
       CRC32(GROUP_CONCAT(CONCAT_WS(':', column_name, column_type, is_nullable,
                                    IFNULL(column_default, 'NULL'), extra)
                          ORDER BY ordinal_position SEPARATOR ',')) AS empreinte_colonnes
FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND table_name IN ('opportunity_scores', 'company_valuations', 'vendeur_scores',
                     'vendeur_potentiels', 'favorites', 'saved_searches')
GROUP BY table_name
ORDER BY table_name;

SELECT 'M7d' AS mesure, t.table_name, t.auto_increment, t.create_time,
       CASE t.table_name
         WHEN 'opportunity_scores' THEN (SELECT MAX(id) FROM opportunity_scores)
         WHEN 'company_valuations' THEN (SELECT MAX(id) FROM company_valuations)
         WHEN 'vendeur_scores' THEN (SELECT MAX(id) FROM vendeur_scores)
         WHEN 'vendeur_potentiels' THEN (SELECT MAX(id) FROM vendeur_potentiels)
         WHEN 'favorites' THEN (SELECT MAX(id) FROM favorites)
         WHEN 'saved_searches' THEN (SELECT MAX(id) FROM saved_searches)
       END AS plus_grand_id
FROM information_schema.tables t
WHERE t.table_schema = DATABASE()
  AND t.table_name IN ('opportunity_scores', 'company_valuations', 'vendeur_scores',
                       'vendeur_potentiels', 'vendeur_potentiels_new', 'favorites', 'saved_searches')
ORDER BY t.table_name;

-- M8. Cibles sans score reprise (opportunity_scores Q5, Q8 (1)) : la passe de 00:00 Paris saute un
-- lot de 200 sur deux (chunk() par OFFSET sur une sélection doesntHave). M8a range les cibles sans
-- score par jour de création, de dernière synchronisation et état : créées après la dernière passe,
-- sautées, ou en erreur chaque nuit (exception attrapée, non journalisée). M8b range en blocs d'id
-- consécutifs les cibles créées depuis le 2026-10-01 : un bloc de 200 cibles notées une nuit, suivi
-- d'un bloc noté une nuit plus tard, est la trace du saut.
SELECT 'M8a' AS mesure, DATE(c.created_at) AS creee, DATE(c.last_synced_at) AS synchronisee,
       c.health_status, COUNT(*) AS cibles_sans_score, MIN(c.id) AS id_min, MAX(c.id) AS id_max,
       SUM(c.created_at > (SELECT MAX(calculated_at) FROM opportunity_scores)) AS creees_apres_la_derniere_passe
FROM companies c
WHERE c.is_target = 1 AND c.deleted_at IS NULL
  AND NOT EXISTS (SELECT 1 FROM opportunity_scores o WHERE o.company_id = c.id)
GROUP BY creee, synchronisee, c.health_status
ORDER BY creee, synchronisee, c.health_status;

SELECT 'M8b' AS mesure, t.jour, COUNT(*) AS cibles, MIN(t.id) AS id_min, MAX(t.id) AS id_max
FROM (
    SELECT c.id, COALESCE(DATE_FORMAT(o.calculated_at, '%Y-%m-%d'), 'sans score') AS jour,
           ROW_NUMBER() OVER (ORDER BY c.id)
         - ROW_NUMBER() OVER (PARTITION BY COALESCE(DATE_FORMAT(o.calculated_at, '%Y-%m-%d'), 'sans score')
                              ORDER BY c.id) AS bloc
    FROM companies c
    LEFT JOIN opportunity_scores o ON o.company_id = c.id
    WHERE c.is_target = 1 AND c.deleted_at IS NULL AND c.created_at >= '2026-10-01'
) t
GROUP BY t.jour, t.bloc
ORDER BY id_min;

-- M9. Score reprise figé (opportunity_scores Q8 (2)) : barèmes des critères rejoués en SQL sur la
-- donnée d'aujourd'hui et comparés aux points stockés. Date du vrai calcul : LEAST(calculated_at,
-- updated_at), l'ON UPDATE pouvant avoir avancé calculated_at. Fraîcheur : date que lit
-- TimelineCriterion (dernier événement de procedure_timeline, sinon procedure_date), mois par
-- TIMESTAMPDIFF (mêmes paliers entiers que Carbon) ; methode_reproduit_au_calcul compte les scores
-- dont le barème rejoué à la date du calcul redonne les points stockés (dev : 43277 sur 44622).
-- Santé, taille et gravité : barèmes de HealthCriterion, SizeCriterion et DifficultyCriterion.
WITH ev AS (
    SELECT company_id, MAX(event_date) AS d FROM procedure_timeline WHERE deleted_at IS NULL GROUP BY company_id
), dr AS (
    SELECT company_id, COUNT(*) AS n, SUM(reason = 'insolvency') AS insolv, MIN(created_at) AS premiere
    FROM difficulty_reasons WHERE deleted_at IS NULL GROUP BY company_id
), s AS (
    SELECT o.score, o.level, LEAST(o.calculated_at, o.updated_at) AS calc,
           CAST(JSON_EXTRACT(o.criteria_details, '$."Fraîcheur de la procédure".score') AS SIGNED) AS f_pts,
           CAST(JSON_EXTRACT(o.criteria_details, '$."Statut de santé".score') AS SIGNED) AS h_pts,
           CAST(JSON_EXTRACT(o.criteria_details, '$."Taille de l''entreprise".score') AS SIGNED) AS t_pts,
           CAST(JSON_EXTRACT(o.criteria_details, '$."Gravité des difficultés".score') AS SIGNED) AS g_pts,
           IF(ev.company_id IS NULL, c.procedure_date, ev.d) AS d,
           c.health_status, c.effectifs, COALESCE(dr.n, 0) AS n, COALESCE(dr.insolv, 0) AS insolv, dr.premiere
    FROM opportunity_scores o
    JOIN companies c ON c.id = o.company_id AND c.deleted_at IS NULL
    LEFT JOIN ev ON ev.company_id = o.company_id
    LEFT JOIN dr ON dr.company_id = o.company_id
), m AS (
    SELECT s.*, TIMESTAMPDIFF(MONTH, d, calc) AS mc, TIMESTAMPDIFF(MONTH, d, NOW()) AS mn,
           CASE WHEN n = 0 THEN 10 WHEN n = 1 THEN 9 WHEN n = 2 THEN 7 WHEN n = 3 THEN 5
                WHEN n BETWEEN 4 AND 5 THEN 3 ELSE 2 END AS g_base
    FROM s
), p AS (
    SELECT m.*,
        CASE WHEN d IS NULL THEN 5 WHEN mc < 3 THEN 15 WHEN mc < 6 THEN 14 WHEN mc < 12 THEN 12 WHEN mc < 18 THEN 10
             WHEN mc < 24 THEN 8 WHEN mc < 36 THEN 6 ELSE 4 END AS f_calc,
        CASE WHEN d IS NULL THEN 5 WHEN mn < 3 THEN 15 WHEN mn < 6 THEN 14 WHEN mn < 12 THEN 12 WHEN mn < 18 THEN 10
             WHEN mn < 24 THEN 8 WHEN mn < 36 THEN 6 ELSE 4 END AS f_now,
        CASE health_status WHEN 'judicial_recovery' THEN 25 WHEN 'collective_procedure' THEN 20
             WHEN 'in_difficulty' THEN 18 WHEN 'liquidation' THEN 12 WHEN 'healthy' THEN 25 ELSE 10 END AS h_now,
        CASE WHEN effectifs = 0 THEN 5 WHEN effectifs BETWEEN 1 AND 5 THEN 12 WHEN effectifs BETWEEN 6 AND 9 THEN 16
             WHEN effectifs BETWEEN 10 AND 20 THEN 20 WHEN effectifs BETWEEN 21 AND 50 THEN 19
             WHEN effectifs BETWEEN 51 AND 100 THEN 15 WHEN effectifs BETWEEN 101 AND 250 THEN 12
             WHEN effectifs > 250 THEN 8 ELSE 10 END AS t_now,
        IF(insolv > 0, GREATEST(2, g_base - 2 * insolv), g_base) AS g_now
    FROM m
), q AS (
    SELECT p.*,
        score - f_pts + f_now AS score_f,
        score + (h_now - h_pts) + (t_now - t_pts) + (g_now - g_pts) AS score_htg,
        score - f_pts + f_now + (h_now - h_pts) + (t_now - t_pts) + (g_now - g_pts) AS score_tout
    FROM p
)
SELECT 'M9' AS mesure, COUNT(*) AS scores,
       SUM(f_calc = f_pts) AS methode_reproduit_au_calcul,
       SUM(f_now < f_pts) AS fraicheur_baisse, SUM(f_now > f_pts) AS fraicheur_hausse,
       SUM(GREATEST(f_pts - f_now, 0)) AS points_de_fraicheur_perdus, MAX(f_pts - f_now) AS perte_max,
       SUM(f_pts = 15 AND f_now < 15) AS tres_recente_a_tort,
       SUM(h_now <> h_pts) AS sante_perimee, SUM(t_now <> t_pts) AS taille_perimee, SUM(g_now <> g_pts) AS gravite_perimee,
       SUM(g_now <> g_pts AND premiere > calc) AS raisons_arrivees_apres_le_calcul,
       SUM(CASE WHEN score_f >= 75 THEN 'excellent' WHEN score_f >= 65 THEN 'good' WHEN score_f >= 55 THEN 'medium' ELSE 'low' END <> level) AS niveau_change_par_la_fraicheur,
       SUM(CASE WHEN score_htg >= 75 THEN 'excellent' WHEN score_htg >= 65 THEN 'good' WHEN score_htg >= 55 THEN 'medium' ELSE 'low' END <> level) AS niveau_change_par_sante_taille_gravite,
       SUM(CASE WHEN score_tout >= 75 THEN 'excellent' WHEN score_tout >= 65 THEN 'good' WHEN score_tout >= 55 THEN 'medium' ELSE 'low' END <> level) AS niveau_change_par_les_quatre,
       SUM(level IN ('good', 'excellent') AND score_tout < 65) AS sortiraient_de_good_ou_excellent,
       ROUND(AVG(TIMESTAMPDIFF(DAY, calc, NOW())), 1) AS age_moyen_du_calcul_j
FROM q;

-- M10. Cohérence des scores et des valorisations (opportunity_scores Q2, Q8 ; company_valuations
-- Q5, Q8, Q9 ; vendeur_potentiels Q8). M10a : scores de non-cibles, niveau hors palier (75/65/55),
-- score différent de la somme de ses critères, ex aequo en tête (top 10 du tableau de bord trié
-- sans départage), scores de 60 à 64 (niveau medium) comptés « score 60+ » par Analytics.
SELECT 'M10a' AS mesure, COUNT(*) AS scores,
       SUM(c.is_target = 0) AS scores_de_non_cibles,
       SUM(NOT (o.level <=> CASE WHEN o.score >= 75 THEN 'excellent' WHEN o.score >= 65 THEN 'good'
                                 WHEN o.score >= 55 THEN 'medium' ELSE 'low' END)) AS niveau_hors_palier,
       SUM(o.score <> JSON_EXTRACT(o.criteria_details, '$."Attractivité du secteur".score')
                    + JSON_EXTRACT(o.criteria_details, '$."Taille de l''entreprise".score')
                    + JSON_EXTRACT(o.criteria_details, '$."Statut de santé".score')
                    + JSON_EXTRACT(o.criteria_details, '$."Fraîcheur de la procédure".score')
                    + JSON_EXTRACT(o.criteria_details, '$."Gravité des difficultés".score')) AS score_hors_somme_des_criteres,
       MAX(o.score) AS score_max,
       SUM(o.score = (SELECT MAX(score) FROM opportunity_scores)) AS ex_aequo_au_score_max,
       SUM(c.deleted_at IS NULL AND o.score >= 60) AS score_60_et_plus,
       SUM(c.deleted_at IS NULL AND o.score >= 60 AND o.score < 65) AS dont_niveau_medium
FROM opportunity_scores o
JOIN companies c ON c.id = o.company_id;

-- M10b : valorisations de cibles non refaites par la dernière passe de valuation:calculate (01:00
-- Paris), rangées par ce qui rend canCalculate() vrai : effectif connu, comptes présents.
SELECT 'M10b' AS mesure,
       (cv.calculated_at >= (SELECT MAX(calculated_at) FROM company_valuations) - INTERVAL 2 HOUR) AS refaite_derniere_passe,
       (COALESCE(c.effectifs, 0) > 0) AS effectif_connu,
       EXISTS (SELECT 1 FROM financial_data f WHERE f.company_id = c.id) AS avec_comptes,
       COUNT(*) AS valorisations_de_cibles, MIN(cv.calculated_at) AS calcul_min, MAX(cv.calculated_at) AS calcul_max
FROM company_valuations cv
JOIN companies c ON c.id = cv.company_id AND c.is_target = 1 AND c.deleted_at IS NULL
GROUP BY refaite_derniere_passe, effectif_connu, avec_comptes
ORDER BY refaite_derniere_passe, effectif_connu, avec_comptes;

-- M10c : valeurs copiées dans vendeur_potentiels face aux tables d'aujourd'hui : valorisation
-- d'une non-cible, valorisation et score reprise différents de ceux du jour.
SELECT 'M10c' AS mesure, c.is_target,
       COUNT(*) AS vendeurs_avec_entreprise,
       SUM(vp.valuation_median IS NOT NULL) AS valorises_dans_la_liste,
       SUM(vp.valuation_median IS NOT NULL AND cv.company_id IS NOT NULL
           AND vp.valuation_median <> cv.valuation_median) AS valorisation_differente,
       MIN(IF(vp.valuation_median IS NOT NULL, cv.calculated_at, NULL)) AS calcul_min,
       MAX(IF(vp.valuation_median IS NOT NULL, cv.calculated_at, NULL)) AS calcul_max,
       SUM(vp.opportunity_score IS NOT NULL) AS score_reprise_dans_la_liste,
       SUM(vp.opportunity_score IS NOT NULL AND NOT (vp.opportunity_score <=> o.score)) AS score_reprise_different
FROM vendeur_potentiels vp
JOIN companies c ON c.id = vp.company_id
LEFT JOIN company_valuations cv ON cv.company_id = vp.company_id
LEFT JOIN opportunity_scores o ON o.company_id = vp.company_id
GROUP BY c.is_target
ORDER BY c.is_target;

-- M10d : top 5 des secteurs par valeur de la Synthèse Cessions (CessionsRepository, « 4b ») : une
-- ligne par annonce de cession, si bien qu'une cible à plusieurs annonces compte sa valorisation
-- plusieurs fois ; companies.deleted_at n'y est pas filtré (R30). Toutes années.
WITH v AS (
    SELECT c.id, c.siren, c.deleted_at, cv.valuation_median
    FROM companies c JOIN company_valuations cv ON cv.company_id = c.id
    WHERE c.is_target = 1
), r AS (
    SELECT v.id, v.deleted_at, v.valuation_median, COUNT(*) AS annonces
    FROM v JOIN bodacc_scan b ON b.siren = v.siren AND b.type_annonce = 'cession_fonds'
     AND b.sous_type NOT IN ('rectificatif', 'annulation')
    GROUP BY v.id, v.deleted_at, v.valuation_median
)
SELECT 'M10d' AS mesure, SUM(annonces) AS lignes_sommees, COUNT(*) AS entreprises,
       SUM(IF(deleted_at IS NOT NULL, annonces, 0)) AS lignes_entreprise_retiree,
       SUM(annonces > 1) AS entreprises_a_plusieurs_annonces,
       ROUND(SUM(annonces * valuation_median) / NULLIF(SUM(valuation_median), 0), 2) AS facteur_de_gonflement
FROM r;

-- M11. Population vendeur d'aujourd'hui (vendeur_scores Q5, Q8 ; vendeur_potentiels Q7, Q8) : même
-- agrégation que vendeur:calculate-scores et vendeur:rebuild-potentiels (modifications de 24 mois
-- des années de la fenêtre, hors SIREN à cession 2024-2025 écrits en dur). M11a : vendeurs absents
-- de la liste figée, lignes de la liste sorties de la population, population sans score, scores
-- hors population, très probables (Admin : toute la table ; module : liste non patrimoniale),
-- score de la liste différent de celui de la fiche, critères inconnus dans la population.
WITH pop AS (
    SELECT DISTINCT m.siren
    FROM bodacc_scan m
    LEFT JOIN (SELECT DISTINCT siren AS cs FROM bodacc_scan
               WHERE type_annonce = 'cession_fonds' AND scan_year IN (2024, 2025)
                 AND siren IS NOT NULL AND siren != '') cessed ON cessed.cs = m.siren
    WHERE m.type_annonce = 'modification'
      AND m.scan_year BETWEEN YEAR(CURDATE() - INTERVAL 24 MONTH) AND YEAR(CURDATE())
      AND m.date_publication >= CURDATE() - INTERVAL 24 MONTH
      AND m.siren IS NOT NULL AND m.siren != '' AND cessed.cs IS NULL
), u AS (
    SELECT siren, 1 AS p, 0 AS v, 0 AS s FROM pop
    UNION ALL SELECT siren, 0, 1, 0 FROM vendeur_potentiels
    UNION ALL SELECT siren, 0, 0, 1 FROM vendeur_scores
), g AS (
    SELECT siren, MAX(p) AS p, MAX(v) AS v, MAX(s) AS s FROM u GROUP BY siren
)
SELECT 'M11a' AS mesure,
       SUM(g.p) AS population,
       SUM(g.p AND NOT g.v) AS population_absente_de_la_liste,
       SUM(g.v AND NOT g.p) AS liste_hors_population,
       SUM(g.p AND NOT g.s) AS population_sans_score,
       SUM(g.s AND NOT g.p) AS scores_hors_population,
       SUM(vs.level = 'tres_probable') AS tres_probables_de_la_table,
       SUM(vs.level = 'tres_probable' AND NOT g.p) AS tres_probables_hors_population,
       SUM(vs.level = 'tres_probable' AND vp.is_patrimonial = 0) AS tres_probables_du_module,
       MIN(IF(g.s AND NOT g.p, vs.calculated_at, NULL)) AS hors_population_calcul_min,
       MAX(IF(g.s AND NOT g.p, vs.calculated_at, NULL)) AS hors_population_calcul_max,
       SUM(g.v AND g.s AND NOT (vp.vendeur_score <=> vs.score)) AS score_liste_different_fiche,
       SUM(g.v AND g.s AND NOT (vp.vendeur_level <=> vs.level)) AS niveau_liste_different_fiche,
       SUM(g.p AND JSON_UNQUOTE(JSON_EXTRACT(vs.details, '$.type_signaux.details')) = 'Types de signaux inconnus') AS population_types_de_signaux_inconnus,
       SUM(g.p AND JSON_UNQUOTE(JSON_EXTRACT(vs.details, '$.anciennete.details')) REGEXP 'depuis 1[2-9][0-9] ans') AS population_anciennete_120_ans_et_plus
FROM g
LEFT JOIN vendeur_scores vs ON vs.siren = g.siren
LEFT JOIN vendeur_potentiels vp ON vp.siren = g.siren;

-- M11b : la passe incrémentale de la nuit (00:30 Paris, 22:30 UTC en été, 23:30 UTC en hiver)
-- saute-t-elle une page de 500 sur deux ? Passe lue : les premières lignes du dernier soir
-- (20:00 à 03:00 UTC) où vendeur_scores a été écrite. SIREN de la population à la fenêtre de cette
-- passe, rangés par siren (ordre de chunk()), sans score ou notés par elle ; pages de 500
-- numérotées depuis 1. Le saut met les SIREN notés dans les pages impaires et les SIREN sans score
-- dans les pages paires.
SET @dernier_soir = (SELECT DATE(MAX(calculated_at - INTERVAL 4 HOUR)) FROM vendeur_scores
                     WHERE TIME(calculated_at) >= '20:00:00' OR TIME(calculated_at) < '03:00:00');
SET @passe_debut = (SELECT MIN(calculated_at) FROM vendeur_scores
                    WHERE calculated_at >= TIMESTAMP(@dernier_soir, '20:00:00')
                      AND calculated_at < TIMESTAMP(@dernier_soir + INTERVAL 1 DAY, '03:00:00'));
WITH pop AS (
    SELECT DISTINCT m.siren
    FROM bodacc_scan m
    LEFT JOIN (SELECT DISTINCT siren AS cs FROM bodacc_scan
               WHERE type_annonce = 'cession_fonds' AND scan_year IN (2024, 2025)
                 AND siren IS NOT NULL AND siren != '') cessed ON cessed.cs = m.siren
    WHERE m.type_annonce = 'modification'
      AND m.scan_year BETWEEN YEAR(DATE(@passe_debut) - INTERVAL 24 MONTH) AND YEAR(DATE(@passe_debut))
      AND m.date_publication >= DATE(@passe_debut) - INTERVAL 24 MONTH
      AND m.siren IS NOT NULL AND m.siren != '' AND cessed.cs IS NULL
), sel AS (
    SELECT pop.siren, IF(vs.siren IS NULL, 'sans_score', 'notes_par_la_passe') AS etat
    FROM pop LEFT JOIN vendeur_scores vs ON vs.siren = pop.siren
    WHERE vs.siren IS NULL OR vs.calculated_at BETWEEN @passe_debut AND @passe_debut + INTERVAL 1 HOUR
), rang AS (
    SELECT etat, FLOOR((ROW_NUMBER() OVER (ORDER BY siren) - 1) / 500) + 1 AS page FROM sel
)
SELECT 'M11b' AS mesure, @passe_debut AS debut_de_la_passe, etat, COUNT(*) AS sirens,
       COUNT(DISTINCT page) AS pages, SUM(MOD(page, 2) = 1) AS dans_une_page_impaire,
       MIN(page) AS premiere_page, MAX(page) AS derniere_page
FROM rang
GROUP BY etat
ORDER BY etat;

-- M12. Durée de la passe complète du dimanche (vendeur:calculate-scores --force, 22:00 Paris,
-- verrou de 3 h, « 1 h 07 » d'après bootstrap/app.php) et passages des crons des scores
-- (vendeur_scores Q5 ; opportunity_scores Q5). M12a : heures où vendeur_scores a reçu au moins
-- 1000 lignes. M12b et M12c : cron_runs, dont ran_at est la fin de la tâche (RecordCronRun) ; la
-- passe --force et la passe de 00:30 y portent le même nom de commande.
SELECT 'M12a' AS mesure, DATE_FORMAT(calculated_at, '%Y-%m-%d %H') AS heure, COUNT(*) AS lignes,
       MIN(calculated_at) AS premiere, MAX(calculated_at) AS derniere
FROM vendeur_scores
GROUP BY heure
HAVING COUNT(*) >= 1000
ORDER BY heure;

SELECT 'M12b' AS mesure, command, status, COUNT(*) AS passages, MIN(ran_at) AS premier, MAX(ran_at) AS dernier
FROM cron_runs
WHERE command IN ('scoring:calculate', 'vendeur:calculate-scores', 'vendeur:rebuild-potentiels',
                  'valuation:calculate', 'listings:resolve-sirens')
  AND ran_at >= NOW() - INTERVAL 35 DAY
GROUP BY command, status
ORDER BY command, status;

SELECT 'M12c' AS mesure, command, status, ran_at
FROM cron_runs
WHERE command = 'vendeur:calculate-scores' AND ran_at >= NOW() - INTERVAL 35 DAY
ORDER BY ran_at;

-- M13. Dirigeant du vendeur (vendeur_potentiels Q8, #194) : nom, naissance et fonction tirés de
-- trois MAX() indépendants par la reconstruction ; sur la population d'aujourd'hui, SIREN dont
-- aucune modification ne porte le triplet retenu, ou le couple nom et naissance. Puis, dans la
-- liste figée, fonction au code INPI 40 (liquidateur) prise pour celle du dirigeant.
WITH agg AS (
    SELECT m.siren, MAX(m.nom_dirigeant) AS nom, MAX(m.date_naissance_dirigeant) AS naiss,
           MAX(m.fonction_dirigeant) AS fct, COUNT(DISTINCT m.nom_dirigeant) AS noms
    FROM bodacc_scan m
    LEFT JOIN (SELECT DISTINCT siren AS cs FROM bodacc_scan
               WHERE type_annonce = 'cession_fonds' AND scan_year IN (2024, 2025)
                 AND siren IS NOT NULL AND siren != '') cessed ON cessed.cs = m.siren
    WHERE m.type_annonce = 'modification'
      AND m.scan_year BETWEEN YEAR(CURDATE() - INTERVAL 24 MONTH) AND YEAR(CURDATE())
      AND m.date_publication >= CURDATE() - INTERVAL 24 MONTH
      AND m.siren IS NOT NULL AND m.siren != '' AND cessed.cs IS NULL
    GROUP BY m.siren
)
SELECT 'M13a' AS mesure, COUNT(*) AS vendeurs, SUM(agg.nom IS NOT NULL) AS avec_nom,
       SUM(agg.noms > 1) AS plusieurs_noms,
       SUM(agg.nom IS NOT NULL AND NOT EXISTS (
           SELECT 1 FROM bodacc_scan b
           WHERE b.siren = agg.siren AND b.type_annonce = 'modification'
             AND b.scan_year BETWEEN YEAR(CURDATE() - INTERVAL 24 MONTH) AND YEAR(CURDATE())
             AND b.date_publication >= CURDATE() - INTERVAL 24 MONTH
             AND b.nom_dirigeant <=> agg.nom AND b.date_naissance_dirigeant <=> agg.naiss
             AND b.fonction_dirigeant <=> agg.fct)) AS triplet_recompose,
       SUM(agg.nom IS NOT NULL AND NOT EXISTS (
           SELECT 1 FROM bodacc_scan b
           WHERE b.siren = agg.siren AND b.type_annonce = 'modification'
             AND b.scan_year BETWEEN YEAR(CURDATE() - INTERVAL 24 MONTH) AND YEAR(CURDATE())
             AND b.date_publication >= CURDATE() - INTERVAL 24 MONTH
             AND b.nom_dirigeant <=> agg.nom AND b.date_naissance_dirigeant <=> agg.naiss)) AS nom_naissance_recompose
FROM agg;

SELECT 'M13b' AS mesure, COUNT(*) AS vendeurs, SUM(nom_dirigeant IS NOT NULL) AS avec_nom,
       SUM(fonction_dirigeant REGEXP '^[0-9]+$') AS fonction_en_code,
       SUM(fonction_dirigeant = '40') AS fonction_liquidateur,
       SUM(fonction_dirigeant = '40' AND age_dirigeant IS NOT NULL) AS liquidateur_avec_age,
       SUM(age_dirigeant < 18) AS age_sous_18, SUM(age_dirigeant > 110) AS age_au_dessus_de_110
FROM vendeur_potentiels;

-- M14. Drapeau patrimonial (vendeur_potentiels Q8, #193) : la reconstruction teste le plus grand
-- chiffre d'affaires de tous les exercices (MAX(revenue)) ; sur la population d'aujourd'hui,
-- vendeurs à objet de détention (SocietePatrimoniale) et sans effectif que ce plus grand CA garde
-- vendeurs alors que le dernier exercice a un CA nul ou absent, et ceux que seules des lignes inpi
-- (total du passif, D2) gardent vendeurs.
WITH ca AS (
    SELECT company_id, MAX(revenue) AS ca_max, MAX(IF(source <> 'inpi', revenue, NULL)) AS ca_max_hors_inpi,
           SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(revenue, 'NULL') ORDER BY fiscal_year_end DESC, id DESC SEPARATOR '|'), '|', 1) AS ca_dernier
    FROM financial_data GROUP BY company_id
), agg AS (
    SELECT m.siren, MAX(c.id) AS company_id, MAX(m.code_naf) AS code_naf, MAX(m.forme_juridique) AS forme,
           MAX(c.effectifs) AS effectifs
    FROM bodacc_scan m
    LEFT JOIN companies c ON c.siren = m.siren AND c.deleted_at IS NULL
    LEFT JOIN (SELECT DISTINCT siren AS cs FROM bodacc_scan
               WHERE type_annonce = 'cession_fonds' AND scan_year IN (2024, 2025)
                 AND siren IS NOT NULL AND siren != '') cessed ON cessed.cs = m.siren
    WHERE m.type_annonce = 'modification'
      AND m.scan_year BETWEEN YEAR(CURDATE() - INTERVAL 24 MONTH) AND YEAR(CURDATE())
      AND m.date_publication >= CURDATE() - INTERVAL 24 MONTH
      AND m.siren IS NOT NULL AND m.siren != '' AND cessed.cs IS NULL
    GROUP BY m.siren
), d AS (
    SELECT agg.*, ca.ca_max, ca.ca_max_hors_inpi, ca.ca_dernier,
           (agg.forme IN ('6521', '6534', '6536', '6539', '6540', '6541', '6542', '6599')
            OR LEFT(agg.code_naf, 5) IN ('64.20', '66.30') OR LEFT(agg.code_naf, 4) IN ('6420', '6630')) AS detention
    FROM agg LEFT JOIN ca ON ca.company_id = agg.company_id
)
SELECT 'M14' AS mesure, COUNT(*) AS vendeurs,
       SUM(detention AND COALESCE(effectifs, 0) = 0) AS objet_de_detention_sans_effectif,
       SUM(detention AND COALESCE(effectifs, 0) = 0 AND COALESCE(ca_max, 0) = 0) AS patrimoniaux,
       SUM(detention AND COALESCE(effectifs, 0) = 0 AND COALESCE(ca_max, 0) <> 0) AS gardes_par_le_plus_grand_ca,
       SUM(detention AND COALESCE(effectifs, 0) = 0 AND COALESCE(ca_max, 0) <> 0
           AND (ca_dernier = 'NULL' OR ca_dernier + 0 = 0)) AS dernier_ca_nul_ou_absent,
       SUM(detention AND COALESCE(effectifs, 0) = 0 AND COALESCE(ca_max, 0) <> 0
           AND COALESCE(ca_max_hors_inpi, 0) = 0) AS ca_seulement_par_des_lignes_inpi
FROM d;

-- M15. Visiteurs des favoris et des recherches enregistrées (favorites, saved_searches Q7, Q8) :
-- une ligne par visiteur, sans son identifiant. Le cookie qui porte ces lignes vit 90 jours et
-- n'est jamais prolongé (HandlesVisitorCookie, CacheKeys::VISITOR_COOKIE_TTL_MINUTES) :
-- premiere_ecriture_il_y_a_plus_de_90_jours dit que le cookie a expiré, au plus tard aujourd'hui,
-- s'il a été posé par cette première écriture.
SELECT 'M15' AS mesure, v.favoris, v.recherches, v.premiere_ecriture, v.derniere_ecriture,
       (v.premiere_ecriture < NOW() - INTERVAL 90 DAY) AS premiere_ecriture_il_y_a_plus_de_90_jours,
       v.notes
FROM (SELECT u.session_id, SUM(u.t = 'f') AS favoris, SUM(u.t = 's') AS recherches,
             MIN(u.created_at) AS premiere_ecriture, MAX(u.created_at) AS derniere_ecriture,
             SUM(u.avec_note) AS notes
      FROM (SELECT session_id, created_at, 'f' AS t, (notes IS NOT NULL AND notes <> '') AS avec_note FROM favorites
            UNION ALL
            SELECT session_id, created_at, 's', 0 FROM saved_searches) u
      GROUP BY u.session_id) v
ORDER BY v.premiere_ecriture;
