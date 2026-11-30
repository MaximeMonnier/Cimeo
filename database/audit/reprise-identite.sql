-- Mesure de la reprise de l'identité (J9, #438 ; ADR-013), en lecture seule, avant puis après le
-- premier chargement complet du fichier SIRENE (`identite:charger-stock-sirene`), la création des
-- entreprises en attente (`identite:creer-entreprises-en-attente`) et la suppression de la ligne
-- au SIREN vide (`identite:supprimer-siren-vide`).
--
-- Huit mesures, chacune précédée de son nom (I1 à I8). Aucune valeur de texte des données ne
-- sort. Les entreprises retirées sont comptées : le chargement réécrit aussi leur identité.
-- Sortie dans database/audit/reprise-identite-<base>-<moment>.txt, <base> `dev` ou `prod`,
-- <moment> `avant` ou `apres`.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/reprise-identite.sql > database/audit/reprise-identite-prod-avant.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/reprise-identite.sql > database/audit/reprise-identite-dev-avant.txt
--
-- Créneau : jamais de 01:15, heure de Paris, à la fin de la chaîne de nuit (`taches:enchainer nuit`,
-- voir `cron_runs`), qui écrit alors companies, bodacc_scan, rattachements_en_attente et
-- sirene_entreprises.
-- Coût : I6 lit toute la table bodacc_scan (environ 2 millions de lignes en dev, une à quelques
-- minutes) ; I8 lit tout le stock sirene_entreprises ; le reste lit companies.

SET SESSION TRANSACTION READ ONLY;

-- I1. Entreprises au SIREN vide (0 après).
SELECT 'I1' AS mesure, COUNT(*) AS siren_vide
FROM companies
WHERE siren = '';

-- I2. Entreprises à `activity` non vide (0 après : la colonne n'a plus de source).
SELECT 'I2' AS mesure, COUNT(*) AS activity_non_vide
FROM companies
WHERE activity IS NOT NULL AND activity <> '';

-- I3. Noms vides (après : seulement les noms non diffusés, écrits vides par la règle de l'ADR-013),
-- noms et codes postaux non diffusés écrits tels quels (0 après).
SELECT 'I3' AS mesure,
       SUM(CASE WHEN name IS NULL OR name = '' THEN 1 ELSE 0 END) AS nom_vide,
       SUM(CASE WHEN name IN ('[ND]', '[NON-DIFFUSIBLE]') THEN 1 ELSE 0 END) AS nom_non_diffuse,
       SUM(CASE WHEN postal_code IN ('[ND]', '[NON-DIFFUSIBLE]') THEN 1 ELSE 0 END) AS code_postal_non_diffuse
FROM companies;

-- I4. Dates de création au 1900-01-01 ou futures (0 après).
SELECT 'I4' AS mesure,
       SUM(CASE WHEN creation_date = '1900-01-01' THEN 1 ELSE 0 END) AS creation_1900,
       SUM(CASE WHEN creation_date > CURRENT_DATE THEN 1 ELSE 0 END) AS creation_future
FROM companies;

-- I5. Adresses vides chez les entreprises diffusibles (après : seulement celles dont le siège
-- n'est pas diffusé).
SELECT 'I5' AS mesure,
       SUM(CASE WHEN diffusion = 'O' THEN 1 ELSE 0 END) AS diffusibles,
       SUM(CASE WHEN diffusion = 'O' AND (address IS NULL OR address = '') THEN 1 ELSE 0 END) AS diffusibles_sans_adresse,
       SUM(CASE WHEN diffusion IS NULL THEN 1 ELSE 0 END) AS diffusion_vide
FROM companies;

-- I6. Lignes du registre de 2022 et 2023 sans identité SIRENE (après : seulement les SIREN absents
-- du fichier public de l'INSEE).
SELECT 'I6' AS mesure, scan_year, COUNT(*) AS lignes, SUM(CASE WHEN enriched_at IS NULL THEN 1 ELSE 0 END) AS sans_enriched_at
FROM bodacc_scan
WHERE scan_year IN (2022, 2023)
GROUP BY scan_year
ORDER BY scan_year;

-- I7. SIREN en attente d'entreprise du domaine procédures, dont essayés à l'INSEE (après : les
-- SIREN dont l'entreprise vient d'être créée restent comptés jusqu'à la nuit suivante, où
-- `procedures:rattacher-annonces` leur rend leurs annonces et les retire ; ne restent ensuite
-- que les SIREN introuvables).
SELECT 'I7' AS mesure,
       COUNT(*) AS en_attente,
       SUM(CASE WHEN identite_essai_le IS NOT NULL THEN 1 ELSE 0 END) AS essayes
FROM rattachements_en_attente
WHERE domaine = 'procedures';

-- I8. Stock des entreprises actives : lignes, employeurs (> 0 après), formes juridiques vides
-- (0 après), familles hors slug (0 après ; comparaison sensible à la casse, la collation de la
-- colonne ne l'étant pas), date du fichier chargé.
SELECT 'I8' AS mesure,
       COUNT(*) AS lignes,
       SUM(CASE WHEN est_employeur = 1 THEN 1 ELSE 0 END) AS employeurs,
       SUM(CASE WHEN forme_juridique IS NULL OR forme_juridique = '' THEN 1 ELSE 0 END) AS forme_juridique_vide,
       SUM(CASE WHEN famille IS NOT NULL AND NOT REGEXP_LIKE(famille, '^[a-z0-9_]+$', 'c') THEN 1 ELSE 0 END) AS famille_hors_slug,
       MIN(imported_at) AS imported_at_min,
       MAX(imported_at) AS imported_at_max
FROM sirene_entreprises;
