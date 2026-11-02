-- Complément de l'audit des tables des sources externes et des tables techniques (#291) :
-- contenu de la table cache, regroupé par forme de clé ; en lecture seule.
--
-- Une mesure. Pour chaque forme de clé : nombre de lignes, octets des valeurs et lignes déjà
-- expirées. Forme : empreintes (32 caractères hexadécimaux ou plus) et nombres remplacés par `#`,
-- clé coupée au premier `_` puis au deuxième `.`. Les clés du limiteur de connexion (`@`, `|` ou
-- `:timer`), qui contiennent une adresse e-mail et une IP, deviennent toutes `limiteur`. Aucune
-- valeur du cache ni aucune clé entière ne sort : ni adresse e-mail, ni IP, ni donnée personnelle.
-- 30 formes au plus, les plus lourdes d'abord, puis une ligne `total` et une ligne
-- `table_sur_disque` (lignes et octets lus dans `information_schema.tables`, données et index) :
-- le poids des valeurs n'est pas celui de la table (décision du 2026-10-19, #291).
-- `expiration` et `UNIX_TIMESTAMP()` sont des secondes depuis 1970 : le fuseau n'y joue pas.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-divers.sql > database/audit/complement-divers-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-divers.sql
--
-- Sans `-t` : colonnes séparées par des tabulations ; mysql met une ligne d'en-tête avant le
-- résultat.
--
-- Coût : une lecture entière de cache (10447 lignes, 149.44 Mo en prod,
-- `mesures-prod-2026-10-20.txt`), deux fois (formes, puis total) ; aucune autre table n'est lue.
-- Durée attendue : quelques secondes. Le cache s'écrit sans arrêt (requêtes des pages,
-- admin:warm-status toutes les 4 min) : la mesure est une photo. La lancer hors de 11:45-12:05
-- Paris (cessions:warm-analyse 11:45, cessions:warm-marche 11:50 réécrivent les panels du module
-- Cessions), hors des minutes :00 à :05 et :30 à :35 de chaque heure (dashboard:warm,
-- analytics:warm, carte:warm), et jamais juste après un déploiement (`deploy.sh` vide tout le
-- cache), pour que les formes lourdes y soient (`bootstrap/app.php`).

SET SESSION TRANSACTION READ ONLY;
SET SESSION information_schema_stats_expiry = 0;
SET NAMES utf8mb4;
SET time_zone = '+00:00';

SELECT forme, lignes, octets, expirees FROM (
  SELECT CASE WHEN `key` LIKE '%@%' OR `key` LIKE '%|%' OR `key` LIKE '%:timer' THEN 'limiteur'
              ELSE SUBSTRING_INDEX(SUBSTRING_INDEX(REGEXP_REPLACE(`key`, '[0-9a-f]{32,}|[0-9]+', '#'), '_', 1), '.', 2) END AS forme,
         COUNT(*) AS lignes, SUM(LENGTH(value)) AS octets, SUM(expiration < UNIX_TIMESTAMP()) AS expirees
  FROM cache GROUP BY forme ORDER BY octets DESC LIMIT 30) AS f
UNION ALL SELECT 'total', COUNT(*), SUM(LENGTH(value)), SUM(expiration < UNIX_TIMESTAMP()) FROM cache
UNION ALL SELECT 'table_sur_disque', table_rows, data_length + index_length, NULL
  FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'cache';
