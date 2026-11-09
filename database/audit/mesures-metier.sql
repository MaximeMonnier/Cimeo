-- Mesures du lot 1 de la refonte (définitions du métier, #352, #353, #354) : ce que le code appelle
-- aujourd'hui une entreprise en difficulté, une cible, un vendeur et une entreprise qui a vendu ; en
-- lecture seule. Les chiffres alimentent `METIER.md`, qui cite le fichier de sortie et le `lu_utc`.
--
-- Dix mesures, une ligne de résultat chacune (pas de `GROUP BY` : une colonne par valeur) ; aucune
-- valeur de texte des données ne sort, comptes seulement. MT1 à MT6 mesurent l'état actuel du code
-- (#352) ; MD1 et MC1, les définitions validées de `METIER.md` (#353) ; MV1 et MA1, celles du
-- vendeur et de l'entreprise qui a vendu (#354) :
--   MT1 — cibles (`companies` non supprimées, `is_target = 1`, SIREN non vide) : total, puis une
--         colonne par valeur de `health_status`.
--   MT2 — entreprises non supprimées : total, une colonne par valeur de `health_status`, et les
--         `in_difficulty` qui ne sont pas cibles.
--   MT3 — `vendeur_potentiels` : lignes ; dont patrimoniales ; dont `health_status` de procédure
--         collective (`liquidation`, `judicial_recovery`, `collective_procedure`).
--   MT4 — vendeurs non patrimoniaux ; dont ceux dont l'entreprise liée (`company_id`) est une cible
--         non supprimée.
--   MT5 — SIREN distincts des annonces de cession (`listings`, sortie `mis_en_vente`, nom gardé pour
--         comparer les sorties : surtout des ventes faites, sources greffe et JAL, et quelques mises
--         en vente, Transentreprise ; `METIER.md`, § Entreprise qui a vendu) et des articles de presse
--         (`ma_news`, sortie `presse_cible` : SIREN de la cible de l'opération) ; parmi chacun, ceux
--         présents dans `vendeur_potentiels`.
--   MT6 — SIREN distincts des annonces de cession de fonds de 2024 et 2025, la fenêtre écrite en dur
--         dans `vendeur:calculate-scores` (`git grep -n -A2 "'cession_fonds'" --
--         app/Console/Commands/CalculateVendeurScoresCommand.php`) : ce sont les SIREN des
--         acquéreurs ; ceux qui ont aussi une modification sur 24 mois sont retirés de la
--         population vendeur.
--   État de procédure, lu par MD1, MC1 et MV1 : pour chaque entreprise, la dernière annonce (par `date`
--         puis `id`) de `bodacc_announcements` de la famille d'avis « Procédures collectives » (2e
--         segment de `content`) dont le jugement (3e segment, JSON) change l'état de la procédure ;
--         sa nature (`nature`) donne l'état : `cessee` (clôture pour insuffisance d'actif),
--         `close` (autre clôture, fin de procédure, rétractation sur tierce opposition, comptée comme
--         une fin), `sous_plan` (plan de sauvegarde ou de redressement arrêté ou modifié), sinon le
--         type de la procédure en cours, `liquidation`, `redressement`, `sauvegarde` (sortie de crise
--         comprise) ou `type_inconnu`. Ne changent pas l'état, et sont sautés : avis de dépôt,
--         plans de cession, sanctions, arrêts d'appel, désignation des organes, « autre jugement
--         prononçant ». Une entreprise sans annonce de ce genre en base n'a pas d'état. Le texte
--         décodé du JSON est en collation binaire (`utf8mb4_bin`) : chaque lettre accentuée des
--         motifs s'écrit `_`, la casse compte. Le bloc qui calcule l'état est le même dans MD1,
--         MC1 et MV1 : un changement de la règle se fait dans les trois. Limites connues, laissées au
--         lot 4 (#342) : une rétractation de prononcé (de liquidation, de redressement), qui
--         annule une conversion et non la procédure, compte aussi comme une fin (dev : 58
--         annonces) ; les plans de traitement de sortie de crise ne sont pas lus comme plans
--         (dev : 5 annonces) ; une entreprise dont les seules annonces de la famille sont sautées
--         (« Autre jugement et ordonnance », avis de dépôt) n'a pas d'état (`METIER.md`, § Cible).
--   MD1 — entreprises non supprimées à SIREN non vide : total ; en procédure (procédure en cours),
--         par type ; actives (`status = 'active'`) hors procédure (sans état, `close` ou
--         `sous_plan`), dont celles qui ont au moins un exercice dans `financial_data` ; fragiles :
--         actives hors procédure sous plan, ou dont le dernier exercice (`fiscal_year_end` le plus
--         récent) montre une perte (`profit < 0`) ou des capitaux propres négatifs (`equity < 0`),
--         puis chacun des trois signaux.
--   MC1 — cibles selon la définition (en procédure) ; dont cibles du code (`is_target = 1`) ; cibles
--         du code ; parmi elles, celles que la définition écarte : état `cessee`, `close`,
--         `sous_plan`, ou sans état.
--   Ventes sur deux ans, lues par MA1 et MV1 : SIREN qui ont vendu, une ligne par preuve publiée
--         depuis `CURDATE() - INTERVAL 2 YEAR` : article de `ma_news` pertinent (`is_relevant = 1`)
--         d'opération `rachat`, `acquisition`, `reprise` ou `cession`, SIREN de la cible ; jugement
--         « arrêtant un plan de cession » de `bodacc_announcements` (famille « Procédures
--         collectives »), SIREN de l'entreprise, sauf annonce de même date ou plus récente qui
--         cite la résolution du plan de cession ; cession de fonds de `bodacc_scan` hors
--         rectificatif, annulation, apport et attribution, SIREN du cédant (premier
--         `listeprecedentproprietaire` du JSON, 9 chiffres, différent de l'acquéreur `siren`),
--         comptée seulement si une radiation du cédant est publiée le même jour ou après (la vente
--         de toute l'activité ne se lit pas : `METIER.md`, § Entreprise qui a vendu). Le bloc est
--         le même dans MA1 et MV1 : un changement de la règle se fait dans les deux.
--   MV1 — sociétés de `sirene_entreprises` (actives, sociétés commerciales) : total ; écartées, dans
--         cet ordre : de détention (catégorie juridique de détention, NAF `64.20` ou `66.30`),
--         sans taille (ni tranche d'effectif `01` à `53`, ni chiffre d'affaires positif au dernier
--         exercice de `financial_data`), en procédure (état), ayant vendu sur deux ans ; vendeurs
--         selon la définition, dont avec salariés, fragiles (sous plan, perte ou capitaux propres
--         négatifs au dernier exercice), présents dans `companies`, présents dans les vendeurs du
--         code (`vendeur_potentiels`, `is_patrimonial = 0`) ; vendeurs du code que la définition
--         écarte, et vendeurs du code absents de `sirene_entreprises`.
--   MA1 — SIREN distincts qui ont vendu sur deux ans ; par preuve (presse, tribunal, fonds) ;
--         cédants de toutes les cessions de fonds, radiés ou non (borne haute) ; parmi ceux qui ont
--         vendu, présents dans `companies`, présents dans les vendeurs du code.
--
-- Sortie : `database/audit/mesures-metier-<ticket>-<base>.txt`, `<ticket>` en minuscules (a1, a2,
-- a3), `<base>` à `dev` ou `prod`.
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/mesures-metier.sql > database/audit/mesures-metier-<ticket>-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/mesures-metier.sql > database/audit/mesures-metier-<ticket>-dev.txt
--
-- Sans `-t` : colonnes séparées par des tabulations, une ligne d'en-tête par mesure.
--
-- Coût : un parcours de `companies` (MT1, MT2) ; un parcours de `vendeur_potentiels` (MT3), puis
-- un second avec une recherche par clé primaire dans `companies` par ligne (MT4) ; un parcours de `listings` et de
-- `ma_news`, avec une recherche par l'index unique `siren` de `vendeur_potentiels` (MT5) ; les
-- cessions de 2024 et 2025 de `bodacc_scan` lues par l'index (`scan_year`, `type_annonce`, `siren`)
-- (MT6) ; pour MD1 et MC1, chacune, un parcours de `bodacc_announcements` avec décodage du JSON du
-- jugement et un tri par entreprise, et un parcours de `companies` ; MD1 lit aussi `financial_data`
-- en entier. MV1 : un parcours de `sirene_entreprises`, avec une recherche par SIREN dans
-- `companies` et `vendeur_potentiels` par ligne, et les mêmes lectures que MD1 ; MV1 et MA1, les
-- ventes : `ma_news`, `bodacc_announcements` (décodage du JSON), les cessions de deux ans de
-- `bodacc_scan` (décodage du JSON) avec une recherche de radiation par SIREN. Tailles du jour :
-- `information_schema.tables.table_rows`.
--
-- Créneau : hors des passages des tâches planifiées qui écrivent les tables lues, relevées par
-- `git grep -n -E "command\('(bodacc:scan|bodacc:scan-year|companies:purge|vendeur:[a-z-]+|listings:[a-z-]+|ma:[a-z-]+|enrich:annuaire)" -- bootstrap/app.php`,
-- horaires par `docker compose exec -T app php artisan schedule:list` :
--   `companies` : `bodacc:scan` (cibles et `health_status`), `companies:purge` (suppressions),
--     `enrich:annuaire` (`status`) ;
--   `bodacc_announcements` : `bodacc:scan` ;
--   `financial_data` : aucune tâche planifiée (`inpi:import-comptes`, `datainfogreffe:import-chiffres-cles`,
--     `enrich:infogreffe`, `opportunities:enrich` et les boutons des fiches, lancés à la main) ;
--   `vendeur_potentiels` : `vendeur:calculate-scores` (et sa passe `--force`), puis
--     `vendeur:rebuild-potentiels`, qui recrée la table ;
--   `bodacc_scan` : `bodacc:scan-year` ;
--   `listings` : `listings:scrape` (qui pose `listings.siren` pour les sources greffe et JAL),
--     `listings:resolve-sirens` (qui le résout après coup), `listings:cleanup` ; `listings:geocode` y écrit aussi, sans toucher `siren` ;
--   `ma_news` : `ma:watch-rss` ;
--   `sirene_entreprises` : aucune tâche planifiée (`sirene:import-unites-legales`, lancée à la main).
-- `bodacc:sync-vendeurs`, qui crée aussi des lignes `companies`, n'est pas planifiée : lancée à la
-- main. Hors des tâches : la file d'attente (`SyncCompanyJob`) et les écrans qui synchronisent une
-- entreprise écrivent aussi `companies` et `bodacc_announcements`. Une mesure lancée pendant l'un de ces passages le dit sous
-- ses chiffres (règle 8 de `database/audit/METHODE.md`).

SET SESSION TRANSACTION READ ONLY;
SET NAMES utf8mb4;
SET time_zone = '+00:00';

SELECT 'MT1' AS mesure, NOW() AS lu_utc, COUNT(*) AS cibles,
       SUM(c.health_status = 'liquidation') AS liquidation,
       SUM(c.health_status = 'judicial_recovery') AS judicial_recovery,
       SUM(c.health_status = 'collective_procedure') AS collective_procedure,
       SUM(c.health_status = 'in_difficulty') AS in_difficulty,
       SUM(c.health_status = 'healthy') AS healthy,
       SUM(c.health_status = 'unknown') AS unknown
FROM companies c
WHERE c.deleted_at IS NULL AND c.is_target = 1 AND c.siren <> '';

SELECT 'MT2' AS mesure, NOW() AS lu_utc, COUNT(*) AS entreprises,
       SUM(c.health_status = 'liquidation') AS liquidation,
       SUM(c.health_status = 'judicial_recovery') AS judicial_recovery,
       SUM(c.health_status = 'collective_procedure') AS collective_procedure,
       SUM(c.health_status = 'in_difficulty') AS in_difficulty,
       SUM(c.health_status = 'healthy') AS healthy,
       SUM(c.health_status = 'unknown') AS unknown,
       SUM(c.health_status = 'in_difficulty' AND c.is_target = 0) AS in_difficulty_non_cible
FROM companies c
WHERE c.deleted_at IS NULL;

SELECT 'MT3' AS mesure, NOW() AS lu_utc, COUNT(*) AS lignes,
       SUM(vp.is_patrimonial = 1) AS patrimoniales,
       SUM(vp.health_status IN ('liquidation', 'judicial_recovery', 'collective_procedure')) AS en_procedure
FROM vendeur_potentiels vp;

SELECT 'MT4' AS mesure, NOW() AS lu_utc, COUNT(*) AS vendeurs_non_patrimoniaux,
       SUM(c.id IS NOT NULL) AS dont_cibles
FROM vendeur_potentiels vp
LEFT JOIN companies c ON c.id = vp.company_id AND c.deleted_at IS NULL AND c.is_target = 1
WHERE vp.is_patrimonial = 0;

SELECT 'MT5' AS mesure, NOW() AS lu_utc,
       (SELECT COUNT(DISTINCT l.siren) FROM listings l WHERE l.siren <> '') AS mis_en_vente,
       (SELECT COUNT(DISTINCT l.siren) FROM listings l
          JOIN vendeur_potentiels vp ON vp.siren = l.siren
         WHERE l.siren <> '') AS mis_en_vente_dans_vendeurs,
       (SELECT COUNT(DISTINCT n.siren) FROM ma_news n WHERE n.siren <> '') AS presse_cible,
       (SELECT COUNT(DISTINCT n.siren) FROM ma_news n
          JOIN vendeur_potentiels vp ON vp.siren = n.siren
         WHERE n.siren <> '') AS presse_cible_dans_vendeurs;

SELECT 'MT6' AS mesure, NOW() AS lu_utc, COUNT(DISTINCT b.siren) AS siren_cessions_2024_2025
FROM bodacc_scan b
WHERE b.type_annonce = 'cession_fonds' AND b.scan_year IN (2024, 2025) AND b.siren <> '';

SELECT 'MD1' AS mesure, NOW() AS lu_utc, COUNT(*) AS entreprises,
       SUM(e.etat IN ('liquidation', 'redressement', 'sauvegarde', 'type_inconnu')) AS en_procedure,
       SUM(e.etat = 'liquidation') AS liquidation,
       SUM(e.etat = 'redressement') AS redressement,
       SUM(e.etat = 'sauvegarde') AS sauvegarde,
       SUM(e.etat = 'type_inconnu') AS type_inconnu,
       SUM(c.status = 'active' AND COALESCE(e.etat IN ('close', 'sous_plan'), 1)) AS actives_hors_procedure,
       SUM(c.status = 'active' AND COALESCE(e.etat IN ('close', 'sous_plan'), 1) AND f.company_id IS NOT NULL) AS dont_avec_comptes,
       SUM(c.status = 'active' AND COALESCE(e.etat IN ('close', 'sous_plan'), 1)
           AND (e.etat = 'sous_plan' OR f.profit < 0 OR f.equity < 0)) AS fragiles,
       SUM(c.status = 'active' AND e.etat = 'sous_plan') AS fragiles_sous_plan,
       SUM(c.status = 'active' AND COALESCE(e.etat IN ('close', 'sous_plan'), 1) AND f.profit < 0) AS fragiles_perte,
       SUM(c.status = 'active' AND COALESCE(e.etat IN ('close', 'sous_plan'), 1) AND f.equity < 0) AS fragiles_capitaux_negatifs
FROM companies c
LEFT JOIN (SELECT r.company_id, r.etat
           FROM (SELECT a.company_id,
                        CASE
                          WHEN a.famille_j LIKE 'Jugement de cl_ture%' AND a.nature LIKE '%insuffisance d%' THEN 'cessee'
                          WHEN a.famille_j LIKE 'Jugement de cl_ture%' OR a.famille_j LIKE 'R_tractation%'
                               OR (a.nature LIKE 'Jugement mettant fin %' AND a.nature NOT LIKE '%ouvrant%') THEN 'close'
                          WHEN a.nature LIKE 'Jugement arr_tant le plan de sauvegarde%'
                               OR a.nature LIKE 'Jugement de plan de redressement%'
                               OR (a.nature LIKE 'Jugement modifiant le plan de%' AND a.nature NOT LIKE '%cession%') THEN 'sous_plan'
                          WHEN a.nature LIKE '%liquidation%' THEN 'liquidation'
                          WHEN a.nature LIKE '%redressement%' THEN 'redressement'
                          WHEN a.nature LIKE '%sauvegarde%' OR a.nature LIKE '%sortie de crise%' THEN 'sauvegarde'
                          ELSE 'type_inconnu'
                        END AS etat,
                        ROW_NUMBER() OVER (PARTITION BY a.company_id ORDER BY a.date DESC, a.id DESC) AS rang
                 FROM (SELECT x.id, x.company_id, x.date,
                              JSON_UNQUOTE(JSON_EXTRACT(x.j, '$.famille')) AS famille_j,
                              JSON_UNQUOTE(JSON_EXTRACT(x.j, '$.nature')) AS nature
                       FROM (SELECT b.id, b.company_id, b.date,
                                    IF(JSON_VALID(SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 3), ' | ', -1)),
                                       SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 3), ' | ', -1), NULL) AS j
                             FROM bodacc_announcements b
                             WHERE SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 2), ' | ', -1) LIKE 'Proc_dures collectives') x) a
                 WHERE (a.famille_j LIKE 'Jugement d_ouverture%' OR a.famille_j LIKE 'Jugement pronon_ant%'
                        OR a.famille_j LIKE 'Jugement de cl_ture%' OR a.famille_j LIKE 'R_tractation%'
                        OR a.nature LIKE '%plan de redressement%' OR a.nature LIKE '%plan de sauvegarde%'
                        OR a.nature LIKE '%plan de continuation%' OR a.nature LIKE 'Jugement mettant fin %'
                        OR a.nature LIKE 'Jugement de reprise %')
                   AND a.nature NOT LIKE 'Jugement de d_signation%' AND a.nature NOT LIKE 'Autre jugement pronon_ant%') r
           WHERE r.rang = 1) e ON e.company_id = c.id
LEFT JOIN (SELECT z.company_id, z.profit, z.equity
           FROM (SELECT fd.company_id, fd.profit, fd.equity,
                        ROW_NUMBER() OVER (PARTITION BY fd.company_id ORDER BY fd.fiscal_year_end DESC, fd.id DESC) AS rang
                 FROM financial_data fd) z
           WHERE z.rang = 1) f ON f.company_id = c.id
WHERE c.deleted_at IS NULL AND c.siren <> '';

SELECT 'MC1' AS mesure, NOW() AS lu_utc,
       SUM(e.etat IN ('liquidation', 'redressement', 'sauvegarde', 'type_inconnu')) AS cibles,
       SUM(e.etat IN ('liquidation', 'redressement', 'sauvegarde', 'type_inconnu') AND c.is_target = 1) AS dont_cibles_du_code,
       SUM(c.is_target = 1) AS cibles_du_code,
       SUM(c.is_target = 1 AND e.etat = 'cessee') AS code_cessee,
       SUM(c.is_target = 1 AND e.etat = 'close') AS code_close,
       SUM(c.is_target = 1 AND e.etat = 'sous_plan') AS code_sous_plan,
       SUM(c.is_target = 1 AND e.etat IS NULL) AS code_sans_jugement
FROM companies c
LEFT JOIN (SELECT r.company_id, r.etat
           FROM (SELECT a.company_id,
                        CASE
                          WHEN a.famille_j LIKE 'Jugement de cl_ture%' AND a.nature LIKE '%insuffisance d%' THEN 'cessee'
                          WHEN a.famille_j LIKE 'Jugement de cl_ture%' OR a.famille_j LIKE 'R_tractation%'
                               OR (a.nature LIKE 'Jugement mettant fin %' AND a.nature NOT LIKE '%ouvrant%') THEN 'close'
                          WHEN a.nature LIKE 'Jugement arr_tant le plan de sauvegarde%'
                               OR a.nature LIKE 'Jugement de plan de redressement%'
                               OR (a.nature LIKE 'Jugement modifiant le plan de%' AND a.nature NOT LIKE '%cession%') THEN 'sous_plan'
                          WHEN a.nature LIKE '%liquidation%' THEN 'liquidation'
                          WHEN a.nature LIKE '%redressement%' THEN 'redressement'
                          WHEN a.nature LIKE '%sauvegarde%' OR a.nature LIKE '%sortie de crise%' THEN 'sauvegarde'
                          ELSE 'type_inconnu'
                        END AS etat,
                        ROW_NUMBER() OVER (PARTITION BY a.company_id ORDER BY a.date DESC, a.id DESC) AS rang
                 FROM (SELECT x.id, x.company_id, x.date,
                              JSON_UNQUOTE(JSON_EXTRACT(x.j, '$.famille')) AS famille_j,
                              JSON_UNQUOTE(JSON_EXTRACT(x.j, '$.nature')) AS nature
                       FROM (SELECT b.id, b.company_id, b.date,
                                    IF(JSON_VALID(SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 3), ' | ', -1)),
                                       SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 3), ' | ', -1), NULL) AS j
                             FROM bodacc_announcements b
                             WHERE SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 2), ' | ', -1) LIKE 'Proc_dures collectives') x) a
                 WHERE (a.famille_j LIKE 'Jugement d_ouverture%' OR a.famille_j LIKE 'Jugement pronon_ant%'
                        OR a.famille_j LIKE 'Jugement de cl_ture%' OR a.famille_j LIKE 'R_tractation%'
                        OR a.nature LIKE '%plan de redressement%' OR a.nature LIKE '%plan de sauvegarde%'
                        OR a.nature LIKE '%plan de continuation%' OR a.nature LIKE 'Jugement mettant fin %'
                        OR a.nature LIKE 'Jugement de reprise %')
                   AND a.nature NOT LIKE 'Jugement de d_signation%' AND a.nature NOT LIKE 'Autre jugement pronon_ant%') r
           WHERE r.rang = 1) e ON e.company_id = c.id
WHERE c.deleted_at IS NULL AND c.siren <> '';

SELECT 'MV1' AS mesure, NOW() AS lu_utc, COUNT(*) AS societes_actives,
       SUM(d.detention) AS detention,
       SUM(NOT d.detention AND NOT d.taille) AS sans_taille,
       SUM(NOT d.detention AND d.taille AND d.en_procedure) AS en_procedure,
       SUM(NOT d.detention AND d.taille AND NOT d.en_procedure AND d.a_vendu) AS a_vendu_2_ans,
       SUM(d.vendeur) AS vendeurs,
       SUM(d.vendeur AND d.salaries) AS dont_avec_salaries,
       SUM(d.vendeur AND d.fragile) AS dont_fragiles,
       SUM(d.vendeur AND d.en_base) AS dont_dans_companies,
       SUM(d.vendeur AND d.vendeur_du_code) AS dont_vendeurs_du_code,
       SUM(NOT d.vendeur AND d.vendeur_du_code) AS vendeurs_du_code_ecartes,
       (SELECT COUNT(*) FROM vendeur_potentiels vp2
          LEFT JOIN sirene_entreprises s2 ON s2.siren = vp2.siren
         WHERE vp2.is_patrimonial = 0 AND s2.id IS NULL) AS vendeurs_du_code_hors_sirene
FROM (SELECT COALESCE(s.categorie_juridique IN ('6521', '6534', '6536', '6539', '6540', '6541', '6542', '6599')
                       OR LEFT(s.code_naf, 5) IN ('64.20', '66.30') OR LEFT(s.code_naf, 4) IN ('6420', '6630'), 0) AS detention,
             COALESCE(s.tranche_effectif BETWEEN '01' AND '53', 0) AS salaries,
             COALESCE(s.tranche_effectif BETWEEN '01' AND '53', 0) OR COALESCE(f.revenue > 0, 0) AS taille,
             COALESCE(e.etat IN ('liquidation', 'redressement', 'sauvegarde', 'type_inconnu'), 0) AS en_procedure,
             v.siren IS NOT NULL AS a_vendu,
             COALESCE(e.etat = 'sous_plan', 0) OR COALESCE(f.profit < 0, 0) OR COALESCE(f.equity < 0, 0) AS fragile,
             c.id IS NOT NULL AS en_base,
             vp.siren IS NOT NULL AS vendeur_du_code,
             NOT COALESCE(s.categorie_juridique IN ('6521', '6534', '6536', '6539', '6540', '6541', '6542', '6599')
                          OR LEFT(s.code_naf, 5) IN ('64.20', '66.30') OR LEFT(s.code_naf, 4) IN ('6420', '6630'), 0)
               AND (COALESCE(s.tranche_effectif BETWEEN '01' AND '53', 0) OR COALESCE(f.revenue > 0, 0))
               AND NOT COALESCE(e.etat IN ('liquidation', 'redressement', 'sauvegarde', 'type_inconnu'), 0)
               AND v.siren IS NULL AS vendeur
      FROM sirene_entreprises s
      LEFT JOIN companies c ON c.siren = s.siren AND c.deleted_at IS NULL
      LEFT JOIN vendeur_potentiels vp ON vp.siren = s.siren AND vp.is_patrimonial = 0
      LEFT JOIN (SELECT r.company_id, r.etat
                 FROM (SELECT a.company_id,
                              CASE
                                WHEN a.famille_j LIKE 'Jugement de cl_ture%' AND a.nature LIKE '%insuffisance d%' THEN 'cessee'
                                WHEN a.famille_j LIKE 'Jugement de cl_ture%' OR a.famille_j LIKE 'R_tractation%'
                                     OR (a.nature LIKE 'Jugement mettant fin %' AND a.nature NOT LIKE '%ouvrant%') THEN 'close'
                                WHEN a.nature LIKE 'Jugement arr_tant le plan de sauvegarde%'
                                     OR a.nature LIKE 'Jugement de plan de redressement%'
                                     OR (a.nature LIKE 'Jugement modifiant le plan de%' AND a.nature NOT LIKE '%cession%') THEN 'sous_plan'
                                WHEN a.nature LIKE '%liquidation%' THEN 'liquidation'
                                WHEN a.nature LIKE '%redressement%' THEN 'redressement'
                                WHEN a.nature LIKE '%sauvegarde%' OR a.nature LIKE '%sortie de crise%' THEN 'sauvegarde'
                                ELSE 'type_inconnu'
                              END AS etat,
                              ROW_NUMBER() OVER (PARTITION BY a.company_id ORDER BY a.date DESC, a.id DESC) AS rang
                       FROM (SELECT x.id, x.company_id, x.date,
                                    JSON_UNQUOTE(JSON_EXTRACT(x.j, '$.famille')) AS famille_j,
                                    JSON_UNQUOTE(JSON_EXTRACT(x.j, '$.nature')) AS nature
                             FROM (SELECT b.id, b.company_id, b.date,
                                          IF(JSON_VALID(SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 3), ' | ', -1)),
                                             SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 3), ' | ', -1), NULL) AS j
                                   FROM bodacc_announcements b
                                   WHERE SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 2), ' | ', -1) LIKE 'Proc_dures collectives') x) a
                       WHERE (a.famille_j LIKE 'Jugement d_ouverture%' OR a.famille_j LIKE 'Jugement pronon_ant%'
                              OR a.famille_j LIKE 'Jugement de cl_ture%' OR a.famille_j LIKE 'R_tractation%'
                              OR a.nature LIKE '%plan de redressement%' OR a.nature LIKE '%plan de sauvegarde%'
                              OR a.nature LIKE '%plan de continuation%' OR a.nature LIKE 'Jugement mettant fin %'
                              OR a.nature LIKE 'Jugement de reprise %')
                         AND a.nature NOT LIKE 'Jugement de d_signation%' AND a.nature NOT LIKE 'Autre jugement pronon_ant%') r
                 WHERE r.rang = 1) e ON e.company_id = c.id
      LEFT JOIN (SELECT z.company_id, z.revenue, z.profit, z.equity
                 FROM (SELECT fd.company_id, fd.revenue, fd.profit, fd.equity,
                              ROW_NUMBER() OVER (PARTITION BY fd.company_id ORDER BY fd.fiscal_year_end DESC, fd.id DESC) AS rang
                       FROM financial_data fd) z
                 WHERE z.rang = 1) f ON f.company_id = c.id
      LEFT JOIN (SELECT DISTINCT w.siren
                 FROM (SELECT n.siren
                         FROM ma_news n
                        WHERE n.is_relevant = 1 AND n.siren <> '' AND n.type_operation IN ('rachat', 'acquisition', 'reprise', 'cession')
                          AND n.date_publication >= CURDATE() - INTERVAL 2 YEAR
                       UNION ALL
                       SELECT co.siren
                         FROM (SELECT b.company_id, b.date,
                                      JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 3), ' | ', -1)),
                                                                   SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 3), ' | ', -1), NULL), '$.nature')) AS nature
                                 FROM bodacc_announcements b
                                WHERE SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 2), ' | ', -1) LIKE 'Proc_dures collectives') p
                         JOIN companies co ON co.id = p.company_id AND co.deleted_at IS NULL AND co.siren <> ''
                        WHERE p.nature LIKE 'Jugement arr_tant un plan de cession%' AND p.date >= CURDATE() - INTERVAL 2 YEAR
                          AND NOT EXISTS (SELECT 1 FROM bodacc_announcements rs
                                           WHERE rs.company_id = p.company_id AND rs.date >= p.date
                                             AND rs.content LIKE '%solution du plan de cession%')
                       UNION ALL
                       SELECT k.cedant
                         FROM (SELECT REPLACE(IF(JSON_VALID(JSON_UNQUOTE(JSON_EXTRACT(b.bodacc_raw, '$.fields.listeprecedentproprietaire'))),
                                                 JSON_UNQUOTE(JSON_EXTRACT(JSON_UNQUOTE(JSON_EXTRACT(b.bodacc_raw, '$.fields.listeprecedentproprietaire')),
                                                                           '$.personne[0].numeroImmatriculation.numeroIdentification')), NULL), ' ', '') AS cedant,
                                      b.siren, b.date_publication
                                 FROM bodacc_scan b
                                WHERE b.type_annonce = 'cession_fonds' AND b.date_publication >= CURDATE() - INTERVAL 2 YEAR
                                  AND COALESCE(b.sous_type, '') NOT IN ('rectificatif', 'annulation')
                                  AND (b.categorie_vente IS NULL OR (b.categorie_vente NOT LIKE 'Apport%' AND b.categorie_vente NOT LIKE 'Attribution%'))) k
                        WHERE k.cedant REGEXP '^[0-9]{9}$' AND k.cedant <> k.siren
                          AND EXISTS (SELECT 1 FROM bodacc_scan rd
                                       WHERE rd.siren = k.cedant AND rd.type_annonce = 'radiation' AND rd.date_publication >= k.date_publication)) w) v
             ON v.siren = s.siren) d;

SELECT 'MA1' AS mesure, NOW() AS lu_utc,
       COUNT(DISTINCT v.siren) AS a_vendu,
       COUNT(DISTINCT IF(v.preuve = 'presse', v.siren, NULL)) AS presse,
       COUNT(DISTINCT IF(v.preuve = 'tribunal', v.siren, NULL)) AS tribunal,
       COUNT(DISTINCT IF(v.preuve = 'fonds', v.siren, NULL)) AS fonds_cedant_radie,
       (SELECT COUNT(DISTINCT k.cedant)
          FROM (SELECT REPLACE(IF(JSON_VALID(JSON_UNQUOTE(JSON_EXTRACT(b.bodacc_raw, '$.fields.listeprecedentproprietaire'))),
                                  JSON_UNQUOTE(JSON_EXTRACT(JSON_UNQUOTE(JSON_EXTRACT(b.bodacc_raw, '$.fields.listeprecedentproprietaire')),
                                                            '$.personne[0].numeroImmatriculation.numeroIdentification')), NULL), ' ', '') AS cedant,
                       b.siren
                  FROM bodacc_scan b
                 WHERE b.type_annonce = 'cession_fonds' AND b.date_publication >= CURDATE() - INTERVAL 2 YEAR
                   AND COALESCE(b.sous_type, '') NOT IN ('rectificatif', 'annulation')
                   AND (b.categorie_vente IS NULL OR (b.categorie_vente NOT LIKE 'Apport%' AND b.categorie_vente NOT LIKE 'Attribution%'))) k
         WHERE k.cedant REGEXP '^[0-9]{9}$' AND k.cedant <> k.siren) AS fonds_cedants_tous,
       COUNT(DISTINCT IF(c.id IS NOT NULL, v.siren, NULL)) AS dont_dans_companies,
       COUNT(DISTINCT IF(vp.siren IS NOT NULL, v.siren, NULL)) AS dont_vendeurs_du_code
FROM (SELECT n.siren, 'presse' AS preuve
        FROM ma_news n
       WHERE n.is_relevant = 1 AND n.siren <> '' AND n.type_operation IN ('rachat', 'acquisition', 'reprise', 'cession')
         AND n.date_publication >= CURDATE() - INTERVAL 2 YEAR
      UNION ALL
      SELECT co.siren, 'tribunal'
        FROM (SELECT b.company_id, b.date,
                     JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 3), ' | ', -1)),
                                                  SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 3), ' | ', -1), NULL), '$.nature')) AS nature
                FROM bodacc_announcements b
               WHERE SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 2), ' | ', -1) LIKE 'Proc_dures collectives') p
        JOIN companies co ON co.id = p.company_id AND co.deleted_at IS NULL AND co.siren <> ''
       WHERE p.nature LIKE 'Jugement arr_tant un plan de cession%' AND p.date >= CURDATE() - INTERVAL 2 YEAR
         AND NOT EXISTS (SELECT 1 FROM bodacc_announcements rs
                          WHERE rs.company_id = p.company_id AND rs.date >= p.date
                            AND rs.content LIKE '%solution du plan de cession%')
      UNION ALL
      SELECT k.cedant, 'fonds'
        FROM (SELECT REPLACE(IF(JSON_VALID(JSON_UNQUOTE(JSON_EXTRACT(b.bodacc_raw, '$.fields.listeprecedentproprietaire'))),
                                JSON_UNQUOTE(JSON_EXTRACT(JSON_UNQUOTE(JSON_EXTRACT(b.bodacc_raw, '$.fields.listeprecedentproprietaire')),
                                                          '$.personne[0].numeroImmatriculation.numeroIdentification')), NULL), ' ', '') AS cedant,
                     b.siren, b.date_publication
                FROM bodacc_scan b
               WHERE b.type_annonce = 'cession_fonds' AND b.date_publication >= CURDATE() - INTERVAL 2 YEAR
                 AND COALESCE(b.sous_type, '') NOT IN ('rectificatif', 'annulation')
                 AND (b.categorie_vente IS NULL OR (b.categorie_vente NOT LIKE 'Apport%' AND b.categorie_vente NOT LIKE 'Attribution%'))) k
       WHERE k.cedant REGEXP '^[0-9]{9}$' AND k.cedant <> k.siren
         AND EXISTS (SELECT 1 FROM bodacc_scan rd
                      WHERE rd.siren = k.cedant AND rd.type_annonce = 'radiation' AND rd.date_publication >= k.date_publication)) v
LEFT JOIN companies c ON c.siren = v.siren AND c.deleted_at IS NULL
LEFT JOIN vendeur_potentiels vp ON vp.siren = v.siren AND vp.is_patrimonial = 0;
