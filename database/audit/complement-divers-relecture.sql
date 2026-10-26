-- Complément de l'audit des tables des sources externes et techniques (#291), demandé par la
-- relecture neutre du 2026-10-26 ; en lecture seule.
--
-- Quatre mesures. SM13 : identifiant InnoDB et date de chaque table de la base (un TRUNCATE donne
-- un nouvel identifiant), pour dire comment sirene_sieges et sirene_unites_stage ont été vidées.
-- PC1 à PC3 : passages de decp:import depuis le 2026-10-19 et lignes de public_contracts écrites
-- depuis le 2026-10-20. AN17a, AN17b : cinq premiers départements des annonces actives et codes de
-- la Corse bruts (2a, 2b). AN8b : réponses de l'Annuaire des entreprises par jour, du 2026-09-26 au
-- 2026-10-25, lues dans enrichment_logs (comptes par forme de message). Aucune valeur de texte des
-- données ne sort : noms de tables, identifiants, dates, codes département et comptes ; ni SIREN,
-- ni message d'erreur entier, ni donnée personnelle. Toutes les dates sont en UTC.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-divers-relecture.sql > database/audit/complement-divers-relecture-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-divers-relecture.sql
--
-- Sans `-t` : colonnes séparées par des tabulations ; mysql met une ligne d'en-tête avant chaque
-- résultat.
--
-- Coût : dictionnaire (SM13, PC3) ; cron_runs par son index de commande (PC1) ; public_contracts
-- (791306 lignes, 382 Mo en prod) lue une fois (PC2) ; listings (2 Mo) ; enrichment_logs par son
-- index created_at sur 30 jours (AN8b). Durée attendue : quelques secondes.
-- Créneau : hors du lundi de 07:30 à 11:30 Paris (decp:import écrit public_contracts et
-- cron_runs), hors de 07:00 à 08:30 Paris et du dimanche 09:00 (écrivains de listings), hors de
-- 00:45 à 01:45 Paris (vendeur:rebuild-potentiels recrée une table), et avant le dimanche
-- 2026-11-01 04:30 Paris (logs:purge efface les journaux de plus de 30 jours que lit AN8b).

SET SESSION TRANSACTION READ ONLY;
SET SESSION information_schema_stats_expiry = 0;
SET SESSION max_execution_time = 300000;
SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- SM13. Identifiant InnoDB, espace et date de création de chaque table (sirene_sieges et
-- sirene_unites_stage Q8 ; jobs, failed_jobs, csv_imports Q1).
SELECT 'SM13' mesure, i.TABLE_NAME, t.TABLE_ID, t.SPACE, i.CREATE_TIME
FROM information_schema.INNODB_TABLES t
JOIN information_schema.TABLES i ON t.NAME = CONCAT(i.TABLE_SCHEMA, '/', i.TABLE_NAME)
WHERE i.TABLE_SCHEMA = DATABASE()
ORDER BY t.TABLE_ID;

-- PC1. Passages de decp:import depuis le 2026-10-19 (public_contracts Q8 (5)).
SELECT 'PC1' mesure, ran_at, status, runtime_ms
FROM cron_runs
WHERE command = 'decp:import' AND ran_at >= '2026-10-19'
ORDER BY ran_at;

-- PC2. Lignes de public_contracts mises à jour depuis le 2026-10-20, par jour de création et de
-- mise à jour (public_contracts Q8 (1), (2)).
SELECT 'PC2' mesure, DATE(created_at) jour_creation, DATE(updated_at) jour_maj, COUNT(*) lignes,
       MIN(id) id_min, MAX(id) id_max
FROM public_contracts
WHERE updated_at >= '2026-10-20'
GROUP BY jour_creation, jour_maj
ORDER BY jour_creation, jour_maj;

-- PC3. Compteur de public_contracts.
SELECT 'PC3' mesure, auto_increment
FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name = 'public_contracts';

-- AN17a. Cinq premiers départements des annonces actives (listings Q8 (5), Analyse).
SELECT 'AN17a' AS mesure, departement, COUNT(*) AS actives
FROM listings
WHERE is_active = 1 AND departement IS NOT NULL AND departement != ''
GROUP BY departement
ORDER BY actives DESC, departement
LIMIT 5;

-- AN17b. Codes de la Corse bruts parmi les annonces actives.
SELECT 'AN17b' AS mesure, LOWER(departement) AS corse_brute, COUNT(*) AS actives,
       SUM(commune IS NULL OR commune = '') AS sans_commune
FROM listings
WHERE is_active = 1 AND LOWER(departement) IN ('2a', '2b')
GROUP BY corse_brute
ORDER BY corse_brute;

-- AN8b. Réponses de l'Annuaire des entreprises par jour, du 2026-09-26 au 2026-10-25 (ma_news et
-- listings Q8 : la recherche des SIREN est-elle refusée les jours où elle ne trouve rien ?).
SELECT 'AN8b' AS mesure, DATE(created_at) AS jour, COUNT(*) AS journaux, SUM(status = 'success') AS succes,
  SUM(error_message LIKE 'API error: 429%') AS refus_429, SUM(error_message LIKE 'API error: 403%') AS refus_403,
  SUM(error_message LIKE 'API error: 5%') AS erreurs_5xx,
  SUM(error_message LIKE '%timed out%' OR error_message LIKE '%cURL error 28%') AS delai_depasse,
  SUM(error_message LIKE 'No results found%') AS sans_resultat,
  SUM(status <> 'success' AND COALESCE(error_message, '') NOT LIKE 'API error:%' AND COALESCE(error_message, '') NOT LIKE 'No results found%'
      AND COALESCE(error_message, '') NOT LIKE '%timed out%' AND COALESCE(error_message, '') NOT LIKE '%cURL error 28%') AS autres_echecs,
  MIN(TIME(created_at)) AS premier, MAX(TIME(created_at)) AS dernier
FROM enrichment_logs
WHERE source_type = 'annuaire' AND created_at >= '2026-09-26' AND created_at < '2026-10-26'
GROUP BY jour
ORDER BY jour;
