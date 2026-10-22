-- Complément de l'audit des annonces BODACC (D1c) : bodacc_announcements, procedure_timeline,
-- difficulty_reasons. En lecture seule.
--
-- Mesures PM1 à PM9, chacune un ou deux résultats ; chaque ligne commence par le nom de sa mesure.
-- Aucune valeur de texte des données ne sort : comptes, dates, et les codes fixés par l'application
-- (`category`, `event_type`, `reason`, `status`, `source_type`), comme `complement-bodacc.sql`.
-- Les libellés accentués du BODACC sont cherchés en ASCII, l'accent remplacé par `_` dans un LIKE :
-- le résultat ne dépend donc pas du jeu de caractères du client (en latin1, un littéral accentué
-- ne trouve aucune ligne).
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-annonces.sql > database/audit/complement-annonces-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-annonces.sql
--
-- Coût : PM2, PM3, PM4 et PM5 lisent chacune toute la table `bodacc_announcements` (225 Mo en
-- prod), PM5 avec un LIKE sur `content`. PM6 et PM7 lisent toute leur table (10 et 17 Mo). PM8a
-- lit toute la table `enrichment_logs` (532 Mo, 1347387 lignes en prod) : sur dev, EXPLAIN ne
-- prend pas l'index `created_at`. PM1 passe par l'index unique de `companies.siren` puis
-- l'index `company_id` des annonces (le tiers de la table en dev). PM8b passe par l'index
-- `status` (les journaux `failed`). PM9 lit 265 lignes. Sur dev : 8,6 s au total.
-- La lancer hors du scan BODACC (11:00 à 11:45, heure de Paris), hors de `enrich:boamp` (13:00)
-- et de `enrich:legifrance` (14:00) : ces crons écrivent les tables mesurées.

SET SESSION TRANSACTION READ ONLY;

-- PM1 (Q7, Q8) Entreprise au SIREN vide : annonces rattachées.
SELECT 'PM1' AS mesure, c.id AS entreprise_id, c.created_at AS entreprise_creee_le, c.last_synced_at AS derniere_synchro,
       COUNT(a.id) AS annonces, SUM(a.is_collective_procedure = 1) AS collectives,
       SUM(a.created_at >= '2026-08-17 14:08:05') AS creees_depuis_2026_08_17,
       MIN(a.created_at) AS premiere_annonce, MAX(a.created_at) AS derniere_annonce
FROM companies c
LEFT JOIN bodacc_announcements a ON a.company_id = c.id
WHERE c.siren = '' OR c.siren IS NULL
GROUP BY c.id, c.created_at, c.last_synced_at;

-- PM2 (Q8) Doublons sur (company_id, external_id), que rien d'unique n'empêche.
SELECT 'PM2' AS mesure, COUNT(*) AS groupes, COALESCE(SUM(n), 0) AS lignes, COALESCE(SUM(n - 1), 0) AS lignes_en_trop,
       COALESCE(SUM(mn = mx), 0) AS groupes_meme_seconde, MIN(mn) AS premiere_creation, MAX(mx) AS derniere_creation
FROM (
    SELECT company_id, external_id, COUNT(*) AS n, MIN(created_at) AS mn, MAX(created_at) AS mx
    FROM bodacc_announcements
    GROUP BY company_id, external_id
    HAVING n > 1
) t;

-- PM3 (Q6, Q8) Catégorie × procédure collective × famille d'avis (2e segment de `content`).
SELECT 'PM3' AS mesure, COALESCE(category, 'sans_categorie') AS categorie, is_collective_procedure AS collective,
       COUNT(*) AS lignes,
       SUM(content IS NULL) AS sans_contenu,
       SUM(f LIKE 'Proc_dures collectives') AS famille_procedures_collectives,
       SUM(f LIKE 'D_p_ts des comptes') AS famille_depots_comptes,
       SUM(f LIKE 'Modifications diverses') AS famille_modifications,
       SUM(f LIKE 'Radiations') AS famille_radiations,
       SUM(f LIKE 'Cr_ations') AS famille_creations,
       SUM(f LIKE 'Ventes et cessions') AS famille_ventes_cessions,
       SUM(f LIKE 'Immatriculations') AS famille_immatriculations,
       SUM(f LIKE 'Proc_dures de conciliation' OR f LIKE 'Proc_dures de r_tablissement professionnel') AS famille_conciliation_retablissement,
       MIN(created_at) AS premiere_creation, MAX(created_at) AS derniere_creation
FROM (
    SELECT category, is_collective_procedure, content, created_at,
           SUBSTRING_INDEX(SUBSTRING_INDEX(content, ' | ', 2), ' | ', -1) AS f
    FROM bodacc_announcements
) t
GROUP BY category, is_collective_procedure
ORDER BY category, is_collective_procedure;

-- PM4 (Q6, Q9) Créations par mois, entreprise au SIREN vide et `other` à part.
SELECT 'PM4' AS mesure, DATE_FORMAT(a.created_at, '%Y-%m') AS mois_creation, COUNT(*) AS lignes,
       SUM(a.category = 'other') AS other_, SUM(a.is_collective_procedure = 1) AS collectives,
       SUM(a.category IS NULL) AS sans_categorie, SUM(c.siren = '' OR c.siren IS NULL) AS entreprise_siren_vide
FROM bodacc_announcements a
JOIN companies c ON c.id = a.company_id
GROUP BY mois_creation
ORDER BY mois_creation;

-- PM5 (Q9) Jeu « plan de cession » du Module Vendeur et du badge (même filtre que
-- `VendeurRepository::buildAnnoncesBaseSet()`).
SELECT 'PM5' AS mesure, COUNT(*) AS lignes, COUNT(DISTINCT ba.external_id) AS external_ids, COUNT(DISTINCT c.siren) AS sirens,
       SUM(c.id IS NULL) AS entreprise_retiree, SUM(c.siren = '') AS entreprise_siren_vide,
       SUM(ba.category = 'other') AS other_, SUM(ba.date < CURDATE() - INTERVAL 2 YEAR) AS plus_de_2_ans,
       SUM(ba.date < CURDATE() - INTERVAL 5 YEAR) AS plus_de_5_ans, SUM(ba.created_at >= '2026-04-01') AS creees_depuis_2026_04
FROM bodacc_announcements ba
LEFT JOIN companies c ON c.id = ba.company_id AND c.deleted_at IS NULL
WHERE ba.content LIKE '%plan de cession%';

-- PM6 (Q6, Q8) Raisons de difficulté par génération de l'écrivain (`source_type`), raison et confiance.
SELECT 'PM6' AS mesure, source_type AS generation, reason, confidence, COUNT(*) AS lignes,
       COUNT(DISTINCT company_id) AS entreprises, MIN(created_at) AS premiere, MAX(created_at) AS derniere
FROM difficulty_reasons
GROUP BY source_type, reason, confidence
ORDER BY source_type, lignes DESC;

-- PM7 (Q7, Q8) Événements de la timeline par type, avec tribunal et RG dans `details`.
SELECT 'PM7' AS mesure, event_type, COUNT(*) AS evenements, COUNT(DISTINCT company_id) AS entreprises,
       SUM(details LIKE '%Tribunal:%') AS avec_tribunal, SUM(details LIKE '%RG:%') AS avec_rg,
       MIN(created_at) AS premiere, MAX(created_at) AS derniere
FROM procedure_timeline
GROUP BY event_type
ORDER BY evenements DESC;

-- PM8a (Q5, Q8) Journaux des deux enrichisseurs sur 30 jours, par statut ; le message d'erreur ne
-- sort pas, seulement des drapeaux.
SELECT 'PM8a' AS mesure, source_type, status, COUNT(*) AS journaux, COUNT(DISTINCT company_id) AS entreprises,
       COUNT(DISTINCT DATE(created_at)) AS jours,
       SUM(error_message LIKE '%Data truncated for column%reason%') AS echec_enum_reason,
       SUM(error_message LIKE 'Aucune annonce BODACC en base%') AS sans_annonce_avec_contenu,
       SUM(error_message LIKE 'No timeline events%') AS sans_evenement,
       SUM(records_updated > 0) AS avec_mise_a_jour,
       MIN(created_at) AS premier, MAX(created_at) AS dernier
FROM enrichment_logs
WHERE created_at >= NOW() - INTERVAL 30 DAY AND source_type IN ('boamp', 'legifrance')
GROUP BY source_type, status
ORDER BY source_type, status;

-- PM8b (Q2, Q8) Échecs d'ENUM de `enrich:legifrance`, toutes dates (`logs:purge` ne garde, après
-- 30 jours, que le dernier journal par entreprise et par source).
SELECT 'PM8b' AS mesure, COUNT(*) AS journaux, COUNT(DISTINCT company_id) AS entreprises,
       MIN(created_at) AS premier, MAX(created_at) AS dernier
FROM enrichment_logs
WHERE source_type = 'legifrance' AND status = 'failed' AND error_message LIKE '%Data truncated for column%reason%';

-- PM9 (Q5) Détections et synchronisations du scan BODACC par mois.
SELECT 'PM9' AS mesure, DATE_FORMAT(started_at, '%Y-%m') AS mois, COUNT(*) AS scans,
       ROUND(AVG(sirens_detected)) AS sirens_detectes_moyenne, SUM(companies_synced) AS entreprises_synchronisees,
       SUM(companies_synced = 0) AS scans_sans_synchro, MIN(started_at) AS premier, MAX(started_at) AS dernier
FROM scan_histories
GROUP BY mois
ORDER BY mois;

-- Ajouts de la fusion (AJ1 à AJ3), testés sur dev en 2.9 s.
-- AJ1 (Q8, Q9) Procédures collectives rangées seulement chez l'entreprise au SIREN vide : leur SIREN
-- (lu dans `listepersonnes`) est-il dans `companies` ?
SELECT 'AJ1' AS mesure,
       CASE WHEN x.siren_annonce IS NULL THEN 'siren_illisible'
            WHEN c.id IS NULL THEN 'entreprise_absente'
            WHEN c.is_target = 1 THEN 'entreprise_presente_cible'
            ELSE 'entreprise_presente_non_cible' END AS etat,
       COUNT(*) AS annonces, COUNT(DISTINCT x.siren_annonce) AS sirens
FROM (
    SELECT REPLACE(JSON_UNQUOTE(JSON_EXTRACT(SUBSTRING_INDEX(a.content, ' | ', -1),
           '$.personne.numeroImmatriculation.numeroIdentification')), ' ', '') AS siren_annonce
    FROM bodacc_announcements a
    JOIN companies v ON v.id = a.company_id AND (v.siren = '' OR v.siren IS NULL)
    WHERE a.is_collective_procedure = 1
      AND JSON_VALID(SUBSTRING_INDEX(a.content, ' | ', -1))
      AND NOT EXISTS (SELECT 1 FROM bodacc_announcements b WHERE b.external_id = a.external_id AND b.company_id <> a.company_id)
) x
LEFT JOIN companies c ON c.siren = x.siren_annonce AND c.deleted_at IS NULL
GROUP BY etat
ORDER BY etat;

-- AJ2 (Q9) Nombre de raisons par entreprise, par génération (la valorisation retire 5 % par raison).
SELECT 'AJ2' AS mesure, generation, nb_raisons, COUNT(*) AS entreprises
FROM (
    SELECT company_id, MIN(source_type) AS generation, COUNT(*) AS nb_raisons
    FROM difficulty_reasons
    WHERE deleted_at IS NULL
    GROUP BY company_id
) t
GROUP BY generation, nb_raisons
ORDER BY generation, nb_raisons;

-- AJ3 (Q5) Entreprises traitées avec succès puis touchées par une nouvelle annonce, jamais reprises sans --force.
SELECT 'AJ3' AS mesure, l.source_type, COUNT(*) AS entreprises_traitees,
       SUM(a.derniere_annonce > l.premier_succes) AS annonce_arrivee_apres,
       SUM(a.derniere_collective > l.premier_succes) AS collective_arrivee_apres
FROM (
    SELECT company_id, source_type, MIN(created_at) AS premier_succes
    FROM enrichment_logs
    WHERE source_type IN ('boamp', 'legifrance') AND status = 'success'
    GROUP BY company_id, source_type
) l
JOIN (
    SELECT company_id, MAX(created_at) AS derniere_annonce,
           MAX(IF(is_collective_procedure = 1, created_at, NULL)) AS derniere_collective
    FROM bodacc_announcements
    GROUP BY company_id
) a ON a.company_id = l.company_id
JOIN companies c ON c.id = l.company_id AND c.deleted_at IS NULL
GROUP BY l.source_type;
