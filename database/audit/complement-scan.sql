-- Complément de l'audit des tables du scan BODACC (#288) : bodacc_scan_jobs, bodacc_sync_queue,
-- scan_histories, rcs_changes_2025 ; en lecture seule.
--
-- Neuf mesures, chacune un résultat, numérotées comme dans la fusion (M1 à M9). Aucune valeur de
-- texte ne sort : comptes, identifiants, dates, et codes numériques pour les ENUM et les
-- mots-clés (légende en commentaire de chaque mesure).
-- « Restauration » : la base de dev a été restaurée le 2026-08-17 à 15:00 UTC ; les lignes
-- antérieures sont supposées communes à la dev et à la prod, M9 le vérifie.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-scan.sql > database/audit/complement-scan-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-scan.sql
--
-- Sans `-t` : colonnes séparées par des tabulations ; mysql met une ligne d'en-tête avant chaque
-- résultat.
--
-- Coût : les quatre tables pèsent moins de 18 Mo en prod (15, 96278, 265 et 0 lignes,
-- `mesures-prod-2026-10-20.txt`) ; aucune requête ne lit `bodacc_scan`. Chaque mesure lit sa table
-- entière en moins d'une seconde. La lancer hors de 11:00-11:45 Paris (`bodacc:scan` écrit la
-- file et l'historique) et de 21:00-21:20 Paris (`bodacc:scan-year` écrit les jobs), pour que les
-- comptes ne bougent pas pendant la mesure.

SET SESSION TRANSACTION READ ONLY;
SET SESSION information_schema_stats_expiry = 0;
SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- M1. Défaut réel de scan_histories.started_at (scan_histories Q1 ; 1 = oui).
SELECT
    (column_default = 'CURRENT_TIMESTAMP') AS defaut_courant,
    (extra LIKE '%on update CURRENT_TIMESTAMP%') AS reecrit_a_chaque_update,
    (is_nullable = 'NO') AS non_nul
FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'scan_histories' AND column_name = 'started_at';

-- M2. Effet du défaut : started_at égal à updated_at, écart au début (scan_histories Q8).
SELECT
    (created_at < '2026-08-17 15:00:00') AS avant_restauration,
    COUNT(*) AS lignes,
    SUM(started_at = updated_at) AS debut_egal_maj,
    SUM(TIMESTAMPDIFF(SECOND, created_at, started_at) > 60) AS debut_apres_1_min,
    MAX(TIMESTAMPDIFF(MINUTE, created_at, started_at)) AS ecart_max_min
FROM scan_histories
GROUP BY avant_restauration
ORDER BY avant_restauration DESC;

-- M3. Passages par mois : régularité, statuts, passages sans fin, SIREN détectés
-- (scan_histories Q5, Q7, Q8 ; bodacc_sync_queue Q8).
SELECT
    DATE_FORMAT(created_at, '%Y-%m') AS mois,
    COUNT(*) AS passages,
    COUNT(DISTINCT DATE(created_at)) AS jours,
    SUM(completed_at IS NULL) AS sans_fin,
    SUM(status = 'success') AS succes,
    SUM(status = 'partial') AS partiel,
    SUM(status = 'failed') AS echec,
    SUM(sirens_detected = 0) AS zero_siren,
    ROUND(AVG(IF(days_scanned = 7, sirens_detected, NULL))) AS siren_moyen_7j,
    SUM(duration = 0) AS duree_nulle
FROM scan_histories
GROUP BY mois
ORDER BY mois;

-- M4. Les jobs ligne par ligne (bodacc_scan_jobs Q7, Q8, Q9).
-- type_num : 1 bodacc_a, 2 bodacc_b_modif, 3 bodacc_b_rad, 0 autre valeur.
-- statut_num (rang dans l'ENUM) : 1 pending, 2 running, 3 done, 4 failed, 0 valeur vide.
SELECT
    id,
    scan_year,
    FIELD(type_annonce, 'bodacc_a', 'bodacc_b_modif', 'bodacc_b_rad') AS type_num,
    status + 0 AS statut_num,
    last_page_processed,
    total_records_found,
    total_pages,
    started_at,
    completed_at,
    (error_message IS NOT NULL AND error_message <> '') AS a_erreur,
    created_at,
    updated_at
FROM bodacc_scan_jobs
ORDER BY id;

-- M5. File : statuts, tentatives, erreurs (bodacc_sync_queue Q5, Q8).
SELECT
    COUNT(*) AS lignes,
    SUM(status = 'pending') AS en_attente,
    SUM(status = 'processed') AS traitees,
    SUM(status = 'failed') AS en_echec,
    SUM(error_message IS NOT NULL AND error_message <> '') AS avec_erreur,
    MIN(attempts) AS tentatives_min,
    MAX(attempts) AS tentatives_max
FROM bodacc_sync_queue;

-- M6. File : identifiants consommés sans ligne, avant et après la restauration de la dev
-- (bodacc_sync_queue Q8), et compteurs des tables (rcs_changes_2025 Q1, Q8).
SELECT
    (created_at < '2026-08-17 15:00:00') AS avant_restauration,
    MIN(id) AS id_min,
    MAX(id) AS id_max,
    COUNT(*) AS lignes,
    MAX(id) - MIN(id) + 1 - COUNT(*) AS ids_sans_ligne,
    COUNT(DISTINCT scan_history_id) AS scans
FROM bodacc_sync_queue
GROUP BY avant_restauration
ORDER BY avant_restauration DESC;

SELECT
    SUM(IF(table_name = 'bodacc_sync_queue', auto_increment, 0)) AS compteur_file,
    SUM(IF(table_name = 'scan_histories', auto_increment, 0)) AS compteur_historique,
    SUM(IF(table_name = 'bodacc_scan_jobs', auto_increment, 0)) AS compteur_jobs,
    SUM(IF(table_name = 'rcs_changes_2025', auto_increment, 0)) AS compteur_rcs,
    SUM(IF(table_name = 'csv_imports', auto_increment, 0)) AS compteur_csv_imports
FROM information_schema.tables
WHERE table_schema = DATABASE()
  AND table_name IN ('bodacc_sync_queue', 'scan_histories', 'bodacc_scan_jobs', 'rcs_changes_2025', 'csv_imports');

-- M7. File : mots-clés retenus, sur toute la table (bodacc_sync_queue Q8).
SELECT
    SUM(keyword = 'liquidation') AS l_liquidation,
    COUNT(DISTINCT IF(keyword = 'liquidation', scan_history_id, NULL)) AS s_liquidation,
    SUM(keyword = 'redressement') AS l_redressement,
    COUNT(DISTINCT IF(keyword = 'redressement', scan_history_id, NULL)) AS s_redressement,
    SUM(keyword = 'sauvegarde') AS l_sauvegarde,
    COUNT(DISTINCT IF(keyword = 'sauvegarde', scan_history_id, NULL)) AS s_sauvegarde,
    SUM(keyword = 'procédure collective') AS l_procedure_collective,
    COUNT(DISTINCT IF(keyword = 'procédure collective', scan_history_id, NULL)) AS s_procedure_collective,
    SUM(keyword = 'jugement') AS l_jugement,
    COUNT(DISTINCT IF(keyword = 'jugement', scan_history_id, NULL)) AS s_jugement,
    SUM(keyword IS NULL OR keyword NOT IN ('liquidation', 'redressement', 'sauvegarde', 'procédure collective', 'jugement')) AS l_autre
FROM bodacc_sync_queue;

-- M8. File : par scan postérieur à la restauration, lignes et mots-clés retenus, et SIREN
-- détectés (bodacc_sync_queue Q8, scan_histories Q5 et Q8). Une ligne par scan (64 en prod le 2026-10-20).
SELECT
    h.id AS scan,
    DATE(h.created_at) AS jour,
    h.sirens_detected,
    h.errors,
    h.status + 0 AS statut_num,  -- 1 success, 2 partial, 3 failed
    COUNT(q.id) AS lignes_file,
    SUM(q.keyword = 'liquidation') AS liquidation,
    SUM(q.keyword = 'redressement') AS redressement,
    SUM(q.keyword = 'sauvegarde') AS sauvegarde,
    SUM(q.keyword = 'procédure collective') AS procedure_collective,
    SUM(q.keyword = 'jugement') AS jugement
FROM scan_histories h
LEFT JOIN bodacc_sync_queue q ON q.scan_history_id = h.id
WHERE h.created_at >= '2026-08-17 15:00:00'
GROUP BY h.id, jour, h.sirens_detected, h.errors, statut_num
ORDER BY h.id;

-- M9. Empreinte des lignes antérieures à la restauration de la dev, à comparer aux valeurs de
-- dev (bodacc_scan_jobs, bodacc_sync_queue et scan_histories Q7 : « lignes communes »).
SELECT
    COUNT(*) AS lignes,
    SUM(id) AS somme_id,
    SUM(sirens_detected) AS somme_siren,
    SUM(companies_synced) AS somme_synchro,
    SUM(UNIX_TIMESTAMP(created_at)) AS somme_creation,
    SUM(UNIX_TIMESTAMP(started_at)) AS somme_debut,
    SUM(completed_at IS NULL) AS sans_fin
FROM scan_histories
WHERE created_at < '2026-08-17 15:00:00';

SELECT
    COUNT(*) AS lignes,
    SUM(id) AS somme_id,
    SUM(CAST(siren AS UNSIGNED)) AS somme_siren,
    SUM(status = 'failed') AS en_echec,
    SUM(UNIX_TIMESTAMP(created_at)) AS somme_creation,
    SUM(UNIX_TIMESTAMP(processed_at)) AS somme_traitement
FROM bodacc_sync_queue
WHERE created_at < '2026-08-17 15:00:00';

SELECT
    COUNT(*) AS lignes,
    SUM(id) AS somme_id,
    SUM(COALESCE(total_records_found, 0)) AS somme_totaux,
    SUM(last_page_processed) AS somme_reprise,
    SUM(UNIX_TIMESTAMP(created_at)) AS somme_creation,
    SUM(UNIX_TIMESTAMP(started_at)) AS somme_debut,
    SUM(UNIX_TIMESTAMP(updated_at)) AS somme_maj
FROM bodacc_scan_jobs
WHERE created_at < '2026-08-17 15:00:00';
