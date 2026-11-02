-- Complément de l'audit des tables des entreprises (D1d, #289), demandé par la relecture neutre
-- (étape 10 du ticket, sections « Relecture neutre du 2026-10-24 » et Q10 des fichiers de
-- `database/audit/preuves/`). En lecture seule.
--
-- Mesures GE1, GE1b, EF1, IR1, LI1, IX1, IX2, VA1, OF4 et JL3 ; chaque ligne commence par le nom de
-- sa mesure. Aucune valeur de texte des données ne sort : comptes, dates, noms de tables et
-- d'index, et les codes fixés par l'application (`source`, `source_type`).
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-entreprises-relecture.sql > database/audit/complement-entreprises-relecture-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-entreprises-relecture.sql
--
-- Coût : EF1 est la plus lourde, trois sous-requêtes par entreprise à effectif 0 sur `bodacc_scan`
-- (1497024 lignes, 14163 Mo en prod) par son index `siren` : 56 s sur dev (1404135 lignes
-- `bodacc_scan`, 152455 entreprises à 0 ; 241127 en prod). GE1, IR1, LI1 lisent `companies`, VA1
-- `company_valuations`, OF4 et JL3 tout `enrichment_logs` ; IX1 et IX2 lisent les statistiques du
-- serveur. Sur dev, le 2026-10-24 : environ 66 s au premier passage, 19 s au second.
-- La lancer hors des crons qui écrivent `companies`, `bodacc_scan`, `company_officers`,
-- `financial_data`, `company_valuations` et `enrichment_logs` (`bootstrap/app.php`), par exemple un
-- jour de semaine autre que le lundi, entre 09:00 et 10:45 (heure de Paris).
-- Lancée en prod le 2026-10-24 (samedi) de 13:17:51 à 13:19:15 (heure de Paris), hors de ce créneau,
-- à la demande de l'utilisateur, pendant que `enrich:annuaire` de 12:00 pouvait encore écrire.

SET SESSION TRANSACTION READ ONLY;
SET SESSION information_schema_stats_expiry = 0;

-- GE1 (companies, défaut (12)) Géocodage des cibles, seules montrées par les cartes, et des autres.
SELECT 'GE1' AS mesure, is_target, COUNT(*) AS lignes, SUM(latitude IS NOT NULL) AS geocodees,
       SUM(latitude IS NULL AND address IS NOT NULL AND address <> ''
           AND postal_code IS NOT NULL AND postal_code <> '') AS a_geocoder
FROM companies
WHERE deleted_at IS NULL
GROUP BY is_target
ORDER BY is_target;

-- GE1b (companies, défaut (12)) Vendeurs de la population (is_patrimonial = 0) : la carte du module
-- Vendeur place chacun aux coordonnées de son entreprise (VendeurRepository::getVendeurCompaniesMap).
SELECT 'GE1b' AS mesure, COUNT(*) AS vendeurs_avec_entreprise, SUM(c.latitude IS NOT NULL) AS geocodes,
       SUM(c.latitude IS NULL AND c.address IS NOT NULL AND c.address <> ''
           AND c.postal_code IS NOT NULL AND c.postal_code <> '') AS a_geocoder
FROM vendeur_potentiels vp
JOIN companies c ON c.siren = vp.siren AND c.deleted_at IS NULL
WHERE vp.is_patrimonial = 0;

-- EF1 (companies, défaut (5)) Effectif à 0 : part « aucun salarié » (tranche SIRENE NN ou 00 dans
-- bodacc_scan), part salariée, part sans tranche connue, par source et cible. Lourde : trois EXISTS
-- par ligne à 0 sur bodacc_scan (56 s sur dev).
SELECT 'EF1' AS mesure, c.source, c.is_target, COUNT(*) AS effectifs_0,
       SUM(EXISTS (SELECT 1 FROM bodacc_scan b WHERE b.siren = c.siren AND b.tranche_effectif IN ('NN', '00'))) AS tranche_sirene_nn_ou_00,
       SUM(EXISTS (SELECT 1 FROM bodacc_scan b WHERE b.siren = c.siren AND b.tranche_effectif REGEXP '^(0[1-3]|[1-5][0-9])$')) AS tranche_sirene_salariee,
       SUM(NOT EXISTS (SELECT 1 FROM bodacc_scan b WHERE b.siren = c.siren AND b.tranche_effectif IS NOT NULL AND b.tranche_effectif <> '')) AS sans_tranche_sirene,
       SUM(c.status IN ('O', 'P')) AS ecrit_en_dernier_par_insee
FROM companies c
WHERE c.deleted_at IS NULL AND c.effectifs = 0
GROUP BY c.source, c.is_target
ORDER BY c.source, c.is_target;

-- IR1 (companies, chantier B1) Ce qu'inpi_raw est seul à garder : dates de naissance sans dirigeant
-- daté dans company_officers, pouvoirs au-delà du seul dirigeant `inpi` écrit.
SELECT 'IR1' AS mesure, COUNT(*) AS avec_inpi_raw, SUM(c.is_target) AS cibles,
       SUM(JSON_SEARCH(c.inpi_raw, 'one', '%', NULL, '$**.dateDeNaissance') IS NOT NULL) AS avec_date_naissance,
       SUM(JSON_SEARCH(c.inpi_raw, 'one', '%', NULL, '$**.dateDeNaissance') IS NOT NULL
           AND NOT EXISTS (SELECT 1 FROM company_officers o WHERE o.company_id = c.id AND o.birth_date IS NOT NULL)) AS date_seulement_dans_inpi_raw,
       SUM(JSON_SEARCH(c.inpi_raw, 'one', '%', NULL, '$**.dateDeNaissance') IS NOT NULL AND c.is_target = 1
           AND NOT EXISTS (SELECT 1 FROM company_officers o WHERE o.company_id = c.id AND o.birth_date IS NOT NULL AND o.is_active = 1)) AS cibles_age_seulement_dans_inpi_raw,
       SUM(COALESCE(JSON_LENGTH(c.inpi_raw, '$.personneMorale.composition.pouvoirs'), 0)) AS pouvoirs,
       SUM(COALESCE(JSON_LENGTH(c.inpi_raw, '$.personneMorale.composition.pouvoirs'), 0) > 1) AS plusieurs_pouvoirs,
       (SELECT COUNT(*) FROM company_officers o JOIN companies c2 ON c2.id = o.company_id
         WHERE o.source = 'inpi' AND c2.inpi_raw IS NOT NULL AND c2.deleted_at IS NULL) AS dirigeants_inpi
FROM companies c
WHERE c.inpi_raw IS NOT NULL AND c.deleted_at IS NULL;

-- LI1 (companies, chantier B1) Les colonnes listing_* sont-elles une copie de la table listings ?
SELECT 'LI1' AS mesure, COUNT(*) AS avec_annonce,
       SUM(EXISTS (SELECT 1 FROM listings l WHERE l.siren = c.siren)) AS siren_dans_listings,
       SUM(EXISTS (SELECT 1 FROM listings l WHERE l.siren = c.siren AND l.url = c.listing_url
                     AND l.source = c.listing_source AND l.prix_demande <=> c.listing_prix_demande
                     AND l.motif_cession <=> c.listing_motif)) AS memes_valeurs_hors_date,
       SUM(EXISTS (SELECT 1 FROM listings l WHERE l.siren = c.siren AND l.is_active = 1)) AS annonce_active,
       MIN(c.listing_detected_at) AS premiere_detection, MAX(c.listing_detected_at) AS derniere_detection
FROM companies c
WHERE c.deleted_at IS NULL AND c.listing_source IS NOT NULL;

-- IX1 (chantiers B1 de companies, company_officers, financial_data, enrichment_logs) Taille de
-- chaque index, en pages allouées (statistiques persistantes, date de dernière mise à jour).
SELECT 'IX1' AS mesure, s.table_name, s.index_name,
       ROUND(s.stat_value * @@innodb_page_size / 1048576, 2) AS mo, s.last_update
FROM mysql.innodb_index_stats s
WHERE s.database_name = DATABASE()
  AND s.table_name IN ('enrichment_logs', 'financial_data', 'companies', 'company_officers')
  AND s.stat_name = 'size'
ORDER BY s.table_name, s.index_name;

-- IX2 (mêmes chantiers) Taille, place libre dans le fichier de la table, date de création et
-- versions de ligne laissées par les ALTER … INSTANT (MySQL refuse INSTANT au-delà de 64).
SELECT 'IX2' AS mesure, t.table_name, t.table_rows,
       ROUND(t.data_length / 1048576, 2) AS donnees_mo, ROUND(t.index_length / 1048576, 2) AS index_mo,
       ROUND(t.data_free / 1048576, 2) AS libre_mo, t.create_time, i.TOTAL_ROW_VERSIONS AS versions_instant
FROM information_schema.tables t
LEFT JOIN information_schema.innodb_tables i ON i.NAME = CONCAT(t.table_schema, '/', t.table_name)
WHERE t.table_schema = DATABASE()
  AND t.table_name IN ('enrichment_logs', 'financial_data', 'companies', 'company_officers',
                       'company_documents', 'data_coverage_stats')
ORDER BY t.table_name;

-- VA1 (financial_data, chantier B1) Valorisations par les effectifs qui ont des comptes : celles
-- que change le retrait du malus de liquidité ; les non-cibles ne sont pas recalculées par le cron.
SELECT 'VA1' AS mesure, (c.is_target = 1 AND c.deleted_at IS NULL) AS cible, COUNT(*) AS valorisations,
       SUM(JSON_CONTAINS(v.methods_used, '"Multiples d''effectifs"')) AS par_effectifs,
       SUM(JSON_CONTAINS(v.methods_used, '"Multiples d''effectifs"')
           AND EXISTS (SELECT 1 FROM financial_data f WHERE f.company_id = c.id)) AS par_effectifs_avec_comptes,
       MIN(v.updated_at) AS plus_ancienne_maj, MAX(v.updated_at) AS plus_recente_maj
FROM company_valuations v
JOIN companies c ON c.id = v.company_id
GROUP BY cible
ORDER BY cible;

-- OF4 (company_officers, défaut (8)) Entreprises dont le dernier succès Annuaire précède l'écriture
-- des dirigeants (commit c417ade, 2026-03-25 20:50:48 UTC ; premier dirigeant `annuaire` écrit,
-- lu dans la table) et qui n'ont aucun dirigeant `annuaire`.
SELECT 'OF4' AS mesure,
       CASE WHEN l.dernier_succes < '2026-03-25 20:50:48' THEN 'avant_commit'
            WHEN l.dernier_succes < (SELECT MIN(created_at) FROM company_officers WHERE source = 'annuaire') THEN 'avant_premier_dirigeant'
            ELSE 'apres' END AS periode,
       COUNT(*) AS entreprises, SUM(o.company_id IS NULL) AS sans_dirigeant_annuaire,
       SUM(o.company_id IS NULL AND c.is_target = 1) AS dont_cibles,
       SUM(o.company_id IS NULL AND NOT EXISTS (SELECT 1 FROM company_officers x WHERE x.company_id = c.id)) AS sans_aucun_dirigeant
FROM (SELECT company_id, MAX(created_at) AS dernier_succes FROM enrichment_logs
      WHERE source_type = 'annuaire' AND status = 'success' GROUP BY company_id) l
JOIN companies c ON c.id = l.company_id AND c.deleted_at IS NULL
LEFT JOIN (SELECT DISTINCT company_id FROM company_officers WHERE source = 'annuaire') o ON o.company_id = l.company_id
GROUP BY periode
ORDER BY periode;

-- JL3 (enrichment_logs, « N'en fait pas partie » du chantier) Plancher de la table : couples
-- (entreprise, source), dont la purge garde toujours le dernier journal.
SELECT 'JL3' AS mesure, source_type, COUNT(DISTINCT company_id) AS couples
FROM enrichment_logs
GROUP BY source_type
ORDER BY source_type;
