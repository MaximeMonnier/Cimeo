-- Mesure avant et après le premier chargement des stocks de l'INPI en production (#535).
-- Lecture seule. Lancée par :
-- ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql …'" < database/audit/mesures-stocks-inpi.sql

-- S1. Dirigeants : mandats actifs du RNE, et SIREN qui en ont au moins un.
SELECT 'S1' AS mesure,
       COUNT(*) AS mandats_rne_actifs,
       COUNT(DISTINCT siren) AS sirens_avec_mandat_rne
FROM company_officers
WHERE dirigeants_source = 'rne' AND is_active = 1;

-- S2. Cibles de companies qui ont au moins un mandat actif du RNE.
SELECT 'S2' AS mesure, COUNT(*) AS cibles_avec_mandat_rne
FROM companies c
WHERE c.deleted_at IS NULL
  AND c.is_target = 1
  AND EXISTS (SELECT 1 FROM company_officers o
              WHERE o.siren = c.siren AND o.dirigeants_source = 'rne' AND o.is_active = 1);

-- S3. Capital et opposition : SIREN lus au RNE, dont ceux qui portent un capital.
SELECT 'S3' AS mesure,
       COUNT(*) AS sirens_rne,
       SUM(capital IS NOT NULL) AS avec_capital,
       SUM(opposition_prospection = 1) AS opposition
FROM rne_entreprises
WHERE rne_source = 'rne';

-- S4. Bilans du stock : exercices, SIREN, et montants écrits.
SELECT 'S4' AS mesure,
       COUNT(*) AS exercices_bilan_stock,
       COUNT(DISTINCT siren) AS sirens,
       SUM(total_assets IS NOT NULL) AS avec_total_bilan,
       SUM(equity IS NOT NULL) AS avec_capitaux_propres
FROM financial_data
WHERE bilan_source = 'inpi_stock';

-- S5. Cibles qui ont un total du bilan sur un exercice clos depuis moins de 24 mois.
SELECT 'S5' AS mesure, COUNT(DISTINCT c.id) AS cibles_bilan_recent
FROM companies c
JOIN financial_data f ON f.siren = c.siren
WHERE c.deleted_at IS NULL
  AND c.is_target = 1
  AND f.total_assets IS NOT NULL
  AND f.fiscal_year_end >= CURRENT_DATE - INTERVAL 24 MONTH;

-- S6. Position des deux tâches.
SELECT 'S6' AS mesure, tache, position, updated_at
FROM taches_avancement
WHERE tache IN ('dirigeants:charger-stock-rne', 'comptes:charger-stock-inpi');
