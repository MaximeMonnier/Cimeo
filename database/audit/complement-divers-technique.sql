-- Complément de l'audit des tables techniques (#291) : cron_runs, users, cache ; en lecture seule.
-- Mesures TS1 à TS3 (schéma, taille), TR1 à TR5 (cron_runs), TU1 (users), TC1 à TC3 (cache).
-- Aucune donnée personnelle ni texte libre : comptes, identifiants, dates, noms de commande,
-- sortes de clé. Aucune clé de cache entière qui contienne une adresse ou une IP, aucune valeur
-- du cache, aucun hachage de mot de passe (TU1 ne compte que le préfixe d'algorithme).
-- Une seule photo : toutes les lectures de tables se font dans une transaction en lecture seule
-- à instantané cohérent ; seules TS1 à TS3 (information_schema) n'en dépendent pas.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-divers-technique.sql > database/audit/complement-divers-technique-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-divers-technique.sql
--
-- Sans `-t` : colonnes séparées par des tabulations ; mysql met une ligne d'en-tête avant chaque
-- résultat.
--
-- Coût : cron_runs (79599 lignes, 10.55 Mo, `mesures-prod-2026-10-20.txt`) lue plusieurs fois,
-- users (1 ligne) une fois, cache (9083 lignes, 122159104 octets sur disque le 2026-10-25,
-- `complement-divers-prod.txt`) lue entièrement trois fois (TC1, TC2, TC2b), et
-- information_schema. Sur dev (cache de 1 Go) : 36 à 99 s ; en prod, quelques secondes.
-- Créneau : un jour sans déploiement, de 14:06 à 14:29 Paris : seuls y écrivent admin:warm-status
-- (une ligne de cron_runs, une du cache) et, à leur fin, enrich:annuaire (12:00) et
-- enrich:legifrance (14:00), sans cache. Hors de ce créneau écrivent ces tables : les
-- réchauffages des minutes :00 et :30, cessions:warm-analyse (11:45), cessions:warm-marche
-- (11:50), bodacc:scan (11:00), bodacc:reenrich-cession-naf (16:00), bodacc:scan-year (21:00),
-- bodacc:enrich-sirene (23:30, 02:00, 03:00), bodacc:enrich-inpi (05:00), les scores et
-- valorisations (00:00 à 01:00), et la fin de chaque tâche pour cron_runs (`bootstrap/app.php`).
-- La lancer avant le prochain déploiement : `deploy.sh` vide tout le cache, que TC2 et TC2b lisent.
SET SESSION max_execution_time = 300000;
SET SESSION TRANSACTION READ ONLY;
SET SESSION information_schema_stats_expiry = 0;
SET NAMES utf8mb4;
SET time_zone = '+00:00';
START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY;

SELECT 'debut' AS repere, NOW(6) AS heure_utc;

-- TS1 — colonnes des trois tables.
SELECT 'TS1' AS mesure, table_name,
       GROUP_CONCAT(CONCAT(column_name, ' ', column_type, IF(is_nullable = 'NO', ' NN', ''),
                           IF(column_default IS NOT NULL, CONCAT(' def=', column_default), ''))
                    ORDER BY ordinal_position SEPARATOR ' | ') AS colonnes
FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name IN ('cron_runs', 'users', 'cache')
GROUP BY table_name ORDER BY table_name;

-- TS2 — index des trois tables.
SELECT 'TS2' AS mesure, table_name, index_name, non_unique,
       GROUP_CONCAT(column_name ORDER BY seq_in_index) AS colonnes
FROM information_schema.statistics
WHERE table_schema = DATABASE() AND table_name IN ('cron_runs', 'users', 'cache')
GROUP BY table_name, index_name, non_unique ORDER BY table_name, index_name;

-- TR1 — cron_runs : volume, identifiants manquants, lignes modifiées, lignes des dernières 24 h,
-- et somme de contrôle des ids 1 à 43515 (copie restaurée en dev le 2026-08-17).
SELECT 'TR1' AS mesure, COUNT(*) AS lignes, MIN(id) AS id_min, MAX(id) AS id_max,
       MAX(id) - MIN(id) + 1 - COUNT(*) AS ids_manquants, SUM(updated_at <> created_at) AS lignes_modifiees,
       SUM(ran_at >= NOW() - INTERVAL 1 DAY) AS lignes_24h, MIN(ran_at) AS premiere, MAX(ran_at) AS derniere,
       SUM(id <= 43515) AS lignes_ids_copie,
       SUM(IF(id <= 43515, CRC32(CONCAT_WS('|', id, command, status, IFNULL(runtime_ms, 'NULL'), ran_at)), 0)) AS somme_controle_copie
FROM cron_runs;

-- TR1b — lignes autour de la coupure de la copie (l'id 43516 manque en dev).
SELECT 'TR1b' AS mesure, id, command, status, runtime_ms, ran_at
FROM cron_runs WHERE id BETWEEN 43514 AND 43518 ORDER BY id;

-- TR2 — passages par commande et statut depuis la copie (après le 2026-08-17 14:40:07 UTC).
SELECT 'TR2' AS mesure, command, status, COUNT(*) AS passages, SUM(runtime_ms IS NOT NULL) AS avec_duree,
       COUNT(DISTINCT DATE(ran_at)) AS jours, MIN(ran_at) AS premier, MAX(ran_at) AS dernier
FROM cron_runs WHERE ran_at > '2026-08-17 14:40:07'
GROUP BY command, status ORDER BY command, status;

-- TR3 — tâches homonymes, par heure de fin (UTC), depuis la copie.
SELECT 'TR3' AS mesure, command, HOUR(ran_at) AS heure_fin_utc, COUNT(*) AS passages,
       SUM(status = 'failed') AS echecs, MIN(ran_at) AS premier, MAX(ran_at) AS dernier
FROM cron_runs
WHERE command IN ('bodacc:enrich-sirene', 'vendeur:calculate-scores', 'enrich:annuaire') AND ran_at > '2026-08-17 14:40:07'
GROUP BY command, heure_fin_utc ORDER BY command, heure_fin_utc;

-- TR4 — passages manquants de admin:warm-status (toutes les 4 min) depuis la copie : écarts de
-- plus de 300 s, à comparer aux repères de déploiement (tags deploy-* et v0.N.0).
WITH t AS (SELECT ran_at, LAG(ran_at) OVER (ORDER BY ran_at) AS precedent
           FROM cron_runs WHERE command = 'admin:warm-status' AND ran_at > '2026-08-17 14:00:00')
SELECT 'TR4' AS mesure, precedent, ran_at, TIMESTAMPDIFF(SECOND, precedent, ran_at) AS ecart_s,
       ROUND(TIMESTAMPDIFF(SECOND, precedent, ran_at) / 240) - 1 AS passages_manquants
FROM t WHERE TIMESTAMPDIFF(SECOND, precedent, ran_at) > 300 ORDER BY ran_at;

-- TR5 — rejeu du récapitulatif des 35 derniers soirs (fenêtre de 24 h close à 20:00 Paris :
-- 18:00 UTC jusqu'au 2026-10-24, 19:00 UTC ensuite). Le filtre « échue dans les 24 h » du
-- récapitulatif n'est pas rejoué : une tâche hebdomadaire compte normalement 30 soirs sur 35
-- sans ligne, une mensuelle 34.
WITH RECURSIVE j AS (SELECT CURDATE() - INTERVAL 35 DAY AS jour
                     UNION ALL SELECT jour + INTERVAL 1 DAY FROM j WHERE jour < CURDATE() - INTERVAL 1 DAY),
f AS (SELECT TIMESTAMP(jour, IF(jour < '2026-10-25', '18:00:00', '19:00:00')) AS fin FROM j),
c AS (SELECT DISTINCT command FROM cron_runs WHERE ran_at >= CURDATE() - INTERVAL 36 DAY AND command <> 'monitor:cron-digest')
SELECT 'TR5' AS mesure, c.command, COUNT(*) AS soirs,
       SUM(NOT EXISTS (SELECT 1 FROM cron_runs r WHERE r.command = c.command
                       AND r.ran_at > f.fin - INTERVAL 1 DAY AND r.ran_at <= f.fin)) AS soirs_sans_ligne,
       SUM(EXISTS (SELECT 1 FROM cron_runs r WHERE r.command = c.command AND r.status = 'failed'
                   AND r.ran_at > f.fin - INTERVAL 1 DAY AND r.ran_at <= f.fin)) AS soirs_avec_echec,
       MIN(f.fin) AS premier_soir, MAX(f.fin) AS dernier_soir
FROM f CROSS JOIN c GROUP BY c.command ORDER BY soirs_sans_ligne DESC, soirs_avec_echec DESC, c.command;

-- TU1 — comptes : aucune adresse, aucun nom, aucun hachage (le compte du préfixe bcrypt de coût
-- 12 seulement). Le compteur de la table est en TS3.
SELECT 'TU1' AS mesure, COUNT(*) AS comptes, MIN(id) AS id_min, MAX(id) AS id_max,
       SUM(password LIKE '$2y$12$%') AS bcrypt_cout_12, COUNT(email_verified_at) AS adresses_verifiees,
       COUNT(two_factor_secret) AS secrets_2fa, COUNT(two_factor_confirmed_at) AS confirmes_2fa,
       COUNT(remember_token) AS jetons_souvenir, MIN(created_at) AS cree_min, MAX(created_at) AS cree_max,
       MAX(updated_at) AS modifie_max, SUM(updated_at > created_at) AS comptes_modifies
FROM users;

-- TC1 — cache par sorte de clé, préfixe de prod retiré ; aucune clé ni valeur ne sort.
SELECT 'TC1' AS mesure,
       CASE WHEN k LIKE '%@%' OR k LIKE '%|%' THEN 'limiteur_connexion'
            WHEN k REGEXP '^[0-9a-f]{32}(:timer)?$' THEN 'limiteur_nomme_md5'
            WHEN k REGEXP '^[0-9a-f]{40}(:timer)?$' THEN 'limiteur_route_sha1'
            WHEN k LIKE '%:timer' OR k REGEXP '^(lookup|enrich_)' THEN 'limiteur_autre'
            WHEN k REGEXP '^[0-9a-f]{64}$' AND LOCATE('uniteLegale', value) > 0 THEN 'saloon_insee'
            WHEN k REGEXP '^[0-9a-f]{64}$' AND LOCATE('"nhits"', value) > 0 THEN 'saloon_bodacc'
            WHEN k REGEXP '^[0-9a-f]{64}$' THEN 'saloon_autre'
            ELSE 'cle_nommee' END AS sorte,
       COUNT(*) AS lignes, SUM(LENGTH(value)) AS octets, SUM(expiration < UNIX_TIMESTAMP()) AS expirees,
       SUM(LOCATE('"categorieJuridiqueUniteLegale":"1000"', value) > 0) AS entrepreneurs_individuels,
       FROM_UNIXTIME(MIN(expiration)) AS expiration_min, FROM_UNIXTIME(MAX(expiration)) AS expiration_max
FROM (SELECT IF(`key` LIKE 'laravel-cache-%', SUBSTRING(`key`, 15), `key`) AS k, value, expiration FROM cache) AS c
GROUP BY sorte ORDER BY octets DESC;

-- TC2 — réponses Saloon par jour d'écriture (expiration − 86400 s) : date du dernier vidage et
-- croissance par jour.
SELECT 'TC2' AS mesure, DATE(FROM_UNIXTIME(expiration - 86400)) AS jour_ecriture, COUNT(*) AS reponses,
       SUM(LENGTH(value)) AS octets, SUM(LOCATE('uniteLegale', value) > 0) AS insee,
       SUM(LOCATE('"nhits"', value) > 0) AS bodacc, SUM(expiration < UNIX_TIMESTAMP()) AS expirees,
       MIN(FROM_UNIXTIME(expiration - 86400)) AS premiere, MAX(FROM_UNIXTIME(expiration - 86400)) AS derniere
FROM cache WHERE IF(`key` LIKE 'laravel-cache-%', SUBSTRING(`key`, 15), `key`) REGEXP '^[0-9a-f]{64}$'
GROUP BY jour_ecriture ORDER BY jour_ecriture;

-- TC2b — réponses Saloon écrites le 2026-10-25 de 10:00 à 10:59 UTC, par minute : la mesure de
-- cache du matin (complement-divers-prod.txt, 10:36 UTC) a-t-elle tourné pendant une écriture ?
SELECT 'TC2b' AS mesure, DATE_FORMAT(FROM_UNIXTIME(expiration - 86400), '%H:%i') AS minute_ecriture_utc,
       COUNT(*) AS reponses, SUM(LOCATE('uniteLegale', value) > 0) AS insee, SUM(LOCATE('"nhits"', value) > 0) AS bodacc
FROM cache WHERE IF(`key` LIKE 'laravel-cache-%', SUBSTRING(`key`, 15), `key`) REGEXP '^[0-9a-f]{64}$'
  AND expiration - 86400 >= UNIX_TIMESTAMP('2026-10-25 10:00:00') AND expiration - 86400 < UNIX_TIMESTAMP('2026-10-25 11:00:00')
GROUP BY minute_ecriture_utc ORDER BY minute_ecriture_utc;

-- TC3 — top acquéreurs de la Synthèse marché : taille de la valeur par année (clé sans donnée
-- personnelle ; la valeur ne sort pas, seulement sa taille et si c'est un tableau vide).
SELECT 'TC3' AS mesure, REPLACE(`key`, 'laravel-cache-', '') AS cle, LENGTH(value) AS octets,
       value = 'a:0:{}' AS tableau_vide, FROM_UNIXTIME(expiration) AS expiration,
       FROM_UNIXTIME(expiration - 3600) AS ecrite
FROM cache
WHERE `key` LIKE 'laravel-cache-module_cessions_top_acquereurs_volume%' OR `key` LIKE 'module_cessions_top_acquereurs_volume%'
ORDER BY `key`;

-- TS3 — taille, place libre, compteur et création des trois tables. En dernier : le compteur ne
-- se lit qu'une fois la table ouverte depuis le démarrage du serveur (rcs_changes_2025.md).
SELECT 'TS3' AS mesure, table_name, table_rows, data_length, index_length, data_free, auto_increment, create_time
FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name IN ('cron_runs', 'users', 'cache') ORDER BY table_name;

SELECT 'fin' AS repere, NOW(6) AS heure_utc;
COMMIT;
