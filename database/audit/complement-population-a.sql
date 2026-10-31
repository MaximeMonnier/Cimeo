-- Complément de l'audit D1g (#292) : population A, les entreprises en procédure collective, lue
-- dans bodacc_announcements, companies, scan_histories et bodacc_sync_queue ; en lecture seule.
--
-- Quatre mesures, PA1 à PA4 ; chaque ligne commence par le nom de sa mesure. Aucune valeur de
-- texte des données ne sort : comptes, dates, identifiants. Fenêtre : 24 mois pleins de `date`
-- (date de parution de l'annonce), du 2024-10-01 inclus au 2026-10-01 exclu, comparés aux comptes
-- officiels du BODACC (`familleavis = "collective"`, lus par l'API publique, hors de cette requête).
-- « Famille » : 2e segment de `content` (comme PM3 de `complement-annonces.sql`), cherché en ASCII,
-- l'accent remplacé par `_` dans un LIKE : le résultat ne dépend pas du jeu de caractères du client.
-- « Entreprise au SIREN vide » : `companies.siren` vide ou NULL (comme PM1) ; « copie » : une de
-- ses annonces dont le même `external_id` est rangé chez une autre entreprise (comme AJ1) ;
-- « doublon » : 2e ligne et suivantes d'un même `(company_id, external_id)` (comme PM2).
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-population-a.sql > database/audit/complement-population-a-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-population-a.sql
--
-- Sans `-t` : colonnes séparées par des tabulations ; mysql met une ligne d'en-tête avant chaque
-- résultat.
--
-- Coût : PA1 et PA2 lisent toute la table `bodacc_announcements` (225 Mo en prod,
-- `mesures-prod-2026-10-20.txt`), PA1 avec une fonction de fenêtre et, pour les lignes de
-- l'entreprise au SIREN vide, une recherche par l'index `external_id`. PA3 lit `companies`, PA4
-- `scan_histories` et `bodacc_sync_queue` (moins de 100000 lignes). Durée sur dev : voir la
-- sortie de dev versée dans `database/audit/preuves/population-a.md`.
-- La lancer hors de 11:00-11:45 Paris (`bodacc:scan` écrit les annonces, les entreprises, la file
-- et l'historique) et hors du 1er du mois à 03:30 Paris (`companies:purge` supprime des
-- entreprises et, par cascade, leurs annonces). Une visite d'un SIREN absent, le widget de
-- recherche ou l'enrichissement vendeur peuvent aussi écrire une annonce à toute heure.

SET SESSION TRANSACTION READ ONLY;
SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- PA1 (Q7, Q8) Par mois de parution : annonces, procédures que lit l'app
-- (`is_collective_procedure = 1`), famille « Procédures collectives », écarts entre les deux, et
-- ce qui gonfle le compte (entreprise au SIREN vide, copies, doublons, entreprises supprimées).
SELECT 'PA1' AS mesure, mois,
       COUNT(*) AS lignes,
       SUM(coll) AS collectives,
       COUNT(DISTINCT IF(coll = 1, external_id, NULL)) AS collectives_external_id_distincts,
       SUM(fam) AS famille_pc,
       COUNT(DISTINCT IF(fam = 1, external_id, NULL)) AS famille_pc_external_id_distincts,
       SUM(fam = 1 AND category = 'other') AS famille_pc_other,
       SUM(fam = 1 AND coll = 0) AS famille_pc_non_collectives,
       SUM(coll = 1 AND fam = 0) AS collectives_hors_famille,
       SUM(coll = 1 AND vide = 1) AS collectives_siren_vide,
       SUM(coll = 1 AND vide = 1 AND copie = 1) AS collectives_siren_vide_copies,
       SUM(fam = 1 AND vide = 1) AS famille_pc_siren_vide,
       SUM(fam = 1 AND vide = 1 AND copie = 1) AS famille_pc_siren_vide_copies,
       SUM(coll = 1 AND rn > 1) AS collectives_doublons,
       SUM(fam = 1 AND rn > 1) AS famille_pc_doublons,
       SUM(coll = 1 AND supprimee = 1) AS collectives_entreprise_supprimee,
       COUNT(DISTINCT IF(coll = 1 AND vide = 0 AND supprimee = 0, company_id, NULL)) AS entreprises_collectives,
       SUM(external_id IS NULL) AS sans_external_id
FROM (
    SELECT DATE_FORMAT(a.date, '%Y-%m') AS mois, a.company_id, a.external_id, a.category,
           a.is_collective_procedure AS coll,
           (SUBSTRING_INDEX(SUBSTRING_INDEX(a.content, ' | ', 2), ' | ', -1) LIKE 'Proc_dures collectives') AS fam,
           (c.siren = '' OR c.siren IS NULL) AS vide,
           (c.deleted_at IS NOT NULL) AS supprimee,
           ((c.siren = '' OR c.siren IS NULL) AND EXISTS (
               SELECT 1 FROM bodacc_announcements b
               WHERE b.external_id = a.external_id AND b.company_id <> a.company_id
           )) AS copie,
           ROW_NUMBER() OVER (PARTITION BY a.company_id, a.external_id ORDER BY a.id) AS rn
    FROM bodacc_announcements a
    JOIN companies c ON c.id = a.company_id
    WHERE a.date >= '2024-10-01' AND a.date < '2026-10-01'
) t
GROUP BY mois
ORDER BY mois;

-- PA2 (Q5, Q7) Fraîcheur : dernière parution et dernière écriture, toutes annonces, procédures
-- que lit l'app, famille « Procédures collectives », et procédures hors entreprise au SIREN vide.
SELECT 'PA2' AS mesure,
       MAX(a.date) AS derniere_parution,
       MAX(IF(a.is_collective_procedure = 1, a.date, NULL)) AS derniere_parution_collective,
       MAX(IF(SUBSTRING_INDEX(SUBSTRING_INDEX(a.content, ' | ', 2), ' | ', -1) LIKE 'Proc_dures collectives', a.date, NULL)) AS derniere_parution_famille_pc,
       MAX(IF(a.is_collective_procedure = 1 AND c.siren <> '', a.date, NULL)) AS derniere_parution_collective_hors_siren_vide,
       MAX(a.created_at) AS derniere_ecriture,
       MAX(IF(a.is_collective_procedure = 1, a.created_at, NULL)) AS derniere_ecriture_collective,
       SUM(a.date > CURDATE()) AS parutions_futures,
       SUM(a.date IS NULL) AS sans_date,
       NOW() AS lu_le_utc
FROM bodacc_announcements a
JOIN companies c ON c.id = a.company_id;

-- PA3 (Q3, Q7) Cibles : entreprises à `is_target = 1`, hors lignes supprimées, et la date de la
-- dernière créée ; les supprimées à part.
SELECT 'PA3' AS mesure,
       SUM(is_target = 1 AND deleted_at IS NULL) AS cibles,
       MAX(IF(is_target = 1 AND deleted_at IS NULL, created_at, NULL)) AS derniere_cible_creee,
       SUM(is_target = 1 AND deleted_at IS NULL AND created_at >= '2024-10-01' AND created_at < '2026-10-01') AS cibles_creees_fenetre,
       SUM(is_target = 1 AND deleted_at IS NOT NULL) AS cibles_supprimees
FROM companies;

-- PA4 (Q5, Q8) Scan quotidien par mois de passage (`created_at` ; `started_at` est réécrit à
-- chaque mise à jour, R15) : passages, SIREN repérés, lignes de file, et passages selon le nombre
-- de mots-clés gardés en file (les cinq de `BodaccScanner::PROCEDURE_KEYWORDS`).
SELECT 'PA4' AS mesure, DATE_FORMAT(created_at, '%Y-%m') AS mois,
       COUNT(*) AS passages,
       SUM(sirens_detected) AS sirens_detectes,
       ROUND(AVG(sirens_detected)) AS sirens_detectes_moyenne,
       SUM(lignes_file) AS lignes_file,
       SUM(mots_cles = 0) AS passages_0_mot_cle,
       SUM(mots_cles = 1) AS passages_1_mot_cle,
       SUM(mots_cles = 2) AS passages_2_mots_cles,
       SUM(mots_cles = 3) AS passages_3_mots_cles,
       SUM(mots_cles = 4) AS passages_4_mots_cles,
       SUM(mots_cles = 5) AS passages_5_mots_cles,
       MIN(created_at) AS premier, MAX(created_at) AS dernier
FROM (
    SELECT h.id, h.created_at, h.sirens_detected,
           COUNT(q.id) AS lignes_file,
           COUNT(DISTINCT IF(q.keyword IN ('liquidation', 'redressement', 'sauvegarde', 'procédure collective', 'jugement'), q.keyword, NULL)) AS mots_cles
    FROM scan_histories h
    LEFT JOIN bodacc_sync_queue q ON q.scan_history_id = h.id
    WHERE h.created_at < '2026-10-01'
    GROUP BY h.id, h.created_at, h.sirens_detected
) s
GROUP BY mois
ORDER BY mois;
