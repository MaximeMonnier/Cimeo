-- Complément de l'audit des tables des entreprises (D1d, #289) : companies, financial_data,
-- company_officers, enrichment_logs, company_documents, data_coverage_stats. En lecture seule.
--
-- Mesures EN1 à EN8 (écrites avant les relevés), puis CO1 à CO6, FD1 à FD3, OF1 à OF3, JL1, JL2 et
-- TV, demandées par la fusion des relevés et décrites dans la section « Mesures de prod
-- manquantes » de chaque fichier de `database/audit/preuves/`. Chaque ligne commence par le nom de
-- sa mesure.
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
-- prod), EN8 deux fois, comme le `SELECT COUNT(*)` de `logs:purge`. CO1, CO6 et OF3 lisent toute
-- leur table, FD1 à FD3 toute `financial_data` (70 Mo) plusieurs fois, JL2 toute `enrichment_logs` ;
-- JL1 lit `cron_runs` par son index `command`, TV est instantanée. Sur dev (240136 entreprises,
-- 447837 journaux) : 17 s au total, le 2026-10-22 à 17:50 UTC.
-- Lancée en prod le 2026-10-24 (samedi) de 11:52:55 à 11:54:47 (heure de Paris), hors du créneau
-- ci-dessous, à la demande de l'utilisateur : effet possible dans `preuves/companies.md`, § production.
-- La lancer un jour de semaine autre que le lundi, entre 09:00 et 10:45 (heure de Paris) : hors du
-- scan BODACC (11:00), de `enrich:annuaire` (12:00), `enrich:boamp` (13:00), `enrich:legifrance`
-- (14:00), de `decp:import` (lundi 07:30) et de `logs:purge` (dimanche 04:30), qui écrivent les
-- tables mesurées (`bootstrap/app.php`).

SET SESSION TRANSACTION READ ONLY;
SET SESSION information_schema_stats_expiry = 0;

-- EN1 (companies Q7, Q8) Effectifs : `0` mêle « aucun salarié » et « non renseigné » (colonne NOT
-- NULL DEFAULT 0 ; part de chacun : EF1, `complement-entreprises-relecture.sql`).
-- Un code de tranche INSEE converti en entier vaut 1, 2, 3, 11, 12, 21, 22, 31, 32, 41, 42, 51, 52
-- ou 53 ; les valeurs approchées de `TrancheEffectif::HEADCOUNTS` valent 1, 5, 7, 12, 35, 75, 150,
-- 300, 375, 750, 1500, 3500, 7500 ou 10000. 1 et 12 sont donc ambigus ; les autres valeurs sont
-- probablement un code, sans certitude : DataInfogreffe et Pappers écrivent un nombre libre
-- (`preuves/companies.md`, écart A/B 18). Au-dessus de 10000 : plafond de
-- `TrancheEffectif::maxPlausible()`.
SELECT 'EN1' AS mesure, is_target, COUNT(*) AS lignes,
       SUM(effectifs = 0) AS effectifs_0,
       SUM(effectifs IN (2, 3, 11, 21, 22, 31, 32, 41, 42, 51, 52, 53)) AS code_tranche_probable,
       SUM(effectifs IN (1, 12)) AS ambigu_1_ou_12,
       SUM(effectifs IN (5, 7, 35, 75, 150, 300, 375, 750, 1500, 3500, 7500, 10000)) AS valeur_approchee_seulement,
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

-- Mesures demandées par la fusion des relevés A et B (#289, étape 5), une section « Mesures de prod
-- manquantes » par fichier de `database/audit/preuves/`, où chacune a sa sortie de dev du
-- 2026-10-22 et son coût. Mêmes règles : aucune valeur de texte des données ne sort.

-- CO1 (companies Q8, Q9) Une passe sur la table, par source et cible : adresses effacées par la
-- resynchronisation INSEE, codes de tranche probables au statut INSEE, valeurs non diffusibles,
-- outre-mer, `activity` et `legal_form` hors sens, plafond 255 de l'Annuaire.
SELECT 'CO1' AS mesure, c.source, c.is_target, COUNT(*) AS lignes,
       SUM(c.status IN ('O', 'P')) AS statut_insee,
       SUM(c.status IN ('O', 'P') AND (c.address IS NULL OR c.address = '')) AS statut_insee_sans_adresse,
       SUM(c.status IN ('O', 'P') AND (c.postal_code IS NULL OR c.postal_code = '')) AS statut_insee_sans_cp,
       SUM(c.status IN ('O', 'P') AND (c.city IS NULL OR c.city = '')) AS statut_insee_sans_ville,
       SUM(c.status IN ('O', 'P') AND EXISTS (SELECT 1 FROM enrichment_logs l
               WHERE l.company_id = c.id AND l.source_type = 'annuaire' AND l.status = 'success'
                 AND l.created_at < c.last_synced_at)) AS statut_insee_annuaire_avant_synchro,
       SUM(c.effectifs IN (2, 3, 11, 21, 22, 31, 32, 41, 42, 51, 52, 53) AND c.status IN ('O', 'P')) AS code_tranche_et_statut_insee,
       SUM(c.postal_code IS NULL OR c.postal_code = '') AS sans_cp,
       SUM(c.city IS NULL OR c.city = '') AS sans_ville,
       SUM(c.name = '') AS nom_vide,
       SUM(c.name LIKE '%NON-DIFFUSIBLE%' OR c.name LIKE '%[ND]%') AS nom_non_diffusible,
       SUM(c.postal_code = '[NON-DIFFUSIBLE]') AS cp_non_diffusible,
       SUM(c.postal_code IS NOT NULL AND SUBSTRING(c.postal_code, 1, 2) NOT REGEXP '^[0-9]{2}$') AS cp_prefixe_non_numerique,
       SUM(SUBSTRING(c.postal_code, 1, 2) IN ('97', '98')) AS outre_mer,
       SUM(c.activity IN ('NAFRev2', 'NAFRev1', 'NAF1993', 'NAP')) AS activite_nomenclature,
       SUM(c.activity REGEXP '^[0-9]{2}[.]?[0-9]{2}[A-Z]$') AS activite_code_naf,
       SUM(c.legal_form REGEXP '^[0-9]+$') AS forme_code,
       SUM(c.legal_form IS NOT NULL AND c.legal_form <> '' AND c.legal_form NOT REGEXP '^[0-9]+$') AS forme_libelle,
       SUM(c.nb_etablissements = 255) AS etablissements_255
FROM companies c
WHERE c.deleted_at IS NULL
GROUP BY c.source, c.is_target
ORDER BY c.source, c.is_target;

-- CO2 (companies Q8, Q9) Entreprise au SIREN vide : cible, état, score, niveau, valorisation, favoris.
SELECT 'CO2' AS mesure, c.id, c.is_target, c.health_status, c.source, c.last_synced_at,
       o.score, o.level, o.calculated_at,
       (SELECT COUNT(*) FROM opportunity_scores o2 WHERE o2.score > o.score) AS scores_au_dessus,
       (SELECT COUNT(*) FROM opportunity_scores) AS scores,
       (SELECT COUNT(*) FROM company_valuations v WHERE v.company_id = c.id) AS valorisations,
       (SELECT COUNT(*) FROM favorites f WHERE f.company_id = c.id) AS favoris
FROM companies c
LEFT JOIN opportunity_scores o ON o.company_id = c.id
WHERE c.siren = '' OR c.siren IS NULL;

-- CO3 (companies Q5, Q8) Fraîcheur des cibles, par état : qualifiées avant la règle « annonce la plus
-- récente » (2026-04-08 18:26:34 UTC), non resynchronisées depuis 6 mois, procédure ancienne, sans score.
SELECT 'CO3' AS mesure, c.health_status, COUNT(*) AS cibles,
       SUM(c.last_synced_at < '2026-04-08 18:26:34') AS synchro_avant_regle_du_plus_recent,
       SUM(c.last_synced_at < NOW() - INTERVAL 6 MONTH) AS synchro_plus_de_6_mois,
       SUM(c.procedure_date < '2024-01-01') AS procedure_avant_2024,
       SUM(c.procedure_date < '2020-01-01') AS procedure_avant_2020,
       SUM(NOT EXISTS (SELECT 1 FROM opportunity_scores o WHERE o.company_id = c.id)) AS sans_score
FROM companies c
WHERE c.is_target = 1 AND c.deleted_at IS NULL
GROUP BY c.health_status
ORDER BY c.health_status;

-- CO4 (companies Q8) Cause des fausses cibles en liquidation (le compte d'EN3) : annonce rangée
-- `liquidation` d'une autre famille, « liquidation amiable », qualification avant la règle.
SELECT 'CO4' AS mesure, COUNT(*) AS cibles_sans_procedure_collective,
       SUM(EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = c.id AND a.category = 'liquidation'
                   AND a.content LIKE '% | Modifications diverses | %')) AS liquidation_par_modification,
       SUM(EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = c.id AND a.category = 'liquidation'
                   AND a.content LIKE '% | Radiations | %')) AS liquidation_par_radiation,
       SUM(EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = c.id AND a.category = 'liquidation'
                   AND a.content LIKE '% | D_p_ts des comptes | %')) AS liquidation_par_depot,
       SUM(EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = c.id
                   AND LOWER(a.content) LIKE '%liquidation amiable%')) AS liquidation_amiable,
       SUM(c.last_synced_at < '2026-04-08 18:26:34') AS synchro_avant_regle_du_plus_recent
FROM companies c
WHERE c.is_target = 1 AND c.deleted_at IS NULL AND c.health_status = 'liquidation'
  AND NOT EXISTS (SELECT 1 FROM bodacc_announcements a
                  WHERE a.company_id = c.id AND a.content LIKE '% | Proc_dures collectives | %');

-- CO5 (companies Q8, Q9) Score reprise : `effectifs = 0` noté 5 points, scores antérieurs à la
-- dernière synchronisation, niveaux `good` et `excellent`.
SELECT 'CO5' AS mesure, c.effectifs = 0 AS effectifs_0, COUNT(*) AS scores,
       SUM(JSON_EXTRACT(o.criteria_details, '$."Taille de l''entreprise".score') = 5) AS note_taille_5,
       SUM(o.calculated_at < c.last_synced_at) AS calcul_avant_derniere_synchro,
       SUM(o.level IN ('good', 'excellent')) AS bon_ou_excellent
FROM opportunity_scores o
JOIN companies c ON c.id = o.company_id
WHERE c.deleted_at IS NULL
GROUP BY effectifs_0
ORDER BY effectifs_0;

-- CO6 (companies Q9) `inpi_raw` envoyé au navigateur par la fiche : tailles, présence de dates de
-- naissance, de noms de personnes et de communes de domicile ; puis longueur des dates
-- (7 = mois et année, 10 = date complète). Aucun chemin ni aucune valeur ne sort.
SELECT 'CO6' AS mesure, COUNT(*) AS avec_inpi_raw, SUM(is_target) AS cibles,
       ROUND(AVG(LENGTH(inpi_raw))) AS octets_moyens, MAX(LENGTH(inpi_raw)) AS octets_max,
       SUM(LENGTH(inpi_raw) > 100000) AS plus_100_ko, SUM(LENGTH(inpi_raw) > 1000000) AS plus_1_mo,
       SUM(JSON_SEARCH(inpi_raw, 'one', '%', NULL, '$**.dateDeNaissance') IS NOT NULL) AS avec_date_naissance,
       SUM(JSON_SEARCH(inpi_raw, 'one', '%', NULL, '$**.descriptionPersonne.nom') IS NOT NULL) AS avec_nom_personne,
       SUM(JSON_SEARCH(inpi_raw, 'one', '%', NULL, '$**.adresseDomicile.commune') IS NOT NULL) AS avec_commune_domicile
FROM companies
WHERE inpi_raw IS NOT NULL AND deleted_at IS NULL;

SELECT 'CO6b' AS mesure, CHAR_LENGTH(j.d) AS longueur_date, COUNT(*) AS dates, COUNT(DISTINCT c.id) AS entreprises
FROM companies c,
     JSON_TABLE(JSON_EXTRACT(c.inpi_raw, '$**.dateDeNaissance'), '$[*]' COLUMNS (d VARCHAR(40) PATH '$')) j
WHERE c.inpi_raw IS NOT NULL AND c.deleted_at IS NULL
  AND JSON_SEARCH(c.inpi_raw, 'one', '%', NULL, '$**.dateDeNaissance') IS NOT NULL
GROUP BY longueur_date
ORDER BY longueur_date;

-- FD1 (financial_data Q8) Par source : lignes dont la dernière écriture est un fichier DataInfogreffe
-- (updated_at égal à l'horodatage d'un fichier, unique par fichier), et signature des codes de
-- liasse INPI (equity = profit ; revenue >= total_assets).
SELECT 'FD1' AS mesure, f.source, (h.t IS NOT NULL) AS derniere_ecriture_dig,
       COUNT(*) AS lignes,
       SUM(f.employees IS NOT NULL) AS avec_effectif,
       SUM(f.total_assets IS NOT NULL OR f.equity IS NOT NULL) AS avec_bilan_inpi,
       SUM(f.revenue IS NULL) AS sans_ca,
       SUM(f.equity IS NOT NULL AND f.profit IS NOT NULL) AS capitaux_et_resultat,
       SUM(f.equity = f.profit) AS capitaux_egal_resultat,
       SUM(f.revenue IS NOT NULL AND f.total_assets IS NOT NULL) AS ca_et_total_actif,
       SUM(f.revenue >= f.total_assets) AS ca_sup_ou_egal_total_actif
FROM financial_data f
LEFT JOIN (SELECT DISTINCT created_at AS t FROM financial_data WHERE source = 'datainfogreffe'
           UNION SELECT DISTINCT updated_at FROM financial_data WHERE source = 'datainfogreffe') h
       ON h.t = f.updated_at
GROUP BY f.source, derniere_ecriture_dig
ORDER BY f.source, derniere_ecriture_dig;

-- FD2 (financial_data Q6, Q7) Jours d'import : lignes et entreprises par source et jour de création (UTC).
SELECT 'FD2' AS mesure, source, DATE(created_at) AS jour, COUNT(*) AS lignes,
       COUNT(DISTINCT company_id) AS entreprises
FROM financial_data
GROUP BY source, jour
ORDER BY jour, source;

-- FD3 (financial_data Q9) Cibles exposées au CA INPI faux (code EE : ligne inpi dont la dernière
-- écriture n'est pas un fichier DataInfogreffe) : CA de la carte et des listes, dernier exercice des
-- valorisations et méthode « Multiples de chiffre d'affaires ».
WITH dig AS (
    SELECT DISTINCT created_at AS t FROM financial_data WHERE source = 'datainfogreffe'
    UNION SELECT DISTINCT updated_at FROM financial_data WHERE source = 'datainfogreffe'
), fe AS (
    SELECT f.id, f.company_id, f.fiscal_year, f.fiscal_year_end, f.revenue,
           (f.source = 'inpi' AND dig.t IS NULL) AS ee
    FROM financial_data f LEFT JOIN dig ON dig.t = f.updated_at
), carte AS (
    SELECT fe.company_id, COUNT(*) AS lignes, SUM(fe.ee) AS lignes_ee
    FROM fe
    JOIN (SELECT company_id, MAX(fiscal_year) AS an FROM financial_data
          WHERE revenue IS NOT NULL GROUP BY company_id) m
      ON m.company_id = fe.company_id AND m.an = fe.fiscal_year
    WHERE fe.revenue IS NOT NULL
    GROUP BY fe.company_id
), dernier AS (
    SELECT fe.company_id, fe.ee, fe.revenue
    FROM fe
    JOIN (SELECT company_id, MAX(fiscal_year_end) AS fin FROM financial_data GROUP BY company_id) m
      ON m.company_id = fe.company_id AND m.fin = fe.fiscal_year_end
)
SELECT 'FD3' AS mesure, COUNT(*) AS cibles,
       SUM(d.company_id IS NOT NULL) AS avec_comptes,
       SUM(k.company_id IS NOT NULL) AS avec_ca_carte,
       SUM(k.lignes_ee = k.lignes) AS ca_carte_inpi_ee,
       SUM(k.lignes_ee > 0 AND k.lignes_ee < k.lignes) AS ca_carte_inpi_ee_selon_ordre,
       SUM(d.ee = 1) AS dernier_exercice_inpi_ee,
       SUM(d.ee = 1 AND d.revenue BETWEEN 10000 AND 1000000000) AS dernier_exercice_inpi_ee_dans_bornes,
       SUM(d.ee = 1 AND d.revenue BETWEEN 10000 AND 1000000000
           AND JSON_CONTAINS(v.methods_used, '"Multiples de chiffre d''affaires"')) AS dont_valorisees_par_multiple_de_ca
FROM companies c
LEFT JOIN carte k ON k.company_id = c.id
LEFT JOIN dernier d ON d.company_id = c.id
LEFT JOIN company_valuations v ON v.company_id = c.id
WHERE c.is_target = 1 AND c.deleted_at IS NULL;

-- OF1 (company_officers Q8) Fonctions stockées par les deux sources INPI, ramenées à une liste fermée
-- écrite dans la requête (aucun texte de la base ne sort), avec lignes datées, de cibles, et âges
-- hors des bornes de la carte (18 à 110 ans).
SELECT 'OF1' AS mesure, o.source,
       CASE
           WHEN o.source = 'inpi_formalites' AND o.role IN ('29', '30', '40', '53', '65', '71', '72', '73', '75', '99') THEN CONCAT('code ', o.role)
           WHEN o.source = 'inpi_formalites' AND o.role REGEXP '^[0-9]+$' THEN 'autre code'
           WHEN o.role LIKE 'Pr_sident' THEN 'President'
           WHEN o.role LIKE 'Directeur G_n_ral' THEN 'Directeur General'
           WHEN o.role = 'Dirigeant' THEN 'Dirigeant'
           WHEN o.role = 'Entrepreneur individuel' THEN 'Entrepreneur individuel'
           ELSE 'autre libelle'
       END AS fonction,
       COUNT(*) AS lignes,
       SUM(o.birth_date IS NOT NULL) AS datees,
       SUM(c.is_target = 1 AND c.deleted_at IS NULL) AS de_cibles,
       SUM(c.is_target = 1 AND c.deleted_at IS NULL AND o.is_active = 1 AND o.birth_date IS NOT NULL) AS datees_actives_de_cibles,
       SUM(YEAR(CURDATE()) - YEAR(o.birth_date) - (MONTH(CURDATE()) < MONTH(o.birth_date)) NOT BETWEEN 18 AND 110) AS age_hors_bornes_carte
FROM company_officers o
JOIN companies c ON c.id = o.company_id
WHERE o.source IN ('inpi', 'inpi_formalites')
GROUP BY o.source, fonction
ORDER BY o.source, lignes DESC;

-- OF2 (company_officers Q9) Cibles avec un dirigeant, avec un dirigeant actif daté (texte « 89 % des
-- reprises » de la carte), et celles dont la carte affiche le liquidateur (code 40) : règle de
-- CarteController::attachDirigeants() (le plus âgé parmi les âges plausibles).
WITH d AS (
    SELECT o.company_id,
           (o.source = 'inpi_formalites' AND o.role = '40') AS c40,
           IF(YEAR(CURDATE()) - YEAR(o.birth_date) - (MONTH(CURDATE()) < MONTH(o.birth_date)) BETWEEN 18 AND 110,
              YEAR(CURDATE()) - YEAR(o.birth_date) - (MONTH(CURDATE()) < MONTH(o.birth_date)), NULL) AS age
    FROM company_officers o
    JOIN companies c ON c.id = o.company_id AND c.is_target = 1 AND c.deleted_at IS NULL
    WHERE o.is_active = 1 AND o.birth_date IS NOT NULL
), m AS (
    SELECT company_id, MAX(age) AS age_max FROM d GROUP BY company_id
), t AS (
    SELECT d.company_id, COUNT(*) AS n, SUM(d.c40) AS n40, SUM(d.age IS NOT NULL) AS n_plausibles,
           SUM(d.age = m.age_max) AS n_max, SUM(d.age = m.age_max AND d.c40) AS n40_max
    FROM d JOIN m ON m.company_id = d.company_id
    GROUP BY d.company_id
)
SELECT 'OF2' AS mesure,
       (SELECT COUNT(*) FROM companies c WHERE c.is_target = 1 AND c.deleted_at IS NULL) AS cibles,
       (SELECT COUNT(*) FROM companies c WHERE c.is_target = 1 AND c.deleted_at IS NULL
          AND EXISTS (SELECT 1 FROM company_officers o WHERE o.company_id = c.id)) AS avec_dirigeant,
       COUNT(*) AS avec_dirigeant_actif_date,
       SUM(n40 > 0) AS avec_un_code_40,
       SUM(n_plausibles > 0 AND n40_max = n_max) AS affiche_code_40,
       SUM(n_plausibles > 0 AND n40_max > 0 AND n40_max < n_max) AS code_40_a_egalite,
       SUM(n_plausibles = 0 AND n40 > 0) AS code_40_sans_age_plausible
FROM t;

-- OF3 (company_officers Q8, Q9) Même personne listée plusieurs fois sur la fiche (même entreprise,
-- même nom en majuscules ; aucun nom ne sort).
SELECT 'OF3' AS mesure, COUNT(*) AS couples, COUNT(DISTINCT company_id) AS entreprises,
       SUM(cible) AS couples_de_cibles, COUNT(DISTINCT IF(cible = 1, company_id, NULL)) AS cibles,
       SUM(nsrc > 1) AS couples_multi_sources
FROM (SELECT o.company_id, UPPER(TRIM(o.name)) AS nom, COUNT(*) AS n, COUNT(DISTINCT o.source) AS nsrc,
             MAX(c.is_target = 1 AND c.deleted_at IS NULL) AS cible
      FROM company_officers o JOIN companies c ON c.id = o.company_id
      GROUP BY o.company_id, nom HAVING n > 1) x;

-- JL1 (enrichment_logs Q5) Passages des deux purges, et des crons qui écrivent le journal depuis le
-- 2026-08-17 (heures UTC, table `cron_runs`).
SELECT 'JL1a' AS mesure, command, status, ran_at, runtime_ms
FROM cron_runs
WHERE command IN ('logs:purge', 'companies:purge')
ORDER BY ran_at;

SELECT 'JL1b' AS mesure, command, status, COUNT(*) AS passages, COUNT(DISTINCT DATE(ran_at)) AS jours,
       MIN(ran_at) AS premier, MAX(ran_at) AS dernier
FROM cron_runs
WHERE command IN ('enrich:annuaire', 'enrich:boamp', 'enrich:legifrance', 'enrich:geocode')
  AND ran_at >= '2026-08-17 00:00:00'
GROUP BY command, status
ORDER BY command, status;

-- JL2 (enrichment_logs Q5, Q8) Reprises sur 30 jours, toutes sources : journaux, entreprises,
-- entreprises journalisées au moins 5 jours, plus grand nombre de jours.
SELECT 'JL2' AS mesure, source_type, status, SUM(n) AS journaux, COUNT(*) AS entreprises,
       SUM(jours >= 5) AS au_moins_5_jours, MAX(jours) AS max_jours
FROM (SELECT company_id, source_type, status, COUNT(*) AS n, COUNT(DISTINCT DATE(created_at)) AS jours
      FROM enrichment_logs
      WHERE created_at >= NOW() - INTERVAL 30 DAY
      GROUP BY company_id, source_type, status) t
GROUP BY source_type, status
ORDER BY source_type, status;

-- TV (company_documents, data_coverage_stats Q1, Q7) Lignes des deux tables vides (ces COUNT(*)
-- ouvrent aussi les tables, sans quoi le compteur vaut NULL), puis compteur AUTO_INCREMENT et date
-- de création : un compteur à 1 dit qu'aucune ligne n'a jamais été écrite depuis la création.
SELECT 'TV1' AS mesure, (SELECT COUNT(*) FROM company_documents) AS lignes_documents,
       (SELECT COUNT(*) FROM data_coverage_stats) AS lignes_couverture;

SELECT 'TV2' AS mesure, table_name, create_time, auto_increment
FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name IN ('company_documents', 'data_coverage_stats')
ORDER BY table_name;
