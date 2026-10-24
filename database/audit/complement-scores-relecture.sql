-- Complément de l'audit des tables des scores et des données des utilisateurs (#290), demandé par
-- la relecture neutre des fiches : opportunity_scores, company_valuations, vendeur_scores,
-- vendeur_potentiels, favorites ; en lecture seule.
--
-- Huit mesures, numérotées M16 à M23 à la suite de M7 à M15 de `complement-scores-fusion.sql`.
-- Chaque résultat commence par sa colonne `mesure`. La question que chacune tranche est dans la
-- section « Relecture neutre du 2026-10-24 » ou « Q10 » du fichier de preuves de sa table
-- (`database/audit/preuves/<table>.md`) :
--   M16  vendeur_scores, Q10 purge : ce que la purge des scores hors population retirerait aux
--        écrans qui lisent la table vendeur figée, aux annonces et aux plans de cession.
--   M17  opportunity_scores (2) : critère secteur rejoué sur le NAF d'aujourd'hui.
--   M18  opportunity_scores, company_valuations, favorites, vendeur_scores : usage des index depuis
--        le démarrage du serveur (M18b : durée de service).
--   M19  company_valuations (1), Q10 : valorisations de non-cibles lues par le module Vendeur.
--   M20  opportunity_scores (6), (7), (9) : mois décimaux du libellé de fraîcheur, ex aequo à la
--        dixième place du top 10, scores 60 et plus des clés 97 et 98.
--   M21  vendeur_scores (9), vendeur_potentiels (7) : critères sans donnée, départements inconnus
--        des cartes.
--   M22  préalables des chantiers : durée du recalcul complet du 2026-08-20, réglages d'attente de
--        verrous, passages du récapitulatif des tâches (monitor:cron-digest).
--   M23  vendeur_scores (6), vendeur_potentiels (8), R11 : SIREN modifiés sur 24 mois retirés
--        comme « déjà cédés », dont acquéreurs.
-- Aucune valeur de texte des données ne sort : comptes, dates, durées, deux premiers caractères du
-- code postal (M20c) et noms d'index, de commandes et de réglages du serveur. Toutes les dates sont
-- en UTC (`time_zone` posé plus bas).
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-scores-relecture.sql > database/audit/complement-scores-relecture-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-scores-relecture.sql
--
-- Sans `-t` : colonnes séparées par des tabulations ; mysql met une ligne d'en-tête avant chaque
-- résultat.
--
-- Coût : M16, M19 et M23 agrègent les modifications de 24 mois de bodacc_scan par l'index
-- (scan_year, type_annonce), comme M11 de `complement-scores-fusion.sql` ; M17 et M21a lisent
-- opportunity_scores et vendeur_scores en entier (JSON des critères) ; le reste lit les tables par
-- leur clé ou performance_schema. Sur dev, environ 45 s en tout (M23 22 s, M16 4 s).
-- La lancer entre 09:15 et 10:45 Paris, n'importe quel jour (`bootstrap/app.php`) : après
-- scoring:calculate (00:00), vendeur:calculate-scores (00:30), vendeur:rebuild-potentiels (00:45),
-- valuation:calculate (01:00), les enrichissements SIRENE et INPI de bodacc_scan (23:30 à environ
-- 09:00), listings:resolve-sirens (08:00, écrit vendeur_scores) et listings:cleanup (dimanche 09:00,
-- environ 4 min, écrit listings que lit M16) ; avant bodacc:scan (11:00). Les compteurs de M18
-- repartent à zéro à chaque redémarrage de MySQL.

SET SESSION TRANSACTION READ ONLY;
SET SESSION information_schema_stats_expiry = 0;
SET NAMES utf8mb4;
SET time_zone = '+00:00';

WITH pop AS (
    SELECT DISTINCT m.siren FROM bodacc_scan m
    LEFT JOIN (SELECT DISTINCT siren AS cs FROM bodacc_scan
               WHERE type_annonce = 'cession_fonds' AND scan_year IN (2024, 2025)
                 AND siren IS NOT NULL AND siren != '') cessed ON cessed.cs = m.siren
    WHERE m.type_annonce = 'modification'
      AND m.scan_year BETWEEN YEAR(CURDATE() - INTERVAL 24 MONTH) AND YEAR(CURDATE())
      AND m.date_publication >= CURDATE() - INTERVAL 24 MONTH
      AND m.siren IS NOT NULL AND m.siren != '' AND cessed.cs IS NULL
), fenetre AS (
    SELECT DISTINCT siren FROM bodacc_scan
    WHERE type_annonce = 'modification'
      AND scan_year BETWEEN YEAR(CURDATE() - INTERVAL 24 MONTH) AND YEAR(CURDATE())
      AND date_publication >= CURDATE() - INTERVAL 24 MONTH
      AND siren IS NOT NULL AND siren != ''
), hors AS (
    SELECT vs.siren, vs.level FROM vendeur_scores vs LEFT JOIN pop ON pop.siren = vs.siren WHERE pop.siren IS NULL
)
SELECT 'M16' AS mesure, COUNT(*) AS scores_hors_population,
       COALESCE(SUM(f.siren IS NOT NULL), 0) AS sortis_par_la_seule_exclusion_des_cessions,
       COALESCE(SUM(vp.siren IS NOT NULL), 0) AS dans_la_liste,
       COALESCE(SUM(vp.is_patrimonial = 0), 0) AS dans_la_liste_non_patrimoniale,
       COALESCE(SUM(vp.is_patrimonial = 0 AND h.level = 'tres_probable'), 0) AS tres_probables_du_module,
       COALESCE(SUM(vp.is_patrimonial = 0 AND c.latitude IS NOT NULL AND c.longitude IS NOT NULL), 0) AS points_de_la_carte_du_module,
       COALESCE(SUM(EXISTS (SELECT 1 FROM listings l WHERE l.siren = h.siren AND l.is_active = 1)), 0) AS avec_annonce_active,
       COALESCE(SUM(EXISTS (SELECT 1 FROM bodacc_announcements ba WHERE ba.company_id = c.id AND ba.content LIKE '%plan de cession%')), 0) AS avec_plan_de_cession
FROM hors h
LEFT JOIN fenetre f ON f.siren = h.siren
LEFT JOIN vendeur_potentiels vp ON vp.siren = h.siren
LEFT JOIN companies c ON c.siren = h.siren AND c.deleted_at IS NULL;

WITH s AS (
    SELECT o.score, o.level,
           CAST(JSON_EXTRACT(o.criteria_details, '$."Attractivité du secteur".score') AS SIGNED) AS s_pts,
           REPLACE(TRIM(COALESCE(c.naf_code, '')), '.', '') AS n
    FROM opportunity_scores o JOIN companies c ON c.id = o.company_id AND c.deleted_at IS NULL
), p AS (
    SELECT s.*, CASE
        WHEN n = '' THEN 15
        WHEN LEFT(n, 4) IN ('5829', '5821') THEN 30 WHEN LEFT(n, 4) = '4773' THEN 25
        WHEN LEFT(n, 2) IN ('62', '63') THEN 30 WHEN LEFT(n, 2) = '58' THEN 16
        WHEN LEFT(n, 2) IN ('69', '70', '71', '75') THEN 25 WHEN LEFT(n, 2) = '73' THEN 23
        WHEN LEFT(n, 2) IN ('74', '28') THEN 22 WHEN LEFT(n, 2) = '27' THEN 21
        WHEN LEFT(n, 2) IN ('45', '46', '25') THEN 20 WHEN LEFT(n, 2) IN ('47', '49') THEN 18
        WHEN LEFT(n, 2) = '55' THEN 15 WHEN LEFT(n, 2) = '56' THEN 12 ELSE 15 END AS s_now
    FROM s
)
SELECT 'M17' AS mesure, COUNT(*) AS scores, SUM(s_now <> s_pts) AS secteur_perime,
       SUM(GREATEST(s_pts - s_now, 0)) AS points_perdus, SUM(GREATEST(s_now - s_pts, 0)) AS points_gagnes,
       SUM(CASE WHEN score - s_pts + s_now >= 75 THEN 'excellent' WHEN score - s_pts + s_now >= 65 THEN 'good'
                WHEN score - s_pts + s_now >= 55 THEN 'medium' ELSE 'low' END <> level) AS niveau_change_par_le_secteur
FROM p;

SELECT 'M18' AS mesure, object_name, index_name, count_read, count_fetch
FROM performance_schema.table_io_waits_summary_by_index_usage
WHERE object_schema = DATABASE()
  AND object_name IN ('opportunity_scores', 'company_valuations', 'favorites', 'vendeur_scores')
ORDER BY object_name, index_name;
SELECT 'M18b' AS mesure, VARIABLE_VALUE AS secondes_depuis_le_demarrage
FROM performance_schema.global_status WHERE VARIABLE_NAME = 'Uptime';

WITH pop AS (
    SELECT DISTINCT m.siren FROM bodacc_scan m
    LEFT JOIN (SELECT DISTINCT siren AS cs FROM bodacc_scan
               WHERE type_annonce = 'cession_fonds' AND scan_year IN (2024, 2025)
                 AND siren IS NOT NULL AND siren != '') cessed ON cessed.cs = m.siren
    WHERE m.type_annonce = 'modification'
      AND m.scan_year BETWEEN YEAR(CURDATE() - INTERVAL 24 MONTH) AND YEAR(CURDATE())
      AND m.date_publication >= CURDATE() - INTERVAL 24 MONTH
      AND m.siren IS NOT NULL AND m.siren != '' AND cessed.cs IS NULL
)
SELECT 'M19' AS mesure, COUNT(*) AS valorisations_de_non_cibles,
       SUM(pop.siren IS NOT NULL) AS de_vendeurs_de_la_population,
       SUM(vp.siren IS NOT NULL) AS dans_la_liste_vendeur,
       SUM(c.deleted_at IS NOT NULL) AS entreprise_retiree
FROM company_valuations cv
JOIN companies c ON c.id = cv.company_id AND c.is_target = 0
LEFT JOIN pop ON pop.siren = c.siren
LEFT JOIN vendeur_potentiels vp ON vp.siren = c.siren;

SELECT 'M20a' AS mesure, COUNT(*) AS scores,
       SUM(JSON_UNQUOTE(JSON_EXTRACT(criteria_details, '$."Fraîcheur de la procédure".details')) REGEXP 'il y a -?[0-9]+\\.[0-9]+ mois') AS mois_decimaux
FROM opportunity_scores;
WITH t AS (SELECT o.score FROM opportunity_scores o JOIN companies c ON c.id = o.company_id AND c.deleted_at IS NULL
           ORDER BY o.score DESC LIMIT 1 OFFSET 9)
SELECT 'M20b' AS mesure, t.score AS score_dixieme,
       (SELECT COUNT(*) FROM opportunity_scores o JOIN companies c ON c.id = o.company_id AND c.deleted_at IS NULL WHERE o.score > t.score) AS au_dessus,
       (SELECT COUNT(*) FROM opportunity_scores o JOIN companies c ON c.id = o.company_id AND c.deleted_at IS NULL WHERE o.score = t.score) AS ex_aequo_a_la_dixieme
FROM t;
SELECT 'M20c' AS mesure, SUBSTRING(c.postal_code, 1, 2) AS cle, COUNT(*) AS scores_60_et_plus,
       COUNT(DISTINCT SUBSTRING(c.postal_code, 1, 3)) AS departements_regroupes
FROM companies c JOIN opportunity_scores o ON o.company_id = c.id
WHERE c.deleted_at IS NULL AND o.score >= 60 AND SUBSTRING(c.postal_code, 1, 2) IN ('97', '98')
GROUP BY cle;

SELECT 'M21a' AS mesure, COUNT(*) AS scores,
       SUM(JSON_EXTRACT(details, '$.retard_depot.score') = 0) AS retard_depot_a_0,
       SUM(JSON_UNQUOTE(JSON_EXTRACT(details, '$.retard_depot.details')) IN ('Aucune donnée comptable disponible', 'Données comptables indisponibles (entreprise non identifiée)')) AS retard_depot_sans_donnee,
       SUM(JSON_UNQUOTE(JSON_EXTRACT(details, '$.age_dirigeant.details')) IN ('Âge dirigeant inconnu', 'Âge dirigeant invalide')) AS age_inconnu_ou_invalide,
       SUM(JSON_UNQUOTE(JSON_EXTRACT(details, '$.anciennete.details')) LIKE 'Ancienneté inconnue%') AS anciennete_inconnue
FROM vendeur_scores;
SELECT 'M21b' AS mesure, COUNT(*) AS lignes, SUM(departement_carte IS NULL) AS sans_departement,
       SUM(departement_carte IS NOT NULL
           AND NOT (departement_carte REGEXP '^[0-9]{2}$' AND departement_carte NOT IN ('00', '96', '97', '98', '99'))
           AND departement_carte NOT IN ('971', '972', '973', '974', '975', '976')) AS departement_inconnu_des_cartes,
       SUM(departement_carte = '[N') AS non_diffusible,
       SUM(code_postal = '97') AS outre_mer_sous_97_dans_code_postal
FROM vendeur_potentiels;

SELECT 'M22a' AS mesure, COUNT(*) AS scores_recalcules, MIN(calculated_at) AS debut, MAX(calculated_at) AS fin,
       TIMESTAMPDIFF(SECOND, MIN(calculated_at), MAX(calculated_at)) AS duree_s
FROM opportunity_scores
WHERE calculated_at >= '2026-08-20 00:00:00' AND calculated_at < '2026-08-21 00:00:00'
  AND created_at < '2026-08-20 00:00:00';
SELECT 'M22b' AS mesure, @@global.transaction_isolation AS isolation,
       @@global.innodb_lock_wait_timeout AS attente_verrou_ligne_s,
       @@global.lock_wait_timeout AS attente_verrou_metadonnees_s;
SELECT 'M22c' AS mesure, command, status, COUNT(*) AS passages, MIN(ran_at) AS premier, MAX(ran_at) AS dernier
FROM cron_runs
WHERE command = 'monitor:cron-digest' AND ran_at >= NOW() - INTERVAL 35 DAY
GROUP BY command, status;

WITH cessed AS (
    SELECT siren, MAX(siren_acheteur = siren) AS acquereur FROM bodacc_scan
    WHERE type_annonce = 'cession_fonds' AND scan_year IN (2024, 2025) AND siren IS NOT NULL AND siren != ''
    GROUP BY siren
), modif AS (
    SELECT DISTINCT siren FROM bodacc_scan
    WHERE type_annonce = 'modification'
      AND scan_year BETWEEN YEAR(CURDATE() - INTERVAL 24 MONTH) AND YEAR(CURDATE())
      AND date_publication >= CURDATE() - INTERVAL 24 MONTH
      AND siren IS NOT NULL AND siren != ''
)
SELECT 'M23' AS mesure, COUNT(*) AS sirens_modifies, SUM(c.siren IS NOT NULL) AS retires_comme_cedes,
       SUM(c.acquereur = 1) AS dont_acquereurs
FROM modif m LEFT JOIN cessed c ON c.siren = m.siren;

