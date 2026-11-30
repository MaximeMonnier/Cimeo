-- Échantillon du lot 6 (étude des sources, #470, #471, #472) : 400 cibles et 400 vendeurs, en
-- lecture seule. Les SIREN ne sont jamais versionnés : la sortie s'écrit dans
-- `storage/app/audit/`, que `storage/app/.gitignore` ignore.
--
-- Populations, celles de MS1 et MS2 (`database/audit/mesures-sources.sql`) : cibles = `companies`
-- non supprimées, `is_target = 1` ; vendeurs = `vendeur_potentiels`, `is_patrimonial = 0`. SIREN de
-- 9 chiffres seulement. Ordre fixe et reproductible : `MD5(CONCAT(siren, 'lot6'))`, qui existe
-- aussi sous PostgreSQL ; deux tirages sur la même base rendent les mêmes SIREN. Les deux tirages
-- sont indépendants : un SIREN cible et vendeur peut sortir dans les deux (3 sur la prod, le
-- 2026-11-25).
--
-- Sortie : une ligne `<population>\t<siren>` par SIREN, `<population>` à `cible` ou `vendeur`,
-- sans ligne de titres (`mysql -N`).
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt (`mkdir -p storage/app/audit`
-- d'abord) :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql -N --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/echantillon-sources.sql > storage/app/audit/echantillon-sources-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql -N --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/echantillon-sources.sql > storage/app/audit/echantillon-sources-dev.txt
--
-- Coût : un parcours des cibles par l'index `is_target` et un de `vendeur_potentiels`, chacun
-- trié sur le hachage.
--
-- Créneau : celui de `database/audit/mesures-sources.sql` (hors de 00:00 à la fin de la chaîne de
-- nuit, heure de Paris) ; lancé pendant l'un de ces passages, le tirage peut différer d'un autre :
-- le dire sous la mesure qui l'emploie (règle 8 de `database/audit/METHODE.md`).

SET SESSION TRANSACTION READ ONLY;
SET NAMES utf8mb4;

(SELECT 'cible' AS population, c.siren
 FROM companies c
 WHERE c.is_target = 1 AND c.deleted_at IS NULL AND c.siren REGEXP '^[0-9]{9}$'
 ORDER BY MD5(CONCAT(c.siren, 'lot6'))
 LIMIT 400)
UNION ALL
(SELECT 'vendeur' AS population, v.siren
 FROM vendeur_potentiels v
 WHERE v.is_patrimonial = 0 AND v.siren REGEXP '^[0-9]{9}$'
 ORDER BY MD5(CONCAT(v.siren, 'lot6'))
 LIMIT 400);
