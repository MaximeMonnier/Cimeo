-- Mesures du lot 7 (#534), en lecture seule, avant puis après les premiers chargements et les
-- reprises (`dirigeants:reprendre-anciens`, `comptes:reprendre-anciens`), et relancée par #536
-- avant sa migration (M6, lignes sans SIREN, attendu 0).
--
-- Neuf mesures, chacune précédée de son nom (M1 à M9). Aucune valeur de texte des données ne
-- sort. Sorties versées dans database/audit/reprise-dirigeants-prod.txt et
-- database/audit/reprise-comptes-prod.txt, chaque passage sous son moment.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/mesures-lot7.sql
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/mesures-lot7.sql
--
-- Coût : M4 et M8 lisent toute la table financial_data (environ 350000 lignes en prod), M7 toute
-- company_officers (environ 580000) ; le reste passe par les index de companies.
-- Tâches qui écrivent ces tables pendant la mesure : la chaîne de nuit (01:15 Paris) et les appels
-- au RNE (à :05 de chaque heure, 02:00 à 23:59 Paris).

SET SESSION TRANSACTION READ ONLY;

-- M1. Couverture de l'âge des cibles (R32) : cibles présentes qui ont un mandat actif daté, dont
-- un mandat du RNE.
SELECT 'M1' AS mesure,
       COUNT(*) AS cibles,
       SUM(CASE WHEN EXISTS (
           SELECT 1 FROM company_officers o
           WHERE o.siren = c.siren AND o.is_active = 1 AND o.birth_date IS NOT NULL
       ) THEN 1 ELSE 0 END) AS avec_age,
       SUM(CASE WHEN EXISTS (
           SELECT 1 FROM company_officers o
           WHERE o.siren = c.siren AND o.is_active = 1 AND o.birth_date IS NOT NULL AND o.dirigeants_source = 'rne'
       ) THEN 1 ELSE 0 END) AS avec_age_rne
FROM companies c
WHERE c.is_target = 1 AND c.deleted_at IS NULL;

-- M2. Cibles sans aucun mandat actif (R36), et cibles sans mandat du nouveau code.
SELECT 'M2' AS mesure,
       SUM(CASE WHEN NOT EXISTS (
           SELECT 1 FROM company_officers o WHERE o.siren = c.siren AND o.is_active = 1
       ) THEN 1 ELSE 0 END) AS sans_mandat_actif,
       SUM(CASE WHEN NOT EXISTS (
           SELECT 1 FROM company_officers o
           WHERE o.siren = c.siren AND o.dirigeants_source IN ('rne', 'recherche_entreprises')
       ) THEN 1 ELSE 0 END) AS sans_mandat_nouveau_code
FROM companies c
WHERE c.is_target = 1 AND c.deleted_at IS NULL;

-- M3. Lignes inpi de l'ancien import, et celles à la signature du faux chiffre d'affaires (CA au
-- moins égal au total de l'actif, parmi celles qui ont les deux ; audit-base.md, financial_data (1)).
SELECT 'M3' AS mesure,
       COUNT(*) AS lignes_inpi,
       SUM(CASE WHEN revenue IS NOT NULL AND total_assets IS NOT NULL THEN 1 ELSE 0 END) AS avec_ca_et_actif,
       SUM(CASE WHEN revenue IS NOT NULL AND total_assets IS NOT NULL AND revenue >= total_assets THEN 1 ELSE 0 END) AS signature_faux_ca
FROM financial_data
WHERE source = 'inpi';

-- M4. Exercices par année (R38) : couples (entreprise, année) à plus d'une ligne.
SELECT 'M4' AS mesure, COUNT(*) AS couples_en_double
FROM (
    SELECT company_id, fiscal_year
    FROM financial_data
    WHERE company_id IS NOT NULL
    GROUP BY company_id, fiscal_year
    HAVING COUNT(*) > 1
) doubles;

-- M5. Tranches d'effectif écrites : entreprises présentes, cibles, et tranche non déclarée (NN).
SELECT 'M5' AS mesure,
       SUM(CASE WHEN tranche_effectif IS NOT NULL THEN 1 ELSE 0 END) AS avec_tranche,
       SUM(CASE WHEN tranche_effectif IS NOT NULL AND is_target = 1 THEN 1 ELSE 0 END) AS cibles_avec_tranche,
       SUM(CASE WHEN tranche_effectif = 'NN' THEN 1 ELSE 0 END) AS tranche_nn
FROM companies
WHERE deleted_at IS NULL;

-- M6. Lignes sans SIREN (#536 les relance avant de rendre la colonne obligatoire ; attendu 0
-- après les reprises).
SELECT 'M6' AS mesure,
       (SELECT COUNT(*) FROM company_officers WHERE siren IS NULL) AS mandats_sans_siren,
       (SELECT COUNT(*) FROM financial_data WHERE siren IS NULL) AS comptes_sans_siren;

-- M7. Mandats par source et par état.
SELECT 'M7' AS mesure, COALESCE(source, '(vide)') AS source,
       SUM(CASE WHEN is_active = 1 AND removal_date IS NULL THEN 1 ELSE 0 END) AS actifs,
       SUM(CASE WHEN is_active = 0 OR removal_date IS NOT NULL THEN 1 ELSE 0 END) AS fermes
FROM company_officers
GROUP BY source
ORDER BY source;

-- M8. Exercices par source, et bilans (total de l'actif, capitaux propres) sans source du nouveau code.
SELECT 'M8' AS mesure, COALESCE(source, '(vide)') AS source,
       COUNT(*) AS lignes,
       SUM(CASE WHEN total_assets IS NOT NULL AND bilan_source IS NULL AND total_assets_source IS NULL THEN 1 ELSE 0 END) AS actif_ancien_code,
       SUM(CASE WHEN equity IS NOT NULL AND bilan_source IS NULL AND equity_source IS NULL THEN 1 ELSE 0 END) AS capitaux_ancien_code
FROM financial_data
GROUP BY source
ORDER BY source;

-- M9. Durée des deux lecteurs lourds de ces tables, sur leurs cinq derniers passages réussis.
SELECT 'M9' AS mesure, command, ran_at, runtime_ms
FROM (
    SELECT command, ran_at, runtime_ms,
           ROW_NUMBER() OVER (PARTITION BY command ORDER BY ran_at DESC) AS rang
    FROM cron_runs
    WHERE command IN ('admin:warm-status', 'vendeur:rebuild-potentiels') AND status = 'success'
) derniers
WHERE rang <= 5
ORDER BY command, ran_at DESC;
