-- Mesure des reprises des procédures (H7, #392), en lecture seule, avant puis après les trois
-- reprises (`procedures:reprendre-annonces`, `procedures:reprendre-registre`,
-- `procedures:reprendre-etats`).
--
-- Quatre mesures, chacune précédée de son nom (P1 à P4). Aucune valeur de texte des données ne
-- sort. Sortie dans database/audit/reprise-procedures-<base>-<moment>.txt, <base> `dev` ou
-- `prod`, <moment> `avant` ou `apres`.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/reprise-procedures.sql > database/audit/reprise-procedures-prod-avant.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/reprise-procedures.sql > database/audit/reprise-procedures-dev-avant.txt
--
-- Coût : P3 lit toute la table bodacc_scan (environ 1,5 million de lignes en dev, une à
-- quelques minutes) ; le reste lit bodacc_announcements et companies.

SET SESSION TRANSACTION READ ONLY;

-- P1. Annonces de procédure : total, external_id distincts (égaux au total après la reprise),
-- chez une entreprise au SIREN vide (0 après), en attente d'entreprise, famille d'avis vide.
SELECT 'P1' AS mesure,
       COUNT(*) AS annonces,
       COUNT(DISTINCT a.external_id) AS external_id_distincts,
       SUM(CASE WHEN a.company_id IS NOT NULL AND (c.siren = '' OR c.siren IS NULL) THEN 1 ELSE 0 END) AS chez_siren_vide,
       SUM(CASE WHEN a.company_id IS NULL THEN 1 ELSE 0 END) AS en_attente,
       SUM(CASE WHEN a.famille_avis IS NULL THEN 1 ELSE 0 END) AS famille_vide
FROM bodacc_announcements a
LEFT JOIN companies c ON c.id = a.company_id;

-- P2. external_id présents chez plusieurs entreprises (0 après).
SELECT 'P2' AS mesure, COUNT(*) AS external_id_partages
FROM (
    SELECT external_id
    FROM bodacc_announcements
    WHERE company_id IS NOT NULL
    GROUP BY external_id
    HAVING COUNT(DISTINCT company_id) > 1
) partages;

-- P3. Registre : annonce_id vide (après : seulement les lignes dont le JSON n'a pas d'id),
-- annonce_id non vides et distincts, raison sociale vide.
SELECT 'P3' AS mesure,
       COUNT(*) AS lignes,
       SUM(CASE WHEN annonce_id IS NULL THEN 1 ELSE 0 END) AS annonce_id_vide,
       COUNT(annonce_id) AS annonce_id_non_vides,
       COUNT(DISTINCT annonce_id) AS annonce_id_distincts,
       SUM(CASE WHEN raison_sociale IS NULL OR raison_sociale = '' THEN 1 ELSE 0 END) AS raison_sociale_vide
FROM bodacc_scan;

-- P4. Entreprises `healthy`, retirées comprises (0 après).
SELECT 'P4' AS mesure, COUNT(*) AS entreprises_healthy
FROM companies
WHERE health_status = 'healthy';
