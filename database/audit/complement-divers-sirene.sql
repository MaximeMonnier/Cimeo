-- Complément de l'audit des tables SIRENE et des marchés publics (#291, D1f) : mesures SM1 à
-- SM12, en lecture seule. Ne sortent que des comptes, des identifiants numériques, des dates, des
-- codes (familles, départements, statuts) et des noms de tables, d'index et de migrations : ni
-- raison sociale, ni objet de marché, ni identifiant de marché, ni donnée personnelle.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-divers-sirene.sql > database/audit/complement-divers-sirene-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-divers-sirene.sql
--
-- Sans `-t` : colonnes séparées par des tabulations ; mysql met une ligne d'en-tête avant chaque
-- résultat. Chaque requête est bornée à 5 min (max_execution_time) : un dépassement l'arrête en
-- erreur, et mysql s'arrête avec elle. Heures en UTC (time_zone).
--
-- Coût : une seule lecture entière de sirene_entreprises (SM5 ; 4318205 lignes, 2246.77 Mo en
-- prod, `mesures-prod-2026-10-20.txt`), une recherche par l'index unique `siren` de
-- sirene_entreprises pour chaque entreprise non retirée de companies (SM6), quatre lectures de
-- public_contracts (791306 lignes, 382.00 Mo), dont deux par l'index unique `uid` (SM9, SM10),
-- deux jointures par SIREN avec companies (411143 lignes, 260.28 Mo), et de petites lectures de
-- cron_runs (10.55 Mo), migrations et du dictionnaire.
--
-- Créneau : hors du lundi de 07:30 à 11:30 Paris (decp:import écrit public_contracts, verrou de
-- 4 h), hors de 00:00 à 01:30 Paris (scoring:calculate, vendeur:*, valuation:calculate, qui lit
-- public_contracts), hors du 1er du mois à 03:30 Paris (companies:purge) et hors déploiement.
-- Aucune tâche n'écrit les trois tables SIRENE. companies est écrite par de nombreux chemins
-- (database/audit/preuves/companies.md, Q3), dont enrich:geocode (04:00), listings:scrape (07:00),
-- listings:resolve-sirens (08:00) et companies:purge (le 1er à 03:30 Paris) : SM6, SM10 et SM12
-- sont des photos à l'heure de la mesure.

SET SESSION TRANSACTION READ ONLY;
SET SESSION max_execution_time = 300000;
SET SESSION information_schema_stats_expiry = 0;
SET time_zone = '+00:00';
SET NAMES utf8mb4;

SELECT 'DEBUT' mesure, NOW(6) heure;

-- SM1 : bornes des identifiants et comptes. Ouvre aussi les quatre tables, sans quoi le compteur
-- AUTO_INCREMENT de SM2 peut valoir NULL (table non ouverte depuis le démarrage du serveur).
SELECT 'SM1' mesure, 'sirene_entreprises' t, MIN(id) id_min, MAX(id) id_max, COUNT(*) lignes FROM sirene_entreprises
UNION ALL SELECT 'SM1', 'public_contracts', MIN(id), MAX(id), COUNT(*) FROM public_contracts
UNION ALL SELECT 'SM1', 'sirene_sieges', NULL, NULL, COUNT(*) FROM sirene_sieges
UNION ALL SELECT 'SM1', 'sirene_unites_stage', NULL, NULL, COUNT(*) FROM sirene_unites_stage;

-- SM2 : date de création (dernière opération de structure), compteur, taille et date des
-- statistiques InnoDB des quatre tables ; SM2b : démarrage du serveur.
SELECT 'SM2' mesure, t.table_name, t.create_time, t.auto_increment, ROUND((t.data_length + t.index_length) / 1048576, 2) mo, s.last_update stats_maj, s.n_rows stats_lignes
FROM information_schema.tables t
LEFT JOIN mysql.innodb_table_stats s ON s.database_name = t.table_schema AND s.table_name = t.table_name
WHERE t.table_schema = DATABASE() AND t.table_name IN ('sirene_entreprises', 'sirene_sieges', 'sirene_unites_stage', 'public_contracts')
ORDER BY t.table_name;
SELECT 'SM2b' mesure, NOW() maintenant, DATE_SUB(NOW(), INTERVAL (SELECT VARIABLE_VALUE FROM performance_schema.global_status WHERE VARIABLE_NAME = 'Uptime') SECOND) serveur_demarre;

-- SM3 : empreinte des colonnes (nom, type, nullabilité, défaut, collation) et liste des index
-- (`!` = unique), à comparer à la dev.
SELECT 'SM3a' mesure, table_name, COUNT(*) colonnes,
  CRC32(GROUP_CONCAT(CONCAT_WS(':', column_name, column_type, is_nullable, IFNULL(column_default, '-'), IFNULL(collation_name, '-')) ORDER BY ordinal_position SEPARATOR '|')) empreinte
FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name IN ('sirene_entreprises', 'sirene_sieges', 'sirene_unites_stage', 'public_contracts')
GROUP BY table_name ORDER BY table_name;
SELECT 'SM3b' mesure, table_name, GROUP_CONCAT(CONCAT(index_name, IF(non_unique = 0, '!', ''), '(', cols, ')') ORDER BY index_name SEPARATOR ' ') index_presents
FROM (SELECT table_name, index_name, non_unique, GROUP_CONCAT(column_name ORDER BY seq_in_index) cols
      FROM information_schema.statistics
      WHERE table_schema = DATABASE() AND table_name IN ('sirene_entreprises', 'sirene_sieges', 'sirene_unites_stage', 'public_contracts')
      GROUP BY table_name, index_name, non_unique) i
GROUP BY table_name ORDER BY table_name;

-- SM4 : lots des migrations qui créent ou réécrivent ces tables.
SELECT 'SM4' mesure, id, migration, batch FROM migrations
WHERE migration LIKE '2026\_05\_21\_000001%' OR migration LIKE '2026\_08\_14\_00000%' OR migration LIKE '2026\_08\_17\_00000%'
ORDER BY id;

-- SM5 : contenu de sirene_entreprises en une seule lecture : une ligne par famille exacte (casse
-- comprise), puis la ligne TOTAL.
SELECT 'SM5' mesure, IFNULL(f, 'TOTAL') famille_exacte, lignes, id_min, id_max, naf_rev1, naf_nap, employeurs, ess,
  tranche_salariee, creation_future, creation_1900, creation_nulle, sans_dept, dept_hors_carte, maj_insee_max, import_min, import_max
FROM (
  SELECT IFNULL(CAST(famille AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_bin, '(nulle)') f,
    COUNT(*) lignes, MIN(id) id_min, MAX(id) id_max,
    SUM(code_naf REGEXP '^[0-9]{2}[.][0-9][A-Z]$') naf_rev1,
    SUM(code_naf REGEXP '^[0-9]{2}[.][0-9]{2}$') naf_nap,
    SUM(est_employeur) employeurs, SUM(economie_sociale) ess,
    SUM(tranche_effectif NOT IN ('NN', '00')) tranche_salariee,
    SUM(date_creation > CURDATE()) creation_future, SUM(date_creation = '1900-01-01') creation_1900,
    SUM(date_creation IS NULL) creation_nulle, SUM(departement IS NULL) sans_dept,
    SUM(departement IN ('977', '978', '984', '986', '987', '988')) dept_hors_carte,
    MAX(date_derniere_maj) maj_insee_max, MIN(imported_at) import_min, MAX(imported_at) import_max
  FROM sirene_entreprises
  GROUP BY f WITH ROLLUP
) x
ORDER BY f IS NULL, f;

-- SM6 : entreprises non retirées de companies présentes dans le stock SIRENE, dont cibles.
SELECT 'SM6' mesure, COUNT(*) entreprises_vivantes, SUM(s.id IS NOT NULL) dans_le_stock, SUM(c.is_target = 1) cibles,
  SUM(c.is_target = 1 AND s.id IS NOT NULL) cibles_dans_le_stock
FROM companies c LEFT JOIN sirene_entreprises s ON s.siren = c.siren
WHERE c.deleted_at IS NULL;

-- SM7 : vagues d'écriture des marchés (jour de création × jour de dernière mise à jour), avec la
-- part des identifiants au nouveau format (suffixe « _ » + 8 chiffres).
SELECT 'SM7' mesure, DATE(created_at) jour_creation, DATE(updated_at) jour_maj, COUNT(*) lignes, MIN(id) id_min, MAX(id) id_max,
  SUM(uid REGEXP '_[0-9]{8}$') uid_a_suffixe, ROUND(AVG(CHAR_LENGTH(uid)), 1) uid_longueur_moyenne
FROM public_contracts
GROUP BY jour_creation, jour_maj ORDER BY jour_creation, jour_maj;

-- SM8 : passages de decp:import enregistrés depuis juin (ran_at = fin de la tâche).
SELECT 'SM8' mesure, ran_at, status, runtime_ms FROM cron_runs
WHERE command = 'decp:import' AND ran_at >= '2026-06-01' ORDER BY ran_at;

-- SM9 : marchés doublés. Un identifiant au nouveau format est l'ancien suivi de « _ » et de
-- 8 chiffres : l'ancien se retrouve par l'index unique de uid, sans sous-requête corrélée.
SELECT 'SM9' mesure, COUNT(*) paires, COUNT(DISTINCT o.id) anciens_doubles, SUM(o.siren = n.siren) paires_meme_siren,
  COUNT(DISTINCT IF(o.siren = n.siren, o.id, NULL)) anciens_doubles_meme_siren,
  COUNT(DISTINCT IF(o.siren = n.siren, o.siren, NULL)) sirens_doubles,
  SUM(o.montant <=> n.montant) meme_montant, SUM(o.date_notification <=> n.date_notification) meme_notification,
  SUM(o.modification_id = n.modification_id) meme_modification,
  MIN(o.created_at) ancien_cree_min, MAX(o.created_at) ancien_cree_max, MAX(o.updated_at) ancien_maj_max, MIN(n.created_at) nouveau_cree_min
FROM public_contracts n
JOIN public_contracts o ON o.uid = LEFT(n.uid, CHAR_LENGTH(n.uid) - 9)
WHERE n.uid REGEXP '_[0-9]{8}$';

-- SM10 : effet des doublons sur le bonus de valorisation des cibles, règle de
-- ValuationCalculator::computePublicContractsBonus() au jour de la mesure ; « sans double » retire
-- l'ancienne ligne dont le jumeau porte le même SIREN.
SELECT 'SM10' mesure, COUNT(*) cibles_avec_marche, SUM(t_regle > 0) bonus_selon_code,
  SUM(t_regle > 0 AND t_fin_connue = 0) bonus_par_fins_nulles_seules, SUM(p_regle = 130) palier_130,
  SUM(p_regle <> p_sans_double) palier_change_sans_double, SUM(p_regle > p_sans_double) palier_plus_haut_par_double,
  SUM(p_regle = 130 AND p_sans_double < 130) palier_130_par_double, SUM(p_regle > 100 AND p_sans_double = 100) bonus_par_double_seul
FROM (
  SELECT x.*,
    CASE WHEN t_regle >= 1000000 THEN 130 WHEN t_regle >= 500000 THEN 120 WHEN t_regle >= 100000 THEN 110 WHEN t_regle > 0 THEN 105 ELSE 100 END p_regle,
    CASE WHEN t_sans_double >= 1000000 THEN 130 WHEN t_sans_double >= 500000 THEN 120 WHEN t_sans_double >= 100000 THEN 110 WHEN t_sans_double > 0 THEN 105 ELSE 100 END p_sans_double
  FROM (
    SELECT c.id,
      SUM(IF(p.modification_id = 0 AND (p.date_fin_estimee IS NULL OR p.date_fin_estimee >= CURDATE()), p.montant, 0)) t_regle,
      SUM(IF(p.modification_id = 0 AND p.date_fin_estimee >= CURDATE(), p.montant, 0)) t_fin_connue,
      SUM(IF(p.modification_id = 0 AND (p.date_fin_estimee IS NULL OR p.date_fin_estimee >= CURDATE()) AND d.id IS NULL, p.montant, 0)) t_sans_double
    FROM companies c
    JOIN public_contracts p ON p.siren = c.siren
    LEFT JOIN (SELECT DISTINCT o.id FROM public_contracts n
               JOIN public_contracts o ON o.uid = LEFT(n.uid, CHAR_LENGTH(n.uid) - 9) AND o.siren = n.siren
               WHERE n.uid REGEXP '_[0-9]{8}$') d ON d.id = p.id
    WHERE c.is_target = 1 AND c.deleted_at IS NULL
    GROUP BY c.id
  ) x
) y;

-- SM11 : valeurs aberrantes et incohérences des marchés.
SELECT 'SM11' mesure, COUNT(*) lignes, SUM(uid IS NULL) uid_nul, SUM(date_fin_estimee IS NULL) fin_nulle,
  SUM(date_fin_estimee IS NULL AND date_notification IS NULL) fin_nulle_notif_nulle,
  SUM(date_fin_estimee IS NULL AND duree_mois IS NULL) fin_nulle_duree_nulle,
  SUM(date_fin_estimee IS NULL AND date_notification IS NOT NULL AND duree_mois IS NOT NULL) fin_nulle_notif_et_duree,
  SUM(modification_id = 0 AND date_fin_estimee IS NULL) attributions_sans_fin,
  MIN(date_notification) notif_min, SUM(date_notification < '1990-01-01') notif_avant_1990, MAX(date_notification) notif_max,
  MAX(date_fin_estimee) fin_max, SUM(date_fin_estimee >= '2046-01-01') fin_des_2046,
  MAX(duree_mois) duree_max, SUM(duree_mois > 240) duree_sup_240,
  MAX(montant) montant_max, SUM(montant >= 1000000000) montant_ge_1e9, SUM(montant < 1) montant_inf_1,
  SUM(modification_id > 0) modifications,
  SUM(date_fin_estimee <> DATE_ADD(date_notification, INTERVAL duree_mois MONTH) AND DAY(date_notification) < 29) fin_incoherente,
  SUM(date_fin_estimee < date_notification) fin_avant_notif,
  SUM(date_fin_estimee < date_notification AND modification_id = 0) fin_avant_notif_attribution,
  SUM(CHAR_LENGTH(acheteur_siret) <> 14) acheteur_pas_14
FROM public_contracts;

-- SM12 : marchés par SIREN (plus de 20, maximum, que des modifications), puis état des SIREN dans
-- companies (absent, retiré, cible, non cible).
SELECT 'SM12a' mesure, COUNT(*) sirens, SUM(n > 20) sirens_plus_de_20, MAX(n) max_marches, SUM(n_mod = n) sirens_que_des_modifications
FROM (SELECT siren, COUNT(*) n, SUM(modification_id > 0) n_mod FROM public_contracts GROUP BY siren) x;
SELECT 'SM12b' mesure, etat, COUNT(*) sirens, SUM(n) marches
FROM (SELECT p.siren, COUNT(*) n,
        CASE WHEN MAX(c.id) IS NULL THEN 'absent_de_companies' WHEN MAX(c.deleted_at) IS NOT NULL THEN 'companies_retiree'
             WHEN MAX(c.is_target) = 1 THEN 'cible' ELSE 'presente_non_cible' END etat
      FROM public_contracts p LEFT JOIN companies c ON c.siren = p.siren
      GROUP BY p.siren) x
GROUP BY etat ORDER BY etat;

SELECT 'FIN' mesure, NOW(6) heure;
