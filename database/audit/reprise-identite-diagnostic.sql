-- Diagnostic des écarts de reprise-identite-prod-apres.txt (J10, #439), en lecture seule. Aucune
-- valeur de texte des données ne sort, hors le message d'erreur des tâches en échec (D1, 300
-- caractères), qui peut citer une requête SQL et ses codes (NAF, forme juridique, date).
-- Sortie dans database/audit/reprise-identite-diagnostic-<base>.txt, <base> `dev` ou `prod`.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/reprise-identite-diagnostic.sql > database/audit/reprise-identite-diagnostic-prod.txt
--
-- Créneau : comme reprise-identite.sql, jamais pendant la chaîne de nuit. Coût : D5 et D6 lisent
-- bodacc_scan 2022 et 2023.

SET SESSION TRANSACTION READ ONLY;

-- D1. Tâches de la nuit depuis le 22/11, avec le bilan des tâches en échec.
SELECT 'D1' AS d, command, status, ROUND(runtime_ms / 60000) AS minutes, ran_at, traites, echecs,
       CASE WHEN status = 'failed' THEN LEFT(erreur, 300) END AS erreur
FROM cron_runs
WHERE ran_at >= '2026-11-22' AND (command LIKE 'identite:%' OR command LIKE 'procedures:%' OR command LIKE 'taches:%')
ORDER BY ran_at;

-- D2. Restes de I2, I3, I4, I5 selon la date de mise à jour de l'identité et la suppression.
SELECT 'D2' AS d,
       DATE(identite_maj_le) AS maj_le,
       deleted_at IS NOT NULL AS retiree,
       COUNT(*) AS lignes,
       SUM(CASE WHEN activity IS NOT NULL AND activity <> '' THEN 1 ELSE 0 END) AS i2_activity,
       SUM(CASE WHEN name IS NULL OR name = '' THEN 1 ELSE 0 END) AS i3_nom_vide,
       SUM(CASE WHEN name IN ('[ND]', '[NON-DIFFUSIBLE]') OR postal_code IN ('[ND]', '[NON-DIFFUSIBLE]') THEN 1 ELSE 0 END) AS i3_non_diffuse,
       SUM(CASE WHEN creation_date = '1900-01-01' THEN 1 ELSE 0 END) AS i4_1900,
       SUM(CASE WHEN diffusion = 'O' AND (address IS NULL OR address = '') THEN 1 ELSE 0 END) AS i5_sans_adresse,
       SUM(CASE WHEN diffusion IS NULL THEN 1 ELSE 0 END) AS i5_diffusion_vide
FROM companies
GROUP BY DATE(identite_maj_le), deleted_at IS NOT NULL
ORDER BY maj_le, retiree;

-- D3. Noms vides selon le statut de diffusion.
SELECT 'D3' AS d, diffusion, COUNT(*) AS nom_vide
FROM companies
WHERE name IS NULL OR name = ''
GROUP BY diffusion;

-- D4. Adresses vides des diffusibles : siège connu du stock, code postal ou ville présents.
SELECT 'D4' AS d,
       COUNT(*) AS sans_adresse,
       SUM(CASE WHEN postal_code IS NOT NULL AND postal_code <> '' THEN 1 ELSE 0 END) AS avec_code_postal,
       SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS fermees,
       SUM(CASE WHEN EXISTS (SELECT 1 FROM sirene_entreprises s WHERE s.siren = c.siren) THEN 1 ELSE 0 END) AS dans_stock_actif
FROM companies c
WHERE diffusion = 'O' AND (address IS NULL OR address = '');

-- D4b. Les mêmes, présentes au stock des actives : siège absent du stock, adresse du siège vide
-- au stock, code postal du siège présent.
SELECT 'D4b' AS d,
       COUNT(*) AS au_stock_actif,
       SUM(CASE WHEN s.siret IS NULL THEN 1 ELSE 0 END) AS siege_absent,
       SUM(CASE WHEN s.siret IS NOT NULL AND (s.adresse IS NULL OR s.adresse = '') THEN 1 ELSE 0 END) AS siege_sans_adresse,
       SUM(CASE WHEN s.code_postal IS NOT NULL AND s.code_postal <> '' THEN 1 ELSE 0 END) AS siege_avec_code_postal
FROM companies c
JOIN sirene_entreprises s ON s.siren = c.siren
WHERE c.diffusion = 'O' AND (c.address IS NULL OR c.address = '');

-- D5. Registre 2022-2023 sans identité : SIREN vide, présent dans companies, présent au stock actif.
SELECT 'D5' AS d, b.scan_year,
       COUNT(*) AS sans_enriched_at,
       SUM(CASE WHEN b.siren IS NULL OR b.siren = '' THEN 1 ELSE 0 END) AS siren_vide,
       SUM(CASE WHEN EXISTS (SELECT 1 FROM sirene_entreprises s WHERE s.siren = b.siren) THEN 1 ELSE 0 END) AS dans_stock_actif
FROM bodacc_scan b
WHERE b.scan_year IN (2022, 2023) AND b.enriched_at IS NULL
GROUP BY b.scan_year;

-- D6. Lignes du registre 2023 selon leur date de création (2023 passe de 533206 à 839502).
SELECT 'D6' AS d, DATE(created_at) AS cree_le, COUNT(*) AS lignes
FROM bodacc_scan
WHERE scan_year = 2023 AND created_at >= '2026-11-20'
GROUP BY DATE(created_at)
ORDER BY cree_le;

-- D7. SIREN en attente : entreprise déjà présente, essayés, date de première vue.
SELECT 'D7' AS d,
       DATE(r.premiere_vue_le) AS vu_le,
       COUNT(*) AS en_attente,
       SUM(CASE WHEN EXISTS (SELECT 1 FROM companies c WHERE c.siren = r.siren) THEN 1 ELSE 0 END) AS avec_entreprise,
       SUM(CASE WHEN r.identite_essai_le IS NOT NULL THEN 1 ELSE 0 END) AS essayes,
       SUM(CASE WHEN r.identite_essai_le IS NOT NULL AND NOT EXISTS (SELECT 1 FROM companies c WHERE c.siren = r.siren) THEN 1 ELSE 0 END) AS essayes_sans_entreprise
FROM rattachements_en_attente r
WHERE r.domaine = 'procedures'
GROUP BY DATE(r.premiere_vue_le)
ORDER BY vu_le;
