-- Mesures de chaque table de la base courante, en lecture seule.
--
-- Une ligne par table : `<table>	{"lignes":…,"taille_mo":…,"colonnes":{…},"dates":{…}}`.
--   colonnes : nombre de valeurs renseignées par colonne (non nulles, et non vides pour un texte) ;
--   dates    : [min, max] de chaque colonne date, datetime ou timestamp.
-- Puis une ligne `total_tables	<N>`. Aucune valeur de texte ne sort : comptes et dates seulement.
-- Chaque table n'est lue qu'une fois ; la requête est construite depuis information_schema, une
-- table présente seulement en prod est donc mesurée aussi.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/mesures-base.sql > database/audit/mesures-prod-$(date +%F).txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/mesures-base.sql
--
-- Sans `-t` : sortie en colonnes séparées par des tabulations, sans cadre de tableau ; mysql y
-- ajoute une ligne d'en-tête `table_mesuree	mesures` avant les tables et une avant le total.
--
-- La mesure parcourt toute la base (2 à 3 minutes sur dev) et garde jusqu'à sa fin un verrou sur
-- la structure de chaque table : tout changement de structure attend, et les requêtes derrière
-- lui. La lancer quand personne n'utilise l'app, hors de 00:30 à 01:00 (`vendeur:rebuild-potentiels`,
-- `grep -n 'rebuild-potentiels' -A1 bootstrap/app.php`), hors déploiement et hors import SIRENE.

SET SESSION TRANSACTION READ ONLY;
SET SESSION information_schema_stats_expiry = 0;
SET SESSION group_concat_max_len = 16777216;

-- Par table : un SELECT qui compte toutes les colonnes en une lecture, puis UNION ALL de ces SELECT.
SET @mesures = (
    SELECT CONCAT(
        GROUP_CONCAT(
            CONCAT(
                'SELECT ', QUOTE(m.table_name), ' AS table_mesuree, ',
                'CONCAT(''{"lignes":'', COUNT(*), '',"taille_mo":', m.taille_mo,
                ',"colonnes":{'', CONCAT_WS('','', ', m.colonnes, '), ''},"dates":{'', ',
                COALESCE(CONCAT('CONCAT_WS('','', ', m.dates, ')'), ''''''),
                ', ''}}'') AS mesures FROM ', m.ident
            )
            ORDER BY m.table_name SEPARATOR ' UNION ALL '
        ),
        ' ORDER BY table_mesuree'
    )
    FROM (
        SELECT
            t.table_name,
            CONCAT('`', REPLACE(t.table_name, '`', '``'), '`') AS ident,
            ROUND((t.data_length + t.index_length) / 1048576, 2) AS taille_mo,
            -- "<col>":COUNT(<col>), ou COUNT(NULLIF(<col>, '')) pour un texte
            GROUP_CONCAT(
                CONCAT(
                    'CONCAT(', QUOTE(CONCAT(JSON_QUOTE(c.column_name), ':')), ', COUNT(',
                    IF(
                        c.data_type IN ('char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext'),
                        CONCAT('NULLIF(`', REPLACE(c.column_name, '`', '``'), '`, '''')'),
                        CONCAT('`', REPLACE(c.column_name, '`', '``'), '`')
                    ),
                    '))'
                )
                ORDER BY c.ordinal_position SEPARATOR ', '
            ) AS colonnes,
            -- "<col>":["<min>","<max>"], null sur une table vide ; NULL sans colonne date
            GROUP_CONCAT(
                IF(
                    c.data_type IN ('date', 'datetime', 'timestamp'),
                    CONCAT(
                        'CONCAT(', QUOTE(CONCAT(JSON_QUOTE(c.column_name), ':[')),
                        ', COALESCE(JSON_QUOTE(CAST(MIN(`', REPLACE(c.column_name, '`', '``'), '`) AS CHAR)), ''null''), '','', ',
                        'COALESCE(JSON_QUOTE(CAST(MAX(`', REPLACE(c.column_name, '`', '``'), '`) AS CHAR)), ''null''), '']'')'
                    ),
                    NULL
                )
                ORDER BY c.ordinal_position SEPARATOR ', '
            ) AS dates
        FROM information_schema.tables t
        JOIN information_schema.columns c
            ON c.table_schema = t.table_schema AND c.table_name = t.table_name
        WHERE t.table_schema = DATABASE() AND t.table_type = 'BASE TABLE'
        GROUP BY t.table_name, t.data_length, t.index_length
    ) m
);

PREPARE mesures FROM @mesures;
EXECUTE mesures;
DEALLOCATE PREPARE mesures;

SELECT 'total_tables' AS table_mesuree, COUNT(*) AS mesures
FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE';
