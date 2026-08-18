-- Base JUMELLE de tests — cible de la connexion `testing` (config/database.php).
--
-- ⚠️ Ne joue qu'à la PREMIÈRE initialisation du volume MySQL (docker-entrypoint-initdb.d).
--    Sur un volume existant, la créer à la main :
--        docker-compose exec db mysql -uroot -proot -e "CREATE DATABASE IF NOT EXISTS laravel_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
--
-- Les tests `RefreshDatabase` y exécutent un `migrate:fresh`. Sur `laravel`, ce même
-- `migrate:fresh` a coûté ~6 M de lignes le 2026-08-17 — cf. tests/CLAUDE.md §1.
CREATE DATABASE IF NOT EXISTS laravel_testing
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
