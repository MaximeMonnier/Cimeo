-- Remesure, avant le nettoyage du lot B1 (#312), de chaque objet que le lot retire ; en lecture seule.
--
-- Sortie sans en-tête (`-N`), une ligne par objet, colonnes séparées par des tabulations ; la
-- première colonne est la famille de mesure :
--   RB1 <table>              <lignes>                       tables à supprimer ;
--   RB2 <table.colonne>      <valeurs renseignées>          colonnes à retirer (non nulles, et non
--                                                           vides pour un texte ou un ENUM) ;
--   RB3 <table.index>        <taille Mo>                    index à retirer : `absent` si l'index
--                                                           n'existe pas, `sans_stats` s'il existe
--                                                           sans statistique InnoDB ;
--   RB4 <table>              <lignes à purger> <en tout>    purges régulières ;
--   RB5 <contrainte>         <table> <table visée>          clés étrangères qui partent des tables
--                                                           de RB1 ou de procedure_timeline.related_officer_id,
--                                                           ou qui y arrivent.
-- Aucune valeur de texte ne sort : comptes, tailles et noms d'objets seulement. Une table ou une
-- colonne absente arrête la requête sur une erreur `doesn't exist` : la fiche de `audit-base.md`
-- qui la cite ne tient plus, le ticket du lot qui la lit s'arrête.
-- RB3 lit les statistiques persistantes d'InnoDB (`mysql.innodb_index_stats`, `stat_name =
-- 'size'`, en pages de `@@innodb_page_size` octets) : la taille date du dernier recalcul des
-- statistiques de la table, rien n'est relu.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'MYSQL_PWD=\"\$MYSQL_ROOT_PASSWORD\" mysql -uroot -N \"\$MYSQL_DATABASE\"'" < database/audit/remesure-b1.sql > database/audit/remesure-b1-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$MYSQL_DATABASE" -N' < database/audit/remesure-b1.sql
--
-- Coût : une lecture entière de companies (411143 lignes, 260 Mo le 2026-10-20,
-- `mesures-prod-2026-10-20.txt`), company_officers (576772 lignes, 139 Mo), procedure_timeline,
-- difficulty_reasons, bodacc_sync_queue, cron_runs et cache (moins de 150 Mo chacune), et
-- information_schema. Sur dev (cache de près de 100000 lignes) : 15 s le 2026-11-02 ; en prod
-- (cache de 37218 lignes le 2026-11-02), non chronométré. Créneau : hors de 00:30 à 01:00
-- (`vendeur:rebuild-potentiels`, `grep -n 'rebuild-potentiels' -A1 bootstrap/app.php`) et hors
-- déploiement.

SET SESSION TRANSACTION READ ONLY;
SET SESSION information_schema_stats_expiry = 0;

-- RB1 : lignes des tables à supprimer.
SELECT 'RB1', 'rcs_changes_2025', COUNT(*) FROM rcs_changes_2025
UNION ALL SELECT 'RB1', 'csv_imports', COUNT(*) FROM csv_imports
UNION ALL SELECT 'RB1', 'company_documents', COUNT(*) FROM company_documents
UNION ALL SELECT 'RB1', 'data_coverage_stats', COUNT(*) FROM data_coverage_stats;

-- RB2 : valeurs renseignées des colonnes à retirer, une lecture par table (CTE matérialisée une fois).
WITH
    pt AS (
        SELECT
            COUNT(NULLIF(procedure_type, '')) AS procedure_type,
            COUNT(related_officer_id) AS related_officer_id,
            COUNT(NULLIF(source_url, '')) AS source_url
        FROM procedure_timeline
    ),
    dr AS (SELECT COUNT(NULLIF(source_url, '')) AS source_url FROM difficulty_reasons),
    co AS (SELECT COUNT(NULLIF(source_url, '')) AS source_url FROM company_officers),
    c AS (
        SELECT
            COUNT(NULLIF(listing_source, '')) AS listing_source,
            COUNT(NULLIF(listing_url, '')) AS listing_url,
            COUNT(listing_detected_at) AS listing_detected_at,
            COUNT(listing_prix_demande) AS listing_prix_demande,
            COUNT(NULLIF(listing_motif, '')) AS listing_motif
        FROM companies
    )
SELECT 'RB2', 'procedure_timeline.procedure_type', procedure_type FROM pt
UNION ALL SELECT 'RB2', 'procedure_timeline.related_officer_id', related_officer_id FROM pt
UNION ALL SELECT 'RB2', 'procedure_timeline.source_url', source_url FROM pt
UNION ALL SELECT 'RB2', 'difficulty_reasons.source_url', source_url FROM dr
UNION ALL SELECT 'RB2', 'company_officers.source_url', source_url FROM co
UNION ALL SELECT 'RB2', 'companies.listing_source', listing_source FROM c
UNION ALL SELECT 'RB2', 'companies.listing_url', listing_url FROM c
UNION ALL SELECT 'RB2', 'companies.listing_detected_at', listing_detected_at FROM c
UNION ALL SELECT 'RB2', 'companies.listing_prix_demande', listing_prix_demande FROM c
UNION ALL SELECT 'RB2', 'companies.listing_motif', listing_motif FROM c;

-- RB3 : taille des index à retirer, `absent` si l'index n'existe pas.
SELECT
    'RB3',
    CONCAT(v.table_name, '.', v.index_name),
    CASE
        WHEN NOT EXISTS (
            SELECT 1 FROM information_schema.statistics s
            WHERE s.table_schema = DATABASE() AND s.table_name = v.table_name AND s.index_name = v.index_name
        ) THEN 'absent'
        WHEN st.stat_value IS NULL THEN 'sans_stats'
        ELSE ROUND(st.stat_value * @@innodb_page_size / 1048576, 2)
    END
FROM (
    SELECT 1 AS rang, 'enrichment_logs' AS table_name, 'enrichment_logs_company_id_index' AS index_name
    UNION ALL SELECT 2, 'public_contracts', 'public_contracts_siren_index'
    UNION ALL SELECT 3, 'sirene_entreprises', 'sirene_ent_famille_dept_idx'
    UNION ALL SELECT 4, 'companies', 'companies_listing_detected_idx'
) v
LEFT JOIN mysql.innodb_index_stats st
    ON st.database_name = DATABASE()
    AND st.table_name = v.table_name
    AND st.index_name = v.index_name
    AND st.stat_name = 'size'
ORDER BY v.rang;

-- RB4 : lignes à purger, puis lignes en tout.
SELECT
    'RB4', 'bodacc_sync_queue',
    COUNT(CASE WHEN status = 'processed' AND processed_at < NOW() - INTERVAL 3 MONTH THEN 1 END),
    COUNT(*)
FROM bodacc_sync_queue
UNION ALL
SELECT 'RB4', 'cron_runs', COUNT(CASE WHEN ran_at < NOW() - INTERVAL 3 MONTH THEN 1 END), COUNT(*)
FROM cron_runs
UNION ALL
SELECT 'RB4', 'cache', COUNT(CASE WHEN expiration < UNIX_TIMESTAMP() THEN 1 END), COUNT(*)
FROM cache;

-- RB5 : clés étrangères qui partent des objets retirés ou qui y arrivent.
SELECT DISTINCT 'RB5', k.constraint_name, k.table_name, k.referenced_table_name
FROM information_schema.key_column_usage k
WHERE k.table_schema = DATABASE()
    AND k.referenced_table_name IS NOT NULL
    AND (
        k.table_name IN ('rcs_changes_2025', 'csv_imports', 'company_documents', 'data_coverage_stats')
        OR k.referenced_table_name IN ('rcs_changes_2025', 'csv_imports', 'company_documents', 'data_coverage_stats')
        OR (k.table_name = 'procedure_timeline' AND k.column_name = 'related_officer_id')
    )
ORDER BY k.constraint_name;
