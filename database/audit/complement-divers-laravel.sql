-- Complément de l'audit des tables techniques de Laravel (#291, D1f), en lecture seule :
-- sessions, cache_locks, jobs, job_batches, failed_jobs, password_reset_tokens, migrations (et le
-- compteur de users). Comptes, identifiants, dates, formes de clé, noms de tâches et de migrations
-- seulement : aucune adresse IP, aucun agent utilisateur, aucun payload, jeton ni adresse e-mail ne
-- sort (adresses et agents ne servent qu'à compter).
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-divers-laravel.sql > database/audit/complement-divers-laravel-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-divers-laravel.sql
--
-- Créneau : un jour de semaine, de 12:05 à 12:59 Paris, pendant enrich:annuaire (12:00 Paris,
-- verrou de 960 min), avant enrich:boamp (13:00 Paris), hors déploiement ; si possible connecté à
-- Cimeo dans le navigateur dans l'heure qui précède (L2 doit alors compter une ligne avec user_id).
-- Ce qui peut écrire pendant la mesure (règle 8 de METHODE.md) : sessions (toute requête web, robots
-- compris) ; cache_locks (le scheduler : admin:warm-status aux minutes multiples de 4, environ 10 s ;
-- dashboard:warm, analytics:warm, carte:warm à 12:30 ; enrich:annuaire déjà parti) ; jobs et
-- failed_jobs (seulement si le widget du tableau de bord ajoute un SIREN neuf, puis le worker) ;
-- migrations (seulement un déploiement) ; password_reset_tokens, job_batches et users (rien).
-- Chaque SELECT est une photo à son instant. L1 ouvre chaque table avant que L1b lise les compteurs
-- (sans quoi information_schema rend NULL, rcs_changes_2025.md, dernière section).
-- Coût : tables de 0 à 292 lignes, information_schema de huit tables, une variable de
-- performance_schema ; moins d'une seconde (dev : voir le fichier de fusion).
-- L3 nomme chaque verrou : sa clé vaut <préfixe du cache>framework/schedule-<sha1>, sha1 de
-- l'expression cron suivie de « php artisan » et de la commande (Event::mutexName(),
-- Event::normalizeCommand(), vérifié en dev le 2026-10-25). Les 33 lignes recopient
-- bootstrap/app.php au commit 0f4e8a4 ; « tache inconnue » signale un planning changé depuis.
-- Les deux commandes à date('Y') prennent l'année UTC du moment, comme PHP (application en UTC).

SET SESSION max_execution_time = 300000;
SET SESSION TRANSACTION READ ONLY;
SET SESSION information_schema_stats_expiry = 0;
SET SESSION group_concat_max_len = 1048576;
SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- L1 : comptes (ouvre aussi chaque table), heure, démarrage du serveur.
SELECT 'L1' AS mesure, (SELECT COUNT(*) FROM sessions) AS sessions, (SELECT COUNT(*) FROM cache_locks) AS cache_locks,
       (SELECT COUNT(*) FROM jobs) AS jobs, (SELECT COUNT(*) FROM job_batches) AS job_batches,
       (SELECT COUNT(*) FROM failed_jobs) AS failed_jobs, (SELECT COUNT(*) FROM password_reset_tokens) AS password_reset_tokens,
       (SELECT COUNT(*) FROM migrations) AS migrations, (SELECT COUNT(*) FROM users) AS users, NOW(6) AS maintenant,
       DATE_SUB(NOW(), INTERVAL (SELECT VARIABLE_VALUE FROM performance_schema.global_status WHERE VARIABLE_NAME = 'Uptime') SECOND) AS demarrage_serveur;
-- L1b : création, dernière écriture depuis le démarrage du serveur, compteur.
SELECT 'L1b' AS mesure, table_name, create_time, update_time, auto_increment FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name IN ('sessions','cache_locks','jobs','job_batches','failed_jobs','password_reset_tokens','migrations','users')
ORDER BY table_name;
-- L1c : empreintes des colonnes et des index, à comparer à la dev.
SELECT 'L1c' AS mesure, c.table_name, COUNT(*) AS colonnes,
       MD5(GROUP_CONCAT(CONCAT_WS(' ', c.column_name, c.column_type, c.is_nullable, IFNULL(c.column_default, '-'), c.extra) ORDER BY c.ordinal_position SEPARATOR '|')) AS empreinte_colonnes,
       (SELECT MD5(GROUP_CONCAT(CONCAT_WS(' ', s.index_name, s.non_unique, s.seq_in_index, s.column_name) ORDER BY s.index_name, s.seq_in_index SEPARATOR '|'))
          FROM information_schema.statistics s WHERE s.table_schema = c.table_schema AND s.table_name = c.table_name) AS empreinte_index
FROM information_schema.columns c
WHERE c.table_schema = DATABASE() AND c.table_name IN ('sessions','cache_locks','jobs','job_batches','failed_jobs','password_reset_tokens','migrations')
GROUP BY c.table_schema, c.table_name ORDER BY c.table_name;
-- L2 : sessions, comptes et dates (aucune adresse ni aucun agent ne sort).
SELECT 'L2' AS mesure, COUNT(*) AS lignes, SUM(user_id IS NOT NULL) AS avec_user_id, COUNT(DISTINCT user_id) AS comptes,
       SUM(user_id IS NOT NULL AND last_activity > UNIX_TIMESTAMP() - 7200) AS connectees_moins_de_120_min,
       FROM_UNIXTIME(MIN(last_activity)) AS premiere_activite, FROM_UNIXTIME(MAX(last_activity)) AS derniere_activite,
       SUM(last_activity > UNIX_TIMESTAMP() - 7200) AS moins_de_120_min,
       SUM(last_activity <= UNIX_TIMESTAMP() - 7200 AND last_activity > UNIX_TIMESTAMP() - 86400) AS de_2_a_24_h,
       SUM(last_activity <= UNIX_TIMESTAMP() - 86400) AS plus_de_24_h,
       COUNT(DISTINCT ip_address) AS adresses_distinctes, COUNT(DISTINCT user_agent) AS agents_distincts,
       SUM(user_agent IS NULL OR user_agent = '') AS sans_agent,
       SUM(REGEXP_LIKE(user_agent, 'bot|crawl|spider|slurp|curl|wget|python|go-http|java/|okhttp|scan|monitor|uptime|headless|httpclient|axios|node-fetch|libwww|zgrab|masscan|nmap|nikto|sqlmap|preview|externalhit', 'i')) AS agents_automates
FROM sessions;
SELECT 'L2b' AS mesure, DATE(FROM_UNIXTIME(last_activity)) AS jour, COUNT(*) AS lignes, SUM(user_id IS NOT NULL) AS avec_user_id
FROM sessions GROUP BY jour ORDER BY jour;
-- L2c : combien d'adresses ont n sessions (aucune adresse ne sort).
SELECT 'L2c' AS mesure, n AS sessions_par_adresse, COUNT(*) AS adresses
FROM (SELECT COUNT(*) AS n FROM sessions GROUP BY ip_address) AS t GROUP BY n ORDER BY n DESC LIMIT 10;
SELECT 'L2d' AS mesure, HOUR(FROM_UNIXTIME(last_activity)) AS heure_utc, COUNT(*) AS lignes
FROM sessions WHERE last_activity > UNIX_TIMESTAMP() - 86400 GROUP BY heure_utc ORDER BY heure_utc;
SELECT 'L2e' AS mesure, user_id IS NOT NULL AS connectee,
       REGEXP_LIKE(user_agent, 'bot|crawl|spider|slurp|curl|wget|python|go-http|java/|okhttp|scan|monitor|uptime|headless|httpclient|axios|node-fetch|libwww|zgrab|masscan|nmap|nikto|sqlmap|preview|externalhit', 'i') AS automate,
       COUNT(*) AS lignes
FROM sessions GROUP BY connectee, automate ORDER BY connectee, automate;
-- L3n : verrous présents et expirés à cet instant (une ligne même si la table est vide).
SELECT 'L3n' AS mesure, COUNT(*) AS verrous, SUM(expiration <= UNIX_TIMESTAMP()) AS expires FROM cache_locks;
-- L3 : chaque verrou nommé par sa tâche, préfixe, heure de prise, expiration (aucune clé entière ne sort).
SELECT 'L3' AS mesure,
       COALESCE(t.tache, IF(c.`key` REGEXP 'framework/schedule-[0-9a-f]{40}$', 'tache inconnue', 'autre')) AS tache,
       CASE WHEN c.`key` LIKE 'laravel-cache-framework/schedule-%' THEN 'laravel-cache-'
            WHEN c.`key` LIKE 'framework/schedule-%' THEN '(aucun)' ELSE 'autre' END AS prefixe,
       FROM_UNIXTIME(c.expiration) AS expiration, FROM_UNIXTIME(c.expiration - t.verrou_min * 60) AS pris_le,
       c.expiration <= UNIX_TIMESTAMP() AS expiree, ROUND((c.expiration - UNIX_TIMESTAMP()) / 60) AS minutes_restantes
FROM cache_locks AS c
LEFT JOIN (SELECT tache, verrou_min, SHA1(CONCAT(expr, 'php artisan ', cmd)) AS h FROM (
             SELECT 'scoring:calculate' AS tache, '0 0 * * *' AS expr, 'scoring:calculate' AS cmd, 1440 AS verrou_min
   UNION ALL SELECT 'vendeur:calculate-scores', '30 0 * * *', 'vendeur:calculate-scores', 1440
   UNION ALL SELECT 'vendeur:calculate-scores --force', '0 22 * * 0', 'vendeur:calculate-scores --force', 180
   UNION ALL SELECT 'vendeur:rebuild-potentiels', '45 0 * * *', 'vendeur:rebuild-potentiels', 60
   UNION ALL SELECT 'valuation:calculate', '0 1 * * *', 'valuation:calculate --only-targets --force --no-interaction', 10
   UNION ALL SELECT 'bodacc:enrich-sirene 2025', '0 2 * * *', 'bodacc:enrich-sirene --year=2025 --limit=10000 --delay=2000', 480
   UNION ALL SELECT 'bodacc:enrich-sirene 2024', '0 3 * * *', 'bodacc:enrich-sirene --year=2024 --limit=10000 --delay=2000', 480
   UNION ALL SELECT 'bodacc:reenrich-cession-naf', '0 16 * * *', 'bodacc:reenrich-cession-naf --limit=3000 --delay=4500', 300
   UNION ALL SELECT 'enrich:geocode', '0 4 * * *', 'enrich:geocode --limit=500', 1440
   UNION ALL SELECT 'bodacc:enrich-inpi', '0 5 * * *', 'bodacc:enrich-inpi --limit=5000 --session-size=200 --session-pause=600', 360
   UNION ALL SELECT 'bodacc:fix-naf', '0 6 * * *', 'bodacc:fix-naf --api-limit=5000', 360
   UNION ALL SELECT 'bodacc:scan', '0 11 * * *', 'bodacc:scan', 1440
   UNION ALL SELECT 'bodacc:scan-year', '0 21 * * *', CONCAT('bodacc:scan-year ', YEAR(NOW()), ' --resume --refresh=2'), 180
   UNION ALL SELECT 'bodacc:enrich-sirene annee courante', '30 23 * * *', CONCAT('bodacc:enrich-sirene --year=', YEAR(NOW()), ' --limit=10000 --delay=2000'), 480
   UNION ALL SELECT 'cessions:warm-analyse', '45 11 * * *', 'cessions:warm-analyse', 60
   UNION ALL SELECT 'cessions:warm-marche', '50 11 * * *', 'cessions:warm-marche', 60
   UNION ALL SELECT 'admin:warm-status', '*/4 * * * *', 'admin:warm-status', 5
   UNION ALL SELECT 'dashboard:warm', '*/30 * * * *', 'dashboard:warm', 10
   UNION ALL SELECT 'analytics:warm', '*/30 * * * *', 'analytics:warm', 10
   UNION ALL SELECT 'carte:warm', '*/30 * * * *', 'carte:warm', 10
   UNION ALL SELECT 'enrich:annuaire', '0 12 * * *', 'enrich:annuaire', 960
   UNION ALL SELECT 'enrich:annuaire --targets-only', '0 23 * * 0', 'enrich:annuaire --missing-address --targets-only', 960
   UNION ALL SELECT 'enrich:boamp', '0 13 * * *', 'enrich:boamp', 120
   UNION ALL SELECT 'enrich:legifrance', '0 14 * * *', 'enrich:legifrance', 1440
   UNION ALL SELECT 'monitor:cron-digest', '0 20 * * *', 'monitor:cron-digest', 1440
   UNION ALL SELECT 'ma:watch-rss', '30 6 * * *', 'ma:watch-rss', 1440
   UNION ALL SELECT 'listings:scrape', '0 7 * * *', 'listings:scrape --source=all', 1440
   UNION ALL SELECT 'listings:resolve-sirens', '0 8 * * *', 'listings:resolve-sirens --source=all --limit=200', 1440
   UNION ALL SELECT 'listings:geocode', '30 8 * * *', 'listings:geocode --limit=300', 60
   UNION ALL SELECT 'listings:cleanup', '0 9 * * 0', 'listings:cleanup --source=all --limit=500', 30
   UNION ALL SELECT 'decp:import', '30 7 * * 1', 'decp:import --force', 240
   UNION ALL SELECT 'companies:purge', '30 3 1 * *', 'companies:purge --days=90', 1440
   UNION ALL SELECT 'logs:purge', '30 4 * * 0', 'logs:purge --days=30 --execute', 1440) AS t0) AS t
  ON CAST(RIGHT(c.`key`, 40) AS BINARY) = CAST(t.h AS BINARY)
ORDER BY c.expiration;
-- L4 : migrations (noms, identifiants, lots, trous).
SELECT 'L4' AS mesure, COUNT(*) AS lignes, COUNT(DISTINCT migration) AS noms_distincts, MAX(id) AS id_max, MAX(batch) AS lot_max,
       COUNT(DISTINCT batch) AS lots, MD5(GROUP_CONCAT(migration ORDER BY migration SEPARATOR ',')) AS empreinte_noms
FROM migrations;
SELECT 'L4b' AS mesure, id, batch, migration FROM migrations ORDER BY id;
SELECT 'L4d' AS mesure, t.id AS id_absent FROM (SELECT id + 1 AS id FROM migrations) AS t
LEFT JOIN migrations m ON m.id = t.id WHERE m.id IS NULL AND t.id <= (SELECT MAX(id) FROM migrations) ORDER BY t.id;
-- L5 : files, comptes et dates (ni payload ni exception).
SELECT 'L5' AS mesure, 'jobs' AS table_mesuree, COUNT(*) AS lignes, SUM(reserved_at IS NOT NULL) AS reserves, MAX(attempts) AS essais_max,
       FROM_UNIXTIME(MIN(created_at)) AS premier, FROM_UNIXTIME(MAX(created_at)) AS dernier FROM jobs
UNION ALL SELECT 'L5', 'failed_jobs', COUNT(*), NULL, NULL, MIN(failed_at), MAX(failed_at) FROM failed_jobs
UNION ALL SELECT 'L5', 'job_batches', COUNT(*), SUM(finished_at IS NULL), SUM(failed_jobs), FROM_UNIXTIME(MIN(created_at)), FROM_UNIXTIME(MAX(created_at)) FROM job_batches;
SELECT 'L5b' AS mesure, queue, COUNT(*) AS lignes FROM jobs GROUP BY queue
UNION ALL SELECT 'L5b', CONCAT('failed:', queue), COUNT(*) FROM failed_jobs GROUP BY queue;
-- L6 : jetons de réinitialisation, comptes et dates seulement.
SELECT 'L6' AS mesure, COUNT(*) AS lignes, MIN(created_at) AS premier, MAX(created_at) AS dernier,
       SUM(created_at < NOW() - INTERVAL 60 MINUTE) AS expires
FROM password_reset_tokens;
-- Fin : avec L1, donne la durée de la mesure.
SELECT 'fin' AS mesure, NOW(6) AS maintenant;
