-- Complément de l'audit des tables des scores et des données des utilisateurs (#290) :
-- opportunity_scores, company_valuations, vendeur_scores, vendeur_potentiels, favorites,
-- saved_searches ; en lecture seule.
--
-- Six mesures, numérotées M1 à M6. Aucune valeur de texte des données ne sort : comptes,
-- identifiants, dates et durées. Les noms de tables et de colonnes qui sortent sont ceux du
-- schéma, pas des données. Toutes les dates sont en UTC (`time_zone` posé plus bas).
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-scores.sql > database/audit/complement-scores-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-scores.sql
--
-- Sans `-t` : colonnes séparées par des tabulations ; mysql met une ligne d'en-tête avant chaque
-- résultat.
--
-- Coût : la plus grosse table lue est vendeur_scores (331331 lignes, 569 Mo en prod,
-- `mesures-prod-2026-10-20.txt`), lue en entier par M2 et M3 ; les autres pèsent moins de 55 Mo.
-- Les jointures de M5 passent par la clé primaire de companies et l'index unique de son siren.
-- Aucune requête ne lit bodacc_scan. Durée attendue : moins d'une minute.
-- La lancer hors de 21:50-02:00 Paris (scoring:calculate 00:00, vendeur:calculate-scores 00:30,
-- vendeur:rebuild-potentiels 00:45, valuation:calculate 01:00), hors de la nuit du dimanche au
-- lundi, de 22:00 à la fin de vendeur:calculate-scores --force (« environ 1 h 07 » d'après le
-- commentaire de `bootstrap/app.php`, démenti par la mesure : 5 h 37 le 2026-10-18, jusqu'à 03:37
-- Paris, M12a de `complement-scores-fusion-prod.txt`), et hors de 08:00-08:15 Paris
-- (listings:resolve-sirens écrit vendeur_scores), pour que les comptes ne bougent pas pendant la
-- mesure (`bootstrap/app.php`). Créneau corrigé le 2026-10-25, après la revue.

SET SESSION TRANSACTION READ ONLY;
SET SESSION information_schema_stats_expiry = 0;
SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- M1. Définition réelle des colonnes de date des six tables, et réglages du serveur qui la
-- décident (Q1 ; « Date de calcul réécrite », AMELIORATIONS.md). 1 = oui.
SELECT
    table_name,
    column_name,
    data_type,
    (is_nullable = 'YES') AS nullable,
    column_default,
    (extra LIKE '%on update CURRENT_TIMESTAMP%') AS reecrit_a_chaque_update
FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND table_name IN ('opportunity_scores', 'company_valuations', 'vendeur_scores',
                     'vendeur_potentiels', 'favorites', 'saved_searches')
  AND data_type IN ('timestamp', 'datetime', 'date')
ORDER BY table_name, ordinal_position;

SELECT
    @@version AS version,
    @@explicit_defaults_for_timestamp AS explicit_defaults_for_timestamp,
    @@global.time_zone AS fuseau_serveur,
    @@system_time_zone AS fuseau_systeme;

-- M2. Effet de la réécriture : calculated_at face à updated_at et created_at (Q5, Q8).
-- Une mise à jour par DB::table() qui ne pose ni calculated_at ni updated_at (celle de
-- scoring:recompute-levels) laisse updated_at en place : seul un ON UPDATE y avance
-- calculated_at, d'où calc_apres_maj. Écarts en jours entiers.
SELECT
    'opportunity_scores' AS t,
    COUNT(*) AS lignes,
    SUM(calculated_at = updated_at) AS calc_egal_maj,
    SUM(calculated_at > updated_at) AS calc_apres_maj,
    SUM(calculated_at < updated_at) AS calc_avant_maj,
    SUM(updated_at IS NULL) AS maj_nulle,
    SUM(created_at = calculated_at) AS creation_egale_calc,
    MAX(TIMESTAMPDIFF(DAY, created_at, calculated_at)) AS ecart_max_creation_calc_j,
    ROUND(AVG(TIMESTAMPDIFF(DAY, created_at, calculated_at)), 1) AS ecart_moyen_creation_calc_j,
    MAX(TIMESTAMPDIFF(SECOND, updated_at, calculated_at)) AS avance_max_calc_sur_maj_s
FROM opportunity_scores
UNION ALL
SELECT
    'company_valuations',
    COUNT(*),
    SUM(calculated_at = updated_at),
    SUM(calculated_at > updated_at),
    SUM(calculated_at < updated_at),
    SUM(updated_at IS NULL),
    SUM(created_at = calculated_at),
    MAX(TIMESTAMPDIFF(DAY, created_at, calculated_at)),
    ROUND(AVG(TIMESTAMPDIFF(DAY, created_at, calculated_at)), 1),
    MAX(TIMESTAMPDIFF(SECOND, updated_at, calculated_at))
FROM company_valuations
UNION ALL
SELECT
    'vendeur_scores',
    COUNT(*),
    SUM(calculated_at = updated_at),
    SUM(calculated_at > updated_at),
    SUM(calculated_at < updated_at),
    SUM(updated_at IS NULL),
    SUM(created_at = calculated_at),
    MAX(TIMESTAMPDIFF(DAY, created_at, calculated_at)),
    ROUND(AVG(TIMESTAMPDIFF(DAY, created_at, calculated_at)), 1),
    MAX(TIMESTAMPDIFF(SECOND, updated_at, calculated_at))
FROM vendeur_scores;

-- M3. Lignes par mois de calculated_at, et par mois de created_at (Q5, Q6, Q7) : fraîcheur des
-- scores et dates des grandes passes de calcul.
SELECT 'opportunity_scores' AS t, 'calcul' AS date_lue, DATE_FORMAT(calculated_at, '%Y-%m') AS mois,
       COUNT(*) AS lignes, SUM(calculated_at > updated_at) AS calc_apres_maj
FROM opportunity_scores GROUP BY mois
UNION ALL
SELECT 'opportunity_scores', 'creation', DATE_FORMAT(created_at, '%Y-%m') AS mois,
       COUNT(*), SUM(calculated_at > updated_at)
FROM opportunity_scores GROUP BY mois
UNION ALL
SELECT 'company_valuations', 'calcul', DATE_FORMAT(calculated_at, '%Y-%m') AS mois,
       COUNT(*), SUM(calculated_at > updated_at)
FROM company_valuations GROUP BY mois
UNION ALL
SELECT 'company_valuations', 'creation', DATE_FORMAT(created_at, '%Y-%m') AS mois,
       COUNT(*), SUM(calculated_at > updated_at)
FROM company_valuations GROUP BY mois
UNION ALL
SELECT 'vendeur_scores', 'calcul', DATE_FORMAT(calculated_at, '%Y-%m') AS mois,
       COUNT(*), SUM(calculated_at > updated_at)
FROM vendeur_scores GROUP BY mois
UNION ALL
SELECT 'vendeur_scores', 'creation', DATE_FORMAT(created_at, '%Y-%m') AS mois,
       COUNT(*), SUM(calculated_at > updated_at)
FROM vendeur_scores GROUP BY mois
ORDER BY t, date_lue, mois;

-- M4. Dernier jour de calcul : lignes par jour sur les 14 derniers jours de chaque table (Q5) :
-- dit si le cron de nuit recalcule tout ou seulement une partie.
SELECT 'opportunity_scores' AS t, DATE(calculated_at) AS jour, COUNT(*) AS lignes
FROM opportunity_scores
WHERE calculated_at >= (SELECT MAX(calculated_at) FROM opportunity_scores) - INTERVAL 14 DAY
GROUP BY jour
UNION ALL
SELECT 'company_valuations', DATE(calculated_at) AS jour, COUNT(*)
FROM company_valuations
WHERE calculated_at >= (SELECT MAX(calculated_at) FROM company_valuations) - INTERVAL 14 DAY
GROUP BY jour
UNION ALL
SELECT 'vendeur_scores', DATE(calculated_at) AS jour, COUNT(*)
FROM vendeur_scores
WHERE calculated_at >= (SELECT MAX(calculated_at) FROM vendeur_scores) - INTERVAL 14 DAY
GROUP BY jour
ORDER BY t, jour;

-- M5. Rattachement aux entreprises (Q1, Q8) : lignes dont l'entreprise n'existe plus ou est
-- supprimée (soft delete), et doublons par entreprise (company_valuations n'a pas d'index
-- unique sur company_id en dev). vendeur_scores et vendeur_potentiels se rattachent par siren.
SELECT
    'opportunity_scores' AS t,
    COUNT(*) AS lignes,
    SUM(c.id IS NULL) AS entreprise_absente,
    SUM(c.deleted_at IS NOT NULL) AS entreprise_supprimee,
    COUNT(*) - COUNT(DISTINCT x.company_id) AS lignes_en_double
FROM opportunity_scores x LEFT JOIN companies c ON c.id = x.company_id
UNION ALL
SELECT
    'company_valuations',
    COUNT(*),
    SUM(c.id IS NULL),
    SUM(c.deleted_at IS NOT NULL),
    COUNT(*) - COUNT(DISTINCT x.company_id)
FROM company_valuations x LEFT JOIN companies c ON c.id = x.company_id
UNION ALL
SELECT
    'favorites',
    COUNT(*),
    SUM(c.id IS NULL),
    SUM(c.deleted_at IS NOT NULL),
    COUNT(*) - COUNT(DISTINCT x.company_id, x.session_id)
FROM favorites x LEFT JOIN companies c ON c.id = x.company_id
UNION ALL
SELECT
    'vendeur_scores',
    COUNT(*),
    SUM(c.id IS NULL),
    SUM(c.deleted_at IS NOT NULL),
    COUNT(*) - COUNT(DISTINCT x.siren)
FROM vendeur_scores x LEFT JOIN companies c ON c.siren = x.siren
UNION ALL
SELECT
    'vendeur_potentiels',
    COUNT(*),
    SUM(c.id IS NULL),
    SUM(c.deleted_at IS NOT NULL),
    COUNT(*) - COUNT(DISTINCT x.siren)
FROM vendeur_potentiels x LEFT JOIN companies c ON c.siren = x.siren;

-- M6. Données des visiteurs (Q7) : nombre de visiteurs distincts et dates, sans identifiant.
SELECT
    'favorites' AS t,
    COUNT(*) AS lignes,
    COUNT(DISTINCT session_id) AS visiteurs,
    MIN(created_at) AS premiere_creation,
    MAX(created_at) AS derniere_creation,
    SUM(updated_at > created_at) AS modifiees
FROM favorites
UNION ALL
SELECT
    'saved_searches',
    COUNT(*),
    COUNT(DISTINCT session_id),
    MIN(created_at),
    MAX(created_at),
    SUM(updated_at > created_at)
FROM saved_searches;
