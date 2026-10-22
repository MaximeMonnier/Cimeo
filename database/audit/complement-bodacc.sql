-- Complément de l'audit pour les annonces BODACC (D1c), en lecture seule.
--
-- Trois mesures, chacune un résultat :
--   1. JSON brut de `bodacc_scan` : par colonne (`bodacc_raw`, `sirene_raw`, `inpi_raw`), lignes
--      renseignées, taille totale en Mo et moyenne en Ko par ligne renseignée, en texte
--      (`LENGTH`) et en stockage (`JSON_STORAGE_SIZE`) ;
--   2. répartition de `bodacc_scan` par `type_annonce` et `scan_year` ;
--   3. recouvrement avec `bodacc_announcements`, vu de chaque côté. Une annonce de
--      `bodacc_announcements` est en double si `bodacc_scan` a une ligne de même SIREN
--      (`company_id` → `companies.siren`, lignes retirées comprises) et de même date
--      (`date_publication` = `date`). Sur une `cession_fonds`, `bodacc_scan.siren` est celui de
--      l'acquéreur : ces lignes sont comptées à part.
-- Aucune valeur de texte ne sort : comptes et tailles seulement.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-bodacc.sql > database/audit/complement-bodacc-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-bodacc.sql
--
-- Sans `-t` : sortie en colonnes séparées par des tabulations, sans cadre de tableau ; mysql met
-- une ligne d'en-tête avant chaque résultat, qui commence par `colonne`, `type_annonce`,
-- `category` puis `type_annonce`. Les mesures 3a et 3b finissent par une ligne `total`.
--
-- La mesure 1 lit toute la table `bodacc_scan` (14 Go en prod) et garde jusqu'à sa fin un verrou
-- sur sa structure : la lancer hors de 00:30 à 01:00 (`vendeur:rebuild-potentiels`,
-- `grep -n 'rebuild-potentiels' -A1 bootstrap/app.php`), hors déploiement et hors scan BODACC.

SET SESSION TRANSACTION READ ONLY;

-- 1. JSON brut, une lecture de la table pour les trois colonnes.
SELECT
    j.colonne,
    j.renseignees,
    ROUND(j.texte / 1048576, 2) AS texte_mo,
    ROUND(j.texte / NULLIF(j.renseignees, 0) / 1024, 2) AS texte_moyen_ko,
    ROUND(j.stockage / 1048576, 2) AS stockage_mo,
    ROUND(j.stockage / NULLIF(j.renseignees, 0) / 1024, 2) AS stockage_moyen_ko
FROM (
    SELECT
        COUNT(*) AS lignes,
        COUNT(bodacc_raw) AS bodacc_n, SUM(LENGTH(bodacc_raw)) AS bodacc_texte, SUM(JSON_STORAGE_SIZE(bodacc_raw)) AS bodacc_stockage,
        COUNT(sirene_raw) AS sirene_n, SUM(LENGTH(sirene_raw)) AS sirene_texte, SUM(JSON_STORAGE_SIZE(sirene_raw)) AS sirene_stockage,
        COUNT(inpi_raw) AS inpi_n, SUM(LENGTH(inpi_raw)) AS inpi_texte, SUM(JSON_STORAGE_SIZE(inpi_raw)) AS inpi_stockage
    FROM bodacc_scan
) t
CROSS JOIN LATERAL (
    SELECT 'lignes' AS colonne, t.lignes AS renseignees, NULL AS texte, NULL AS stockage
    UNION ALL SELECT 'bodacc_raw', t.bodacc_n, t.bodacc_texte, t.bodacc_stockage
    UNION ALL SELECT 'sirene_raw', t.sirene_n, t.sirene_texte, t.sirene_stockage
    UNION ALL SELECT 'inpi_raw', t.inpi_n, t.inpi_texte, t.inpi_stockage
) j;

-- 2. Répartition par type et année.
SELECT type_annonce, scan_year, COUNT(*) AS lignes
FROM bodacc_scan
GROUP BY type_annonce, scan_year
ORDER BY type_annonce, scan_year;

-- 3a. Côté `bodacc_announcements` : annonces en double, par catégorie.
-- Sans filtre `companies.deleted_at` : une annonce d'une entreprise retirée compte aussi.
SELECT
    IF(GROUPING(a.category), 'total', COALESCE(a.category, 'sans_categorie')) AS category,
    COUNT(*) AS annonces,
    SUM(c.id IS NULL) AS sans_entreprise,
    SUM(d.hors_cession) AS en_double,
    SUM(d.hors_cession = 0 AND d.cession = 1) AS en_double_cession_seule
FROM bodacc_announcements a
LEFT JOIN companies c ON c.id = a.company_id
CROSS JOIN LATERAL (
    SELECT
        EXISTS (
            SELECT 1 FROM bodacc_scan s
            WHERE s.siren = c.siren AND s.date_publication = a.date AND s.type_annonce <> 'cession_fonds'
        ) AS hors_cession,
        EXISTS (
            SELECT 1 FROM bodacc_scan s
            WHERE s.siren = c.siren AND s.date_publication = a.date AND s.type_annonce = 'cession_fonds'
        ) AS cession
) d
GROUP BY a.category WITH ROLLUP;

-- 3b. Côté `bodacc_scan` : lignes qui ont leur annonce dans `bodacc_announcements`, par type.
SELECT
    IF(GROUPING(s.type_annonce), 'total', s.type_annonce) AS type_annonce,
    COUNT(*) AS lignes,
    SUM(EXISTS (
        SELECT 1 FROM companies c
        JOIN bodacc_announcements a ON a.company_id = c.id
        WHERE c.siren = s.siren AND a.date = s.date_publication
    )) AS en_double
FROM bodacc_scan s
GROUP BY s.type_annonce WITH ROLLUP;
