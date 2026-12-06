-- Remesure avant la suppression des tables de l'ancien lecteur du BODACC (#624) : scan_histories,
-- bodacc_scan_jobs, bodacc_sync_queue. En lecture seule (METHODE.md, règle 7).
--
-- Une ligne par table : nombre de lignes et dernière écriture. Un `MAX(updated_at)` postérieur au
-- 2026-11-21 (décision de #347) arrête #624 : un écrivain existe encore.
-- Aucune tâche de `bootstrap/app.php` n'écrit ces tables ; seule la purge `model:prune` du dimanche
-- à 04:40 (heure de Paris) supprime des lignes de `bodacc_sync_queue` : la lancer hors de ce créneau.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/suppression-tables-ancien-lecteur.sql > database/audit/suppression-tables-ancien-lecteur-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/suppression-tables-ancien-lecteur.sql
--
-- Coût : trois lectures complètes, la plus grosse sur `bodacc_sync_queue` (49419 lignes le 2026-11-21).

SET SESSION TRANSACTION READ ONLY;

SELECT 'scan_histories' AS table_mesuree, COUNT(*) AS lignes, MAX(updated_at) AS derniere_ecriture FROM scan_histories
UNION ALL
SELECT 'bodacc_scan_jobs', COUNT(*), MAX(updated_at) FROM bodacc_scan_jobs
UNION ALL
SELECT 'bodacc_sync_queue', COUNT(*), MAX(updated_at) FROM bodacc_sync_queue;
