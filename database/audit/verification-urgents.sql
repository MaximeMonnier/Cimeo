-- Vérification des défauts urgents de l'audit D1c (#288), en lecture seule.
--
-- Cinq mesures, chacune précédée de son nom (V1 à V5). Aucune valeur de texte des données ne
-- sort, sauf le nom de l'entreprise au SIREN vide (V2).
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/verification-urgents.sql > database/audit/verification-urgents-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/verification-urgents.sql
--
-- Coût : V3 lit les lignes 2026 de bodacc_scan (environ 400000 en prod, une dizaine de
-- secondes) ; le reste lit de petites tables. Hors 21:00-21:30 Paris (`bodacc:scan-year`).

SET SESSION TRANSACTION READ ONLY;

-- V1. Scan quotidien : mots-clés gardés par passage (5 attendus).
SELECT 'V1' AS mesure, scan_history_id, COUNT(*) AS siren, COUNT(DISTINCT keyword) AS mots_cles
FROM bodacc_sync_queue GROUP BY scan_history_id ORDER BY scan_history_id DESC LIMIT 10;

-- V2. Entreprise au SIREN vide et ses annonces.
SELECT 'V2' AS mesure, c.id, c.siren, c.name, COUNT(*) AS annonces
FROM companies c JOIN bodacc_announcements a ON a.company_id = c.id
WHERE c.siren = '' OR c.siren IS NULL GROUP BY c.id, c.siren, c.name;

-- V3. Lignes 2026 enrichies puis vidées par le scan.
SELECT 'V3' AS mesure, COUNT(*) AS lignes_2026,
       SUM(enriched_at IS NOT NULL AND forme_juridique IS NULL) AS enrichies_puis_videes
FROM bodacc_scan WHERE scan_year = 2026;

-- V4. Reconstruction des vendeurs : dernières nuits (UTC) et date de la table.
SELECT 'V4' AS mesure, ran_at, status FROM cron_runs
WHERE command = 'vendeur:rebuild-potentiels' ORDER BY ran_at DESC LIMIT 5;
SELECT 'V4b' AS mesure, MAX(rebuilt_at) AS reconstruite_le, COUNT(*) AS vendeurs FROM vendeur_potentiels;

-- V5. Raisons de difficulté : journaux des 7 derniers jours.
SELECT 'V5' AS mesure, status, COUNT(*) AS journaux, MIN(created_at) AS premier, MAX(created_at) AS dernier
FROM enrichment_logs WHERE source_type = 'legifrance' AND created_at >= NOW() - INTERVAL 7 DAY
GROUP BY status;
