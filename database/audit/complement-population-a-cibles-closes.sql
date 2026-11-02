-- Complément de l'audit D1g (#292) : cibles dont la dernière procédure en base est une clôture ; en
-- lecture seule. Mesure PA9b de `database/audit/preuves/population-a.md` (§ Q10, R91), demandée par
-- la relecture neutre : elle donne en prod le volume en base de la réparation R91, mesuré jusque-là
-- sur dev seulement.
--
-- Une mesure, PA9b, un résultat : cibles (`is_target = 1`, non supprimées, SIREN non vide) ; parmi
-- elles, celles dont la dernière procédure en base (`is_collective_procedure = 1`, la plus récente
-- par `date` puis `id`) a pour nature de jugement (`jugement.nature` du 3e segment de `content`) une
-- clôture pour insuffisance d'actif, une clôture pour extinction du passif, une clôture quelconque ;
-- et celles dont le texte cite une clôture sans que la nature en soit une. Aucune valeur de texte
-- des données ne sort : comptes seulement.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-population-a-cibles-closes.sql > database/audit/complement-population-a-cibles-closes-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-population-a-cibles-closes.sql
--
-- Sans `-t` : colonnes séparées par des tabulations, une ligne d'en-tête.
--
-- Coût : par cible (environ 49000 en prod), une recherche de sa dernière procédure par l'index
-- `company_id` de `bodacc_announcements`. La lancer hors de 11:00-11:45 Paris (`bodacc:scan` écrit
-- annonces et entreprises) et hors du 1er du mois à 03:30 Paris (`companies:purge`).

SET SESSION TRANSACTION READ ONLY;
SET NAMES utf8mb4;
SET time_zone = '+00:00';

SELECT 'PA9b' AS mesure, NOW() AS lu_utc, COUNT(*) AS cibles,
       SUM(d.nature LIKE 'Jugement de cl_ture pour insuffisance d%') AS cloture_insuffisance_actif,
       SUM(d.nature LIKE 'Jugement de cl_ture pour extinction du passif%') AS cloture_extinction_passif,
       SUM(d.nature LIKE '%cl_ture%') AS nature_cloture,
       SUM(d.content LIKE '%cl_ture%' AND NOT COALESCE(d.nature LIKE '%cl_ture%', 0)) AS cloture_hors_nature
FROM (SELECT c.id, x.content,
             JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(SUBSTRING_INDEX(SUBSTRING_INDEX(x.content, ' | ', 3), ' | ', -1)),
                                          SUBSTRING_INDEX(SUBSTRING_INDEX(x.content, ' | ', 3), ' | ', -1), NULL), '$.nature')) AS nature
      FROM companies c
      JOIN LATERAL (SELECT a.content FROM bodacc_announcements a WHERE a.company_id = c.id AND a.is_collective_procedure = 1
                    ORDER BY a.date DESC, a.id DESC LIMIT 1) x
      WHERE c.is_target = 1 AND c.deleted_at IS NULL AND c.siren <> '') d;
