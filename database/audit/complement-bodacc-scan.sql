-- Complément de l'audit de bodacc_scan (D1c), en lecture seule.
--
-- Mesures P1 à P7, chaque ligne commence par le nom de sa mesure. Aucune valeur de texte des
-- données ne sort : comptes, dates, une empreinte numérique. Détail et valeurs de dev de
-- comparaison : `database/audit/preuves/bodacc_scan.md`.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-bodacc-scan.sql > database/audit/complement-bodacc-scan-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-bodacc-scan.sql
--
-- Coût : P2 lit toute la table (14163 Mo en prod) et ses JSON, et garde jusqu'à sa fin un verrou
-- sur sa structure ; P3, P4c et P7 lisent une partie de la table ; P1, P5 et P6 ne lisent que des
-- index ou information_schema. La lancer hors de 00:30-01:00 (`vendeur:rebuild-potentiels`), de
-- 21:00-21:30 (`bodacc:scan-year`), hors déploiement.

SET SESSION TRANSACTION READ ONLY;
SELECT 'P1' AS mesure, scan_year, MONTH(date_publication) AS mois, type_annonce,
       COUNT(*) AS lignes, COUNT(DISTINCT date_publication) AS jours,
       MIN(DAY(date_publication)) AS premier_jour, MAX(DAY(date_publication)) AS dernier_jour
FROM bodacc_scan
WHERE scan_year IN (2025, 2026)
GROUP BY scan_year, mois, type_annonce
ORDER BY scan_year, mois, type_annonce;

SELECT 'P2' AS mesure, scan_year,
  COUNT(*) AS lignes,
  SUM(enriched_at IS NULL) AS non_enrichies,
  SUM(JSON_CONTAINS_PATH(sirene_raw, 'one', '$.uniteLegale')) AS sirene_valide,
  SUM(JSON_CONTAINS_PATH(sirene_raw, 'one', '$.http_status_code')) AS sirene_erreur,
  SUM(JSON_EXTRACT(sirene_raw, '$.http_status_code') = 429) AS sirene_429,
  SUM(JSON_CONTAINS_PATH(sirene_raw, 'one', '$.http_status_code') AND (code_naf IS NULL OR code_naf = '')) AS erreur_sans_naf,
  MIN(IF(JSON_CONTAINS_PATH(sirene_raw, 'one', '$.http_status_code'), enriched_at, NULL)) AS erreur_enrichie_min,
  MAX(IF(JSON_CONTAINS_PATH(sirene_raw, 'one', '$.http_status_code'), enriched_at, NULL)) AS erreur_enrichie_max,
  SUM(raison_sociale IS NULL) AS nom_null,
  SUM(raison_sociale = '') AS nom_vide,
  SUM(raison_sociale = '' AND JSON_CONTAINS_PATH(sirene_raw, 'one', '$.uniteLegale')) AS nom_vide_reponse_valide,
  SUM(code_naf IS NULL OR code_naf = '') AS naf_vide,
  SUM(forme_juridique IS NULL OR forme_juridique = '') AS forme_vide,
  SUM(enriched_at IS NOT NULL AND updated_at > enriched_at AND forme_juridique IS NULL) AS videes_apres_enrichissement,
  SUM(JSON_CONTAINS_PATH(sirene_raw, 'one', '$.uniteLegale') AND forme_juridique IS NULL) AS reponse_valide_forme_vide,
  SUM(COALESCE(NULLIF(TRIM(raison_sociale), ''), JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.denomination')),
      JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.nomprenom')),
      JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].denominationUniteLegale')),
      JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].nomUniteLegale'))) = 'null') AS nom_affiche_null,
  SUM(COALESCE(NULLIF(TRIM(raison_sociale), ''), JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.denomination')),
      JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.nomprenom')),
      JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].denominationUniteLegale')),
      JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].nomUniteLegale'))) IS NULL) AS nom_affiche_absent,
  SUM(type_annonce = 'cession_fonds' AND cession_type = 'unknown') AS cessions_non_classees,
  SUM(fonction_dirigeant REGEXP '^[0-9]+$') AS fonction_en_code,
  SUM(nom_dirigeant IS NOT NULL AND inpi_enriched_at IS NULL) AS dirigeant_sans_date_inpi,
  SUM(type_annonce = 'cession_fonds' AND sous_type NOT IN ('rectificatif', 'annulation') AND code_postal LIKE '20%') AS cessions_corse,
  SUM(type_annonce = 'cession_fonds' AND sous_type NOT IN ('rectificatif', 'annulation') AND (code_postal LIKE '97%' OR code_postal LIKE '98%')) AS cessions_outre_mer
FROM bodacc_scan
GROUP BY scan_year WITH ROLLUP;

SELECT 'P3a' AS mesure, DATE_FORMAT(date_publication, '%Y-%m') AS mois, COUNT(*) AS videes,
       SUM(code_naf IS NOT NULL AND code_naf <> '') AS naf_revenu, SUM(date_creation_entreprise IS NULL) AS creation_vide,
       MIN(updated_at) AS reecrite_min, MAX(updated_at) AS reecrite_max
FROM bodacc_scan
WHERE scan_year >= 2025 AND enriched_at IS NOT NULL AND updated_at > enriched_at AND forme_juridique IS NULL
GROUP BY mois ORDER BY mois;
SELECT 'P3b' AS mesure, DATE(updated_at) AS jour, COUNT(*) AS videes
FROM bodacc_scan
WHERE scan_year >= 2025 AND enriched_at IS NOT NULL AND updated_at > enriched_at AND forme_juridique IS NULL
GROUP BY jour ORDER BY jour;

-- P4a : la reconstruction tourne-t-elle, échoue-t-elle, ou n'est-elle jamais lancée (une tâche sautée n'écrit rien) ?
SELECT 'P4a' AS mesure, DATE(ran_at) AS jour, SUM(status = 'success') AS succes, SUM(status = 'failed') AS echecs,
       MAX(runtime_ms) AS duree_ms_max
FROM cron_runs
WHERE command = 'vendeur:rebuild-potentiels' AND ran_at >= '2026-08-25'
GROUP BY jour ORDER BY jour;
-- P4b : une insertion de la reconstruction est-elle en cours (bloquée) au moment de la mesure ?
SELECT 'P4b' AS mesure, COUNT(*) AS insertions_en_cours, MAX(time) AS plus_ancienne_s
FROM information_schema.PROCESSLIST
WHERE info LIKE 'INSERT INTO vendeur_potentiels_new%';
-- P4c : valeurs qui feraient échouer l'insertion en mode strict (nom > 255, naissance > 7 caractères ou dans le futur)
SELECT 'P4c' AS mesure, COUNT(*) AS modifications_fenetre,
  SUM(CHAR_LENGTH(COALESCE(NULLIF(TRIM(raison_sociale), ''), NULLIF(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.commercant')), ''),
      JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.denomination')))) > 255) AS nom_trop_long,
  MAX(CHAR_LENGTH(COALESCE(NULLIF(TRIM(raison_sociale), ''), NULLIF(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.commercant')), ''),
      JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.denomination'))))) AS nom_longueur_max,
  MIN(IF(CHAR_LENGTH(COALESCE(NULLIF(TRIM(raison_sociale), ''), NULLIF(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.commercant')), ''),
      JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.denomination')))) > 255, created_at, NULL)) AS nom_trop_long_cree_min,
  MAX(CHAR_LENGTH(date_naissance_dirigeant)) AS naissance_longueur_max,
  SUM(date_naissance_dirigeant REGEXP '^20(2[7-9])-') AS naissance_future
FROM bodacc_scan
WHERE type_annonce = 'modification' AND scan_year IN (2022, 2023, 2024, 2025, 2026)
  AND date_publication >= DATE_SUB(NOW(), INTERVAL 24 MONTH);

SELECT 'P5a' AS mesure, DATE(inpi_enriched_at) AS jour, COUNT(DISTINCT siren) AS sirens_inpi, COUNT(*) AS lignes_inpi
FROM bodacc_scan
WHERE inpi_enriched_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
GROUP BY jour ORDER BY jour;
SELECT 'P5b' AS mesure, DATE(enriched_at) AS jour, COUNT(*) AS lignes_sirene
FROM bodacc_scan
WHERE enriched_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
GROUP BY jour ORDER BY jour;

SELECT 'P6' AS mesure, COUNT(DISTINCT index_name) AS index_n, COUNT(*) AS paires,
       SUM(CRC32(CONCAT(index_name, ':', seq_in_index, ':', column_name, ':', non_unique))) AS empreinte
FROM information_schema.STATISTICS
WHERE table_schema = DATABASE() AND table_name = 'bodacc_scan';

SELECT 'P7a' AS mesure, COUNT(*) AS vendeurs_sans_naf,
  SUM(EXISTS (SELECT 1 FROM bodacc_scan m WHERE m.siren = vp.siren AND m.type_annonce = 'modification'
      AND m.date_publication >= DATE_SUB(vp.rebuilt_at, INTERVAL 24 MONTH) AND m.created_at < vp.rebuilt_at AND m.enriched_at < vp.rebuilt_at
      AND JSON_UNQUOTE(JSON_EXTRACT(m.sirene_raw, '$.uniteLegale.periodesUniteLegale[0].activitePrincipaleUniteLegale')) REGEXP '^[0-9]{2}[.][0-9]{2}[A-Z]$')) AS naf_connu_avant_reconstruction
FROM vendeur_potentiels vp
WHERE vp.code_naf IS NULL;
SELECT 'P7b' AS mesure, COUNT(*) AS sci_non_patrimoniales FROM (
  SELECT vp.siren FROM vendeur_potentiels vp
  JOIN bodacc_scan m ON m.siren = vp.siren AND m.type_annonce = 'modification' AND m.date_publication >= DATE_SUB(vp.rebuilt_at, INTERVAL 24 MONTH)
  WHERE vp.is_patrimonial = 0
  GROUP BY vp.siren
  HAVING MAX(m.forme_juridique) IS NULL
     AND MAX(JSON_UNQUOTE(JSON_EXTRACT(m.sirene_raw, '$.uniteLegale.periodesUniteLegale[0].categorieJuridiqueUniteLegale'))) = '6540'
) t;

