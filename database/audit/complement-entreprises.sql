-- Complément de l'audit des tables des entreprises (D1d, #289) : companies, financial_data,
-- company_officers, enrichment_logs. En lecture seule.
--
-- Mesures EN1 à EN8, chacune un résultat ; chaque ligne commence par le nom de sa mesure.
-- Aucune valeur de texte des données ne sort : comptes, dates, et les codes fixés par l'application
-- (`health_status`, `source` des tables, `source_type` et `status` du journal).
-- Les libellés accentués du BODACC sont cherchés en ASCII, l'accent remplacé par `_` dans un LIKE,
-- comme `complement-annonces.sql` : le résultat ne dépend pas du jeu de caractères du client.
-- Le relevé du 2026-10-20 (`mesures-prod-2026-10-20.txt`) donne déjà les lignes à `siren = ''`
-- (1 sur 411143) et les lignes retirées (aucune) : rien ici ne les remesure.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-entreprises.sql > database/audit/complement-entreprises-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-entreprises.sql
--
-- Coût : EN1 et EN2 lisent toute la table `companies` (260 Mo en prod). EN3 lit les cibles et,
-- pour chacune, ses annonces par l'index `company_id`, avec un LIKE sur `content` ; elle lit aussi
-- les procédures de l'entreprise au SIREN vide (102058 annonces en prod). EN4 à EN6 lisent toutes
-- leurs tables. EN7 et EN8 lisent toute la table `enrichment_logs` (532 Mo, 1347387 lignes en
-- prod), EN8 deux fois, comme le `SELECT COUNT(*)` de `logs:purge`. Sur dev (240136 entreprises,
-- 447837 journaux) : 17 s au total, le 2026-10-22.
-- La lancer un jour de semaine autre que le lundi, entre 09:00 et 10:45 (heure de Paris) : hors du
-- scan BODACC (11:00), de `enrich:annuaire` (12:00), `enrich:boamp` (13:00), `enrich:legifrance`
-- (14:00), de `decp:import` (lundi 07:30) et de `logs:purge` (dimanche 04:30), qui écrivent les
-- tables mesurées (`bootstrap/app.php`).

SET SESSION TRANSACTION READ ONLY;

-- EN1 (companies Q7, Q8) Effectifs : `0` veut dire « non renseigné » (colonne NOT NULL DEFAULT 0) ;
-- une valeur égale à un code de tranche INSEE converti en entier (1, 2, 3, 11, 12, 21, 22, 31, 32,
-- 41, 42, 51, 52, 53) peut être un code et non un nombre de salariés ; au-dessus de 10000, plafond
-- de `TrancheEffectif::maxPlausible()`.
SELECT 'EN1' AS mesure, is_target, COUNT(*) AS lignes,
       SUM(effectifs = 0) AS effectifs_0,
       SUM(effectifs IN (1, 2, 3, 11, 12, 21, 22, 31, 32, 41, 42, 51, 52, 53)) AS egal_code_tranche,
       SUM(effectifs > 10000) AS au_dessus_plafond,
       SUM(effectifs < 0) AS negatifs
FROM companies
WHERE deleted_at IS NULL
GROUP BY is_target
ORDER BY is_target;

-- EN2 (companies Q7, Q8) Dates de création aberrantes, par source de la ligne.
SELECT 'EN2' AS mesure, source, COUNT(*) AS lignes,
       SUM(creation_date IS NULL) AS sans_date,
       SUM(creation_date = '1900-01-01') AS au_1900_01_01,
       SUM(creation_date < '1900-01-02') AS avant_1900_01_02,
       SUM(creation_date > CURDATE()) AS dans_le_futur,
       MIN(NULLIF(creation_date, '1900-01-01')) AS plus_ancienne_hors_1900,
       MAX(creation_date) AS plus_recente
FROM companies
WHERE deleted_at IS NULL
GROUP BY source
ORDER BY source;

-- EN3 (companies Q8, Q9) Cibles sans annonce de la famille « Procédures collectives », par
-- `health_status` (requête de dev de la trouvaille pour D1d, `reparations.md`), et parmi elles
-- celles dont le SIREN est cité par une procédure collective rangée chez l'entreprise au SIREN vide
-- (extraction du SIREN de AJ1, `complement-annonces.sql`, sans sa condition « seulement chez
-- elle »).
SELECT 'EN3' AS mesure, c.health_status, COUNT(*) AS cibles,
       SUM(NOT EXISTS (SELECT 1 FROM bodacc_announcements a
                       WHERE a.company_id = c.id AND a.content LIKE '% | Proc_dures collectives | %')) AS sans_procedure_collective,
       SUM(NOT EXISTS (SELECT 1 FROM bodacc_announcements a
                       WHERE a.company_id = c.id AND a.content LIKE '% | Proc_dures collectives | %')
           AND v.siren_annonce IS NOT NULL) AS dont_siren_cite_chez_siren_vide,
       SUM(v.siren_annonce IS NOT NULL) AS siren_cite_chez_siren_vide
FROM companies c
LEFT JOIN (
    SELECT DISTINCT REPLACE(JSON_UNQUOTE(JSON_EXTRACT(SUBSTRING_INDEX(a.content, ' | ', -1),
           '$.personne.numeroImmatriculation.numeroIdentification')), ' ', '') AS siren_annonce
    FROM bodacc_announcements a
    JOIN companies e ON e.id = a.company_id AND (e.siren = '' OR e.siren IS NULL)
    WHERE a.is_collective_procedure = 1
      AND JSON_VALID(SUBSTRING_INDEX(a.content, ' | ', -1))
) v ON v.siren_annonce = c.siren
WHERE c.is_target = 1 AND c.deleted_at IS NULL
GROUP BY c.health_status
ORDER BY c.health_status;

-- EN4 (financial_data Q7, Q8) Lignes et entreprises par source.
SELECT 'EN4' AS mesure, source, COUNT(*) AS lignes, COUNT(DISTINCT company_id) AS entreprises,
       SUM(fiscal_year IS NULL) AS sans_exercice, SUM(fiscal_year_end IS NULL) AS sans_fin_exercice,
       MIN(fiscal_year) AS exercice_min, MAX(fiscal_year) AS exercice_max,
       SUM(revenue IS NULL) AS sans_ca, SUM(total_assets IS NULL) AS sans_total_actif,
       SUM(equity IS NULL) AS sans_capitaux, SUM(profit IS NULL) AS sans_resultat,
       MIN(created_at) AS premiere_creation, MAX(updated_at) AS derniere_maj
FROM financial_data
GROUP BY source
ORDER BY source;

-- EN5 (financial_data Q8) Un même exercice (entreprise, année) porté par plusieurs sources, et
-- entreprises qui ont des lignes de plusieurs sources : effet de l'index unique
-- (company_id, fiscal_year_end) sur deux imports qui croient se distinguer par la source.
SELECT 'EN5' AS mesure,
       (SELECT COUNT(*) FROM (SELECT company_id, fiscal_year FROM financial_data
                              GROUP BY company_id, fiscal_year HAVING COUNT(DISTINCT source) > 1) t) AS exercices_multi_sources,
       (SELECT COUNT(*) FROM (SELECT company_id FROM financial_data
                              GROUP BY company_id HAVING COUNT(DISTINCT source) > 1) t) AS entreprises_multi_sources,
       (SELECT COUNT(*) FROM (SELECT company_id, fiscal_year FROM financial_data
                              GROUP BY company_id, fiscal_year HAVING COUNT(*) > 1) t) AS exercices_en_double;

-- EN6 (company_officers Q7, Q8) Lignes et dates de naissance par source.
SELECT 'EN6' AS mesure, source, COUNT(*) AS lignes, COUNT(DISTINCT company_id) AS entreprises,
       SUM(birth_date IS NOT NULL) AS naissance_renseignee,
       SUM(birth_date <=> '1900-01-01') AS naissance_1900_01_01,
       SUM(COALESCE(birth_date > DATE_SUB(CURDATE(), INTERVAL 16 YEAR), 0)) AS naissance_moins_de_16_ans,
       SUM(is_active = 1) AS actifs,
       MIN(created_at) AS premiere_creation, MAX(updated_at) AS derniere_maj
FROM company_officers
GROUP BY source
ORDER BY source;

-- EN7 (enrichment_logs Q5, Q7, Q8) Lignes par mois de création, source et statut (heure UTC).
SELECT 'EN7' AS mesure, DATE_FORMAT(created_at, '%Y-%m') AS mois, source_type, status,
       COUNT(*) AS lignes, SUM(error_message IS NOT NULL) AS avec_erreur
FROM enrichment_logs
GROUP BY mois, source_type, status
ORDER BY mois, source_type, status;

-- EN8 (enrichment_logs Q5, Q8) Ce que `logs:purge --days=30` supprimerait aujourd'hui : la jointure
-- et le filtre de son `SELECT COUNT(*)` (`PurgeEnrichmentLogsCommand`), sans le `DELETE`, par
-- source ; et ce qu'elle garde parmi les lignes de plus de 30 jours (la dernière de chaque couple).
SELECT 'EN8' AS mesure, el.source_type,
       COUNT(*) AS lignes_plus_30_jours,
       SUM(el.id < latest.max_id) AS supprimees_par_purge,
       SUM(el.id = latest.max_id) AS gardees_derniere_du_couple,
       MIN(el.created_at) AS plus_ancienne
FROM enrichment_logs el
INNER JOIN (
    SELECT source_type, company_id, MAX(id) AS max_id
    FROM enrichment_logs
    GROUP BY source_type, company_id
) latest
    ON el.source_type = latest.source_type
   AND el.company_id  = latest.company_id
WHERE el.created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)
GROUP BY el.source_type
ORDER BY el.source_type;
