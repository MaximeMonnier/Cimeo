-- Mesures de base du lot 6 (étude des sources, #470) : ce que la base sait aujourd'hui des comptes,
-- des dirigeants et des mandataires des cibles et des vendeurs ; en lecture seule. Les chiffres
-- servent de base aux comparaisons des sources (#471, données d'entreprise ; #472, coordonnées).
--
-- Populations, celles que l'app montre aujourd'hui :
--   cibles   = `companies` non supprimées, `is_target = 1` (écrit par le domaine procédures,
--              ADR-012) ; contact : le mandataire (`METIER.md`, § Cible) ;
--   vendeurs = `vendeur_potentiels`, `is_patrimonial = 0` (ADR-006) ; contact : le dirigeant
--              (`METIER.md`, § Vendeur). La définition de `METIER.md` (mesure MV1 de
--              `database/audit/mesures-metier.sql`) en diffère jusqu'au lot 8.
--
-- Quatre mesures, une ligne de résultat chacune (pas de `GROUP BY` : une colonne par valeur) ;
-- aucune valeur de texte des données ne sort, comptes seulement :
--   MS0 — état du lot 5 : date du fichier INSEE chargé dans `sirene_entreprises`
--         (`MAX(imported_at)` : chaque ligne porte la date du stock mensuel, `AAAA-MM-01`, pas
--         l'heure du chargement ; `StockEntreprisesActives`) ; lignes
--         de `rattachements_en_attente` du domaine `procedures`.
--   MS1 — cibles : total ; avec au moins une ligne `financial_data` ; CA selon les deux définitions
--         de FD3 (`database/audit/complement-entreprises.sql`), chacune séparée en CA « EE » et
--         CA « hors EE » par la règle `ee` de FD3, reprise telle quelle : ligne `inpi` dont la
--         dernière écriture (`updated_at`) n'est l'heure d'aucune écriture `datainfogreffe` (faux CA
--         INPI) ; le CA hors EE est compté par `source` (`inpi`, `datainfogreffe`, autre) :
--           CA « carte » : lignes du dernier exercice (`fiscal_year`) dont `revenue` n'est pas nul
--             (colonnes `avec_ca_carte` et `ca_carte_inpi_ee` de FD3) ; EE quand toutes ces lignes
--             le sont, comme FD3 ; une entreprise hors EE compte dans chaque source de ses lignes
--             hors EE (deux lignes du même `fiscal_year` sont possibles : l'index unique porte sur
--             `fiscal_year_end`) ;
--           CA du dernier exercice clos : la ligne au `fiscal_year_end` le plus récent (bloc
--             `dernier` de FD3, une ligne par entreprise), `revenue` non nul ;
--         dont le dernier exercice clos (`fiscal_year_end`) date de moins de 24 mois, de moins de
--         36 mois ; avec un dirigeant actif daté (condition d'OF2 : `is_active = 1 AND birth_date
--         IS NOT NULL`, toutes sources) ; avec au moins une ligne `contacts_judiciaires`.
--   MS2 — vendeurs : total ; liés à une entreprise (`company_id` vers `companies` non supprimées) ;
--         CA par `company_id` → `financial_data`, mêmes définitions, séparations et fenêtres que
--         MS1 ; avec `date_naissance_dirigeant` non vide.
--   MS3 — mandataires : lignes de `contacts_judiciaires`, noms distincts (`nom`), puis noms
--         distincts par rôle de `ContactJudiciaire::ROLES` (`git grep -n -A20 'ROLES = ' --
--         app/Domaines/Procedures/Regles/ContactJudiciaire.php` : `administrateur`, `mandataire`,
--         `liquidateur`, `commissaire_plan`) et des autres rôles (attendu 0) ; cibles qui en ont
--         un. Borne basse tant que #490 (recalcul des contacts déjà calculés, après #411 qui a
--         ajouté des rôles) n'est pas fait.
-- Le bloc `WITH` de MS1 et de MS2 est le même : un changement se fait dans les deux.
--
-- Comparer à la mesure du 2026-10-24 (`database/audit/complement-entreprises-prod.txt`) :
-- `avec_comptes`, `avec_ca_carte` et `ca_carte_ee` de MS1 contre les colonnes 3, 4 et 5 de FD3 ;
-- `dernier_ca_ee` contre `dernier_exercice_inpi_ee` (colonne 7 de FD3), qui compte aussi les lignes
-- EE sans CA ; `avec_dirigeant_actif_date` contre la colonne 4 d'OF2.
--
-- Sortie : `database/audit/mesures-sources-<base>.txt`, `<base>` à `dev` ou `prod`.
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/mesures-sources.sql > database/audit/mesures-sources-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/mesures-sources.sql > database/audit/mesures-sources-dev.txt
--
-- Sans `-t` : colonnes séparées par des tabulations, une ligne d'en-tête par mesure.
--
-- Coût : MS0 parcourt `sirene_entreprises` (aucun index sur `imported_at`) ; MS1 et MS2 lisent
-- chacune `financial_data` en entier (comme FD3), MS1 un parcours de `companies` par l'index
-- `is_target` avec une recherche par entreprise dans `company_officers` et `contacts_judiciaires`,
-- MS2 un parcours de `vendeur_potentiels` avec une recherche par clé primaire dans `companies` ; MS3
-- un parcours de `contacts_judiciaires`.
--
-- Créneau : hors de 00:00 à la fin de la chaîne de nuit, heure de Paris : calculs de minuit, dont
-- `vendeur:rebuild-potentiels` (00:45), qui recrée `vendeur_potentiels`, puis `taches:enchainer
-- nuit` (01:15, plusieurs heures : fin lue dans `cron_runs`), qui écrit `companies`,
-- `contacts_judiciaires`, `rattachements_en_attente` et `sirene_entreprises` ; horaires par
-- `docker compose exec -T app php artisan schedule:list`. `financial_data` n'est écrite par aucune
-- tâche planifiée. Hors des tâches : la file d'attente (`SyncCompanyJob`) et les écrans qui
-- synchronisent une entreprise écrivent aussi `companies`. Une mesure lancée pendant l'un de ces
-- passages le dit sous ses chiffres (règle 8 de `database/audit/METHODE.md`).

SET SESSION TRANSACTION READ ONLY;
SET NAMES utf8mb4;
SET time_zone = '+00:00';

SELECT 'MS0' AS mesure, NOW() AS lu_utc,
       (SELECT MAX(s.imported_at) FROM sirene_entreprises s) AS sirene_date_fichier,
       (SELECT COUNT(*) FROM rattachements_en_attente r WHERE r.domaine = 'procedures') AS rattachements_procedures;

WITH dig AS (
    SELECT DISTINCT created_at AS t FROM financial_data WHERE source = 'datainfogreffe'
    UNION SELECT DISTINCT updated_at FROM financial_data WHERE source = 'datainfogreffe'
), fe AS (
    SELECT f.company_id, f.fiscal_year, f.fiscal_year_end, f.revenue, f.source,
           (f.source = 'inpi' AND dig.t IS NULL) AS ee
    FROM financial_data f LEFT JOIN dig ON dig.t = f.updated_at
), carte AS (
    SELECT fe.company_id, COUNT(*) AS lignes, SUM(fe.ee) AS lignes_ee,
           SUM(fe.ee = 0 AND fe.source = 'inpi') AS inpi_hors_ee,
           SUM(fe.ee = 0 AND fe.source = 'datainfogreffe') AS datainfogreffe,
           SUM(fe.ee = 0 AND fe.source NOT IN ('inpi', 'datainfogreffe')) AS autre
    FROM fe
    JOIN (SELECT company_id, MAX(fiscal_year) AS an FROM financial_data
          WHERE revenue IS NOT NULL GROUP BY company_id) m
      ON m.company_id = fe.company_id AND m.an = fe.fiscal_year
    WHERE fe.revenue IS NOT NULL
    GROUP BY fe.company_id
), dernier AS (
    SELECT fe.company_id, fe.ee, fe.revenue, fe.source, fe.fiscal_year_end
    FROM fe
    JOIN (SELECT company_id, MAX(fiscal_year_end) AS fin FROM financial_data GROUP BY company_id) m
      ON m.company_id = fe.company_id AND m.fin = fe.fiscal_year_end
)
SELECT 'MS1' AS mesure, NOW() AS lu_utc, COUNT(*) AS cibles,
       SUM(d.company_id IS NOT NULL) AS avec_comptes,
       SUM(k.company_id IS NOT NULL) AS avec_ca_carte,
       SUM(k.lignes_ee = k.lignes) AS ca_carte_ee,
       SUM(k.lignes_ee < k.lignes) AS ca_carte_hors_ee,
       SUM(k.lignes_ee < k.lignes AND k.inpi_hors_ee > 0) AS ca_carte_hors_ee_inpi,
       SUM(k.lignes_ee < k.lignes AND k.datainfogreffe > 0) AS ca_carte_hors_ee_datainfogreffe,
       SUM(k.lignes_ee < k.lignes AND k.autre > 0) AS ca_carte_hors_ee_autre,
       SUM(d.revenue IS NOT NULL) AS dernier_avec_ca,
       SUM(d.revenue IS NOT NULL AND d.ee = 1) AS dernier_ca_ee,
       SUM(d.revenue IS NOT NULL AND d.ee = 0) AS dernier_ca_hors_ee,
       SUM(d.revenue IS NOT NULL AND d.ee = 0 AND d.source = 'inpi') AS dernier_ca_hors_ee_inpi,
       SUM(d.revenue IS NOT NULL AND d.ee = 0 AND d.source = 'datainfogreffe') AS dernier_ca_hors_ee_datainfogreffe,
       SUM(d.revenue IS NOT NULL AND d.ee = 0 AND d.source NOT IN ('inpi', 'datainfogreffe')) AS dernier_ca_hors_ee_autre,
       SUM(d.fiscal_year_end >= CURDATE() - INTERVAL 24 MONTH) AS dernier_exercice_moins_24_mois,
       SUM(d.fiscal_year_end >= CURDATE() - INTERVAL 36 MONTH) AS dernier_exercice_moins_36_mois,
       SUM(EXISTS (SELECT 1 FROM company_officers o
                   WHERE o.company_id = c.id AND o.is_active = 1 AND o.birth_date IS NOT NULL)) AS avec_dirigeant_actif_date,
       SUM(EXISTS (SELECT 1 FROM contacts_judiciaires j WHERE j.company_id = c.id)) AS avec_contact_judiciaire
FROM companies c
LEFT JOIN carte k ON k.company_id = c.id
LEFT JOIN dernier d ON d.company_id = c.id
WHERE c.is_target = 1 AND c.deleted_at IS NULL;

WITH dig AS (
    SELECT DISTINCT created_at AS t FROM financial_data WHERE source = 'datainfogreffe'
    UNION SELECT DISTINCT updated_at FROM financial_data WHERE source = 'datainfogreffe'
), fe AS (
    SELECT f.company_id, f.fiscal_year, f.fiscal_year_end, f.revenue, f.source,
           (f.source = 'inpi' AND dig.t IS NULL) AS ee
    FROM financial_data f LEFT JOIN dig ON dig.t = f.updated_at
), carte AS (
    SELECT fe.company_id, COUNT(*) AS lignes, SUM(fe.ee) AS lignes_ee,
           SUM(fe.ee = 0 AND fe.source = 'inpi') AS inpi_hors_ee,
           SUM(fe.ee = 0 AND fe.source = 'datainfogreffe') AS datainfogreffe,
           SUM(fe.ee = 0 AND fe.source NOT IN ('inpi', 'datainfogreffe')) AS autre
    FROM fe
    JOIN (SELECT company_id, MAX(fiscal_year) AS an FROM financial_data
          WHERE revenue IS NOT NULL GROUP BY company_id) m
      ON m.company_id = fe.company_id AND m.an = fe.fiscal_year
    WHERE fe.revenue IS NOT NULL
    GROUP BY fe.company_id
), dernier AS (
    SELECT fe.company_id, fe.ee, fe.revenue, fe.source, fe.fiscal_year_end
    FROM fe
    JOIN (SELECT company_id, MAX(fiscal_year_end) AS fin FROM financial_data GROUP BY company_id) m
      ON m.company_id = fe.company_id AND m.fin = fe.fiscal_year_end
)
SELECT 'MS2' AS mesure, NOW() AS lu_utc, COUNT(*) AS vendeurs,
       SUM(c.id IS NOT NULL) AS lies_a_une_entreprise,
       SUM(d.company_id IS NOT NULL) AS avec_comptes,
       SUM(k.company_id IS NOT NULL) AS avec_ca_carte,
       SUM(k.lignes_ee = k.lignes) AS ca_carte_ee,
       SUM(k.lignes_ee < k.lignes) AS ca_carte_hors_ee,
       SUM(k.lignes_ee < k.lignes AND k.inpi_hors_ee > 0) AS ca_carte_hors_ee_inpi,
       SUM(k.lignes_ee < k.lignes AND k.datainfogreffe > 0) AS ca_carte_hors_ee_datainfogreffe,
       SUM(k.lignes_ee < k.lignes AND k.autre > 0) AS ca_carte_hors_ee_autre,
       SUM(d.revenue IS NOT NULL) AS dernier_avec_ca,
       SUM(d.revenue IS NOT NULL AND d.ee = 1) AS dernier_ca_ee,
       SUM(d.revenue IS NOT NULL AND d.ee = 0) AS dernier_ca_hors_ee,
       SUM(d.revenue IS NOT NULL AND d.ee = 0 AND d.source = 'inpi') AS dernier_ca_hors_ee_inpi,
       SUM(d.revenue IS NOT NULL AND d.ee = 0 AND d.source = 'datainfogreffe') AS dernier_ca_hors_ee_datainfogreffe,
       SUM(d.revenue IS NOT NULL AND d.ee = 0 AND d.source NOT IN ('inpi', 'datainfogreffe')) AS dernier_ca_hors_ee_autre,
       SUM(d.fiscal_year_end >= CURDATE() - INTERVAL 24 MONTH) AS dernier_exercice_moins_24_mois,
       SUM(d.fiscal_year_end >= CURDATE() - INTERVAL 36 MONTH) AS dernier_exercice_moins_36_mois,
       SUM(v.date_naissance_dirigeant IS NOT NULL AND v.date_naissance_dirigeant <> '') AS avec_date_naissance_dirigeant
FROM vendeur_potentiels v
LEFT JOIN companies c ON c.id = v.company_id AND c.deleted_at IS NULL
LEFT JOIN carte k ON k.company_id = c.id
LEFT JOIN dernier d ON d.company_id = c.id
WHERE v.is_patrimonial = 0;

SELECT 'MS3' AS mesure, NOW() AS lu_utc, COUNT(*) AS lignes,
       COUNT(DISTINCT j.nom) AS noms_distincts,
       COUNT(DISTINCT IF(j.role = 'administrateur', j.nom, NULL)) AS noms_administrateur,
       COUNT(DISTINCT IF(j.role = 'mandataire', j.nom, NULL)) AS noms_mandataire,
       COUNT(DISTINCT IF(j.role = 'liquidateur', j.nom, NULL)) AS noms_liquidateur,
       COUNT(DISTINCT IF(j.role = 'commissaire_plan', j.nom, NULL)) AS noms_commissaire_plan,
       SUM(j.role NOT IN ('administrateur', 'mandataire', 'liquidateur', 'commissaire_plan')) AS lignes_autre_role,
       COUNT(DISTINCT IF(c.is_target = 1 AND c.deleted_at IS NULL, j.company_id, NULL)) AS cibles_avec_contact
FROM contacts_judiciaires j
JOIN companies c ON c.id = j.company_id;
