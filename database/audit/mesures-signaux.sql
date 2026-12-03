-- Contrôles de la mesure des signaux (#571, ADR-016), en lecture seule : jusqu'où remonte chaque
-- historique que lit `scores:mesurer-signaux`, et combien de ventes `scores:ecrire-ventes` a écrites,
-- par preuve et par année. Ils disent si un signal se mesure à la date de départ et si une seconde
-- passe, 12 mois plus tôt, est possible (date de départ moins 24 mois après le début du BODACC).
--
-- Trois mesures, chacune précédée de son nom (S1 à S3). Aucune valeur de texte des données ne sort.
-- Sortie versée dans database/audit/mesures-signaux-prod.txt.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt, après `scores:ecrire-ventes` :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/mesures-signaux.sql
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/mesures-signaux.sql
--
-- Coût : S1 lit en entier bodacc_scan, bodacc_announcements, company_officers et financial_data ;
-- S2 et S3 la seule table ventes.
-- Créneau : hors de la chaîne de nuit (01:15 à environ 07:00 Paris), qui écrit toutes ces tables ;
-- les appels au RNE (à :05 de chaque heure, 02:00 à 23:59 Paris) écrivent company_officers et
-- financial_data pendant la journée.

SET SESSION TRANSACTION READ ONLY;

-- S1. Profondeur de chaque historique lu par la mesure : première et dernière date, lignes datées.
-- Un signal dont la première date est postérieure à la date de départ moins sa fenêtre (24 mois
-- pour les annonces de modification et les changements de direction) n'est pas mesurable sur le
-- passé.
SELECT 'S1' AS mesure, 'bodacc_scan modification' AS historique,
       MIN(date_publication) AS premiere, MAX(date_publication) AS derniere, COUNT(*) AS lignes
FROM bodacc_scan WHERE type_annonce = 'modification'
UNION ALL
SELECT 'S1', 'bodacc_scan cession_fonds', MIN(date_publication), MAX(date_publication), COUNT(*)
FROM bodacc_scan WHERE type_annonce = 'cession_fonds'
UNION ALL
SELECT 'S1', 'bodacc_scan radiation', MIN(date_publication), MAX(date_publication), COUNT(*)
FROM bodacc_scan WHERE type_annonce = 'radiation'
UNION ALL
SELECT 'S1', 'bodacc_announcements collective', MIN(date), MAX(date), COUNT(*)
FROM bodacc_announcements WHERE famille_avis = 'collective'
UNION ALL
SELECT 'S1', 'ma_news pertinentes', MIN(date_publication), MAX(date_publication), COUNT(*)
FROM ma_news WHERE is_relevant = 1
UNION ALL
SELECT 'S1', 'company_officers nomination', MIN(appointment_date), MAX(appointment_date), COUNT(appointment_date)
FROM company_officers WHERE dirigeants_source IS NOT NULL
UNION ALL
SELECT 'S1', 'company_officers fin de mandat', MIN(removal_date), MAX(removal_date), COUNT(removal_date)
FROM company_officers WHERE dirigeants_source IS NOT NULL
UNION ALL
SELECT 'S1', 'company_officers naissance', NULL, NULL, COUNT(birth_date)
FROM company_officers WHERE dirigeants_source IS NOT NULL
UNION ALL
SELECT 'S1', 'financial_data clôture', MIN(fiscal_year_end), MAX(fiscal_year_end), COUNT(fiscal_year_end)
FROM financial_data
UNION ALL
SELECT 'S1', 'depots_comptes parution', MIN(date_parution), MAX(date_parution), COUNT(date_parution)
FROM depots_comptes WHERE date_cloture IS NOT NULL
UNION ALL
SELECT 'S1', 'historique_tranches_effectif', MIN(debut_le), MAX(debut_le), COUNT(*)
FROM historique_tranches_effectif
UNION ALL
SELECT 'S1', 'ventes', MIN(vendue_le), MAX(vendue_le), COUNT(*)
FROM ventes;

-- S2. Ventes par preuve et par année de publication : lignes, et SIREN distincts.
SELECT 'S2' AS mesure, preuve, EXTRACT(YEAR FROM vendue_le) AS annee,
       COUNT(*) AS ventes, COUNT(DISTINCT siren) AS sirens
FROM ventes
GROUP BY preuve, EXTRACT(YEAR FROM vendue_le)
ORDER BY preuve, annee;

-- S3. SIREN vendus selon le nombre de preuves distinctes qui les portent : dit combien de ventes
-- deux sources se recoupent.
SELECT 'S3' AS mesure, preuves, COUNT(*) AS sirens
FROM (
    SELECT siren, COUNT(DISTINCT preuve) AS preuves FROM ventes GROUP BY siren
) AS par_siren
GROUP BY preuves
ORDER BY preuves;
