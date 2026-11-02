-- Complément de l'audit des annonces de cession, de la presse M&A et des tables de travail
-- (D1f, #291) : listings, ma_news, csv_imports, vendeur_potentiels_new. En lecture seule.
--
-- Mesures AN0 à AN16 ; chaque ligne commence par le nom de sa mesure, sauf les deux plans
-- d'AN7e (EXPLAIN), précédés de leur étiquette. Aucune donnée personnelle ni aucun texte libre ne
-- sort : comptes, identifiants, dates, et les codes fixés par l'application (`source`,
-- `motif_cession`, noms de commandes, statuts, confiances). Aucun SIREN, titre, nom, adresse ni URL.
--
-- Prod, depuis la machine de l'utilisateur, à la racine du dépôt :
--   ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql --default-character-set=utf8mb4 -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\"'" < database/audit/complement-divers-annonces.sql > database/audit/complement-divers-annonces-prod.txt
-- Dev :
--   docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database/audit/complement-divers-annonces.sql
--
-- Sans `-t` : colonnes séparées par des tabulations, une ligne d'en-tête avant chaque résultat.
-- Heures en UTC (`time_zone`), comme l'application.
--
-- Coût (tailles de prod, mesures-prod-2026-10-20.txt) : AN9a et AN9b lisent chacune le JSON des
-- cessions BODACC publiées depuis le 2025-06-01 dans bodacc_scan (14163.52 Mo, 1497024 lignes),
-- une seule fois par requête, puis cherchent chaque SIREN d'annonce par l'index `siren` ; AN12 lit
-- toute la table companies (260.28 Mo) ; AN9b et AN10 cherchent par index unique dans
-- vendeur_scores (568.89 Mo), vendeur_potentiels (133.34 Mo), companies et sirene_entreprises
-- (2246.77 Mo) ; le reste lit listings (2.05 Mo), ma_news (1.88 Mo), csv_imports (0.05 Mo),
-- vendeur_potentiels_new (0.25 Mo), cron_runs (10.55 Mo, depuis le 2026-08-17) et
-- information_schema. AN9 et AN12 viennent en dernier : si l'une dépasse le délai de 5 min,
-- les autres mesures sont déjà écrites.
-- Créneau (bootstrap/app.php, heure de Paris) : de 15:00 à 15:45, un jour quelconque. Écrivent les
-- tables mesurées : ma:watch-rss 06:30 (ma_news), listings:scrape 07:00, listings:resolve-sirens
-- 08:00, listings:geocode 08:30, listings:cleanup dimanche 09:00 (listings ; resolve-sirens écrit
-- aussi vendeur_scores, scrape les colonnes listing_* de companies), vendeur:rebuild-potentiels
-- 00:45 (vendeur_potentiels_new, vendeur_potentiels) ; écrivent les tables lues en appui :
-- vendeur:calculate-scores 00:30 et dimanche 22:00 (vendeur_scores), enrich:geocode 04:00
-- (coordonnées de companies), bodacc:fix-naf 06:00, bodacc:scan 11:00 et bodacc:scan-year 21:00
-- (bodacc_scan), enrich:annuaire 12:00 (companies), bodacc:reenrich-cession-naf 16:00
-- (bodacc_scan) ; chaque tâche planifiée écrit une ligne cron_runs à sa fin (AN8 ne lit que
-- les jours passés et le jour même). csv_imports n'a aucun écrivain.

SET SESSION max_execution_time = 300000;
SET SESSION TRANSACTION READ ONLY;
SET SESSION information_schema_stats_expiry = 0;
SET SESSION group_concat_max_len = 65536;
SET time_zone = '+00:00';

-- AN0 : heure de départ, version du serveur, mode du compteur AUTO_INCREMENT.
SELECT 'AN0' AS mesure, NOW() AS lancee_a, @@version AS version, @@global.innodb_autoinc_lock_mode AS mode_compteur;

-- AN1a (Q1, Q7 de listings, ma_news, csv_imports) : lignes et plus grand id. Le COUNT(*) ouvre
-- la table : un compteur AUTO_INCREMENT lu avant vaut NULL depuis le démarrage du serveur
-- (preuves de rcs_changes_2025, dernière section).
SELECT 'AN1a' AS mesure, 'listings' AS table_lue, COUNT(*) AS lignes, MAX(id) AS plus_grand_id FROM listings
UNION ALL SELECT 'AN1a', 'ma_news', COUNT(*), MAX(id) FROM ma_news
UNION ALL SELECT 'AN1a', 'csv_imports', COUNT(*), MAX(id) FROM csv_imports;

-- AN2 (Q7 de vendeur_potentiels_new) : lignes de la table de travail si elle existe.
SET @an2 = IF((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'vendeur_potentiels_new') = 1,
  'SELECT ''AN2'' AS mesure, COUNT(*) AS lignes, MAX(id) AS plus_grand_id FROM vendeur_potentiels_new',
  'SELECT ''AN2'' AS mesure, ''table absente'' AS lignes, NULL AS plus_grand_id');
PREPARE an2 FROM @an2;
EXECUTE an2;
DEALLOCATE PREPARE an2;

-- AN1b (Q1) : création, compteur, taille et nombre d'index des cinq tables.
SELECT 'AN1b' AS mesure, t.table_name, t.create_time, t.auto_increment, t.table_rows AS lignes_estimees,
  ROUND((t.data_length + t.index_length) / 1048576, 2) AS mo,
  (SELECT COUNT(DISTINCT s.index_name) FROM information_schema.statistics s WHERE s.table_schema = t.table_schema AND s.table_name = t.table_name) AS nb_index
FROM information_schema.tables t
WHERE t.table_schema = DATABASE() AND t.table_name IN ('listings', 'ma_news', 'csv_imports', 'vendeur_potentiels', 'vendeur_potentiels_new')
ORDER BY t.table_name;

-- AN3 (Q1 de csv_imports) : clés étrangères qui touchent les trois tables, ENUM du statut.
SELECT 'AN3a' AS mesure, constraint_name, table_name, referenced_table_name, delete_rule, update_rule
FROM information_schema.referential_constraints
WHERE constraint_schema = DATABASE() AND (referenced_table_name IN ('csv_imports', 'listings', 'ma_news') OR table_name IN ('csv_imports', 'listings', 'ma_news'));
SELECT 'AN3b' AS mesure, column_type AS statut FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'csv_imports' AND column_name = 'status';

-- AN4 (Q1) : empreinte des colonnes (à comparer à la dev, même réglage group_concat_max_len)
-- et index des tables.
SELECT 'AN4a' AS mesure, c.table_name, COUNT(*) AS colonnes,
  CRC32(GROUP_CONCAT(CONCAT_WS(':', c.column_name, c.column_type, c.is_nullable, IFNULL(c.column_default, 'NULL'), c.extra) ORDER BY c.ordinal_position SEPARATOR ',')) AS empreinte_colonnes
FROM information_schema.columns c
WHERE c.table_schema = DATABASE() AND c.table_name IN ('listings', 'ma_news', 'csv_imports', 'vendeur_potentiels', 'vendeur_potentiels_new')
GROUP BY c.table_name ORDER BY c.table_name;
SELECT 'AN4b' AS mesure, s.table_name, s.index_name, MAX(s.non_unique = 0) AS est_unique, GROUP_CONCAT(s.column_name ORDER BY s.seq_in_index) AS colonnes
FROM information_schema.statistics s
WHERE s.table_schema = DATABASE() AND s.table_name IN ('listings', 'ma_news', 'csv_imports')
GROUP BY s.table_name, s.index_name ORDER BY s.table_name, s.index_name;

-- AN5 (Q7, Q8 de listings) : annonces par source et par date de création, avant ou après la
-- copie de la dev (2026-08-17 15:00 UTC).
SELECT 'AN5' AS mesure, source, IF(created_at < '2026-08-17 15:00:00', 'avant', 'apres') AS creee_2026_08_17,
  COUNT(*) AS lignes, SUM(is_active = 1) AS actives, SUM(siren IS NOT NULL) AS avec_siren,
  SUM(siren_confidence = 100) AS confiance_100, SUM(siren_confidence < 100) AS confiance_sous_100,
  SUM(is_active = 1 AND siren IS NULL) AS actives_sans_siren,
  SUM(commune IS NOT NULL AND commune <> '') AS avec_commune, SUM(latitude IS NOT NULL) AS geocodees,
  SUM(is_active = 1 AND commune IS NOT NULL AND commune <> '' AND (latitude IS NULL OR longitude IS NULL)) AS actives_a_geocoder,
  SUM(motif_cession IS NOT NULL) AS avec_motif, SUM(secteur_raw IS NOT NULL) AS avec_secteur,
  SUM(ca_min IS NOT NULL) AS avec_ca, SUM(ca_min = ca_max) AS ca_min_egal_max, SUM(prix_demande = 1) AS prix_1_euro,
  SUM(is_active = 1 AND updated_at < NOW() - INTERVAL 30 DAY) AS actives_non_revues_30_j,
  MAX(IF(is_active = 0, id, NULL)) AS plus_grand_id_inactif, MIN(created_at) AS premiere, MAX(created_at) AS derniere
FROM listings GROUP BY source, creee_2026_08_17 ORDER BY source, creee_2026_08_17 DESC;

-- AN6 (Q8 de listings) : motifs par source (valeurs fixées par les scrapers).
SELECT 'AN6' AS mesure, source, motif_cession, COUNT(*) AS lignes FROM listings GROUP BY source, motif_cession ORDER BY source, lignes DESC;

-- AN7 (Q8 de listings) : ce que lisent listings:cleanup (getActiveUrls, LIMIT 500 sans ORDER BY)
-- et listings:resolve-sirens (getUnresolved, LIMIT 200 sans ORDER BY), par leurs requêtes
-- exactes, et leurs plans.
SELECT 'AN7a' AS mesure, COUNT(*) AS lues_par_cleanup, MIN(l.id) AS id_min, MAX(l.id) AS id_max,
  SUM(l.source = 'jal') AS jal, SUM(l.source = 'greffe') AS greffe, SUM(l.source = 'transentreprise') AS transentreprise
FROM (SELECT source, external_id, url FROM listings WHERE is_active = 1 LIMIT 500) w
JOIN listings l ON l.source = w.source AND l.external_id = w.external_id;
SELECT 'AN7b' AS mesure, COUNT(*) AS actives, SUM(w.external_id IS NULL) AS hors_fenetre_cleanup,
  SUM(w.external_id IS NULL AND a.source IN ('jal', 'greffe')) AS jal_greffe_hors_fenetre,
  (SELECT MAX(id) FROM listings WHERE is_active = 0) AS plus_grand_id_inactif
FROM listings a
LEFT JOIN (SELECT source, external_id, url FROM listings WHERE is_active = 1 LIMIT 500) w ON w.source = a.source AND w.external_id = a.external_id
WHERE a.is_active = 1;
SELECT 'AN7c' AS mesure, COUNT(*) AS lues_par_resolve_sirens, MIN(id) AS id_min, MAX(id) AS id_max,
  SUM(source = 'jal') AS jal, SUM(source = 'greffe') AS greffe, SUM(source = 'transentreprise') AS transentreprise
FROM (SELECT * FROM listings WHERE siren IS NULL AND is_active = 1 LIMIT 200) w;
SELECT 'AN7d' AS mesure, COUNT(*) AS actives_sans_siren, SUM(w.id IS NULL) AS hors_fenetre_resolve,
  SUM(w.id IS NULL AND a.source IN ('jal', 'greffe')) AS jal_greffe_hors_fenetre
FROM listings a
LEFT JOIN (SELECT * FROM listings WHERE siren IS NULL AND is_active = 1 LIMIT 200) w ON w.id = a.id
WHERE a.siren IS NULL AND a.is_active = 1;
SELECT 'AN7e' AS mesure, 'plans de getActiveUrls puis de getUnresolved' AS objet;
EXPLAIN SELECT source, external_id, url FROM listings WHERE is_active = 1 LIMIT 500;
EXPLAIN SELECT * FROM listings WHERE siren IS NULL AND is_active = 1 LIMIT 200;

-- AN8 (Q8 de ma_news et de listings) : par jour depuis la copie, fin des tâches du matin (UTC)
-- et SIREN trouvés ; la presse et le résolveur des annonces tournent-ils pendant bodacc:fix-naf,
-- qui appelle la même API ?
SELECT 'AN8' AS mesure, j.jour, j.fin_fix_naf, j.fin_ma_watch, j.fin_scrape, j.fin_resolve,
  (SELECT COUNT(*) FROM ma_news n WHERE n.created_at >= j.jour AND n.created_at < j.jour + INTERVAL 1 DAY) AS articles_crees,
  (SELECT COUNT(*) FROM ma_news n WHERE n.siren_resolved_at >= j.jour AND n.siren_resolved_at < j.jour + INTERVAL 1 DAY) AS sirens_presse,
  (SELECT COUNT(*) FROM listings l WHERE l.created_at >= j.jour AND l.created_at < j.jour + INTERVAL 1 DAY) AS annonces_creees,
  (SELECT COUNT(*) FROM listings l WHERE l.siren_confidence < 100 AND l.siren_resolved_at >= j.jour AND l.siren_resolved_at < j.jour + INTERVAL 1 DAY) AS sirens_annonces_sous_100,
  (SELECT COUNT(*) FROM listings l WHERE l.siren_confidence = 100 AND l.siren_resolved_at >= j.jour AND l.siren_resolved_at < j.jour + INTERVAL 1 DAY) AS sirens_annonces_100,
  j.statuts
FROM (SELECT DATE(ran_at) AS jour,
        MAX(IF(command = 'bodacc:fix-naf', TIME(ran_at), NULL)) AS fin_fix_naf,
        MAX(IF(command = 'ma:watch-rss', TIME(ran_at), NULL)) AS fin_ma_watch,
        MAX(IF(command = 'listings:scrape', TIME(ran_at), NULL)) AS fin_scrape,
        MAX(IF(command = 'listings:resolve-sirens', TIME(ran_at), NULL)) AS fin_resolve,
        GROUP_CONCAT(CONCAT(SUBSTRING_INDEX(command, ':', -1), '=', status) ORDER BY ran_at SEPARATOR ' ') AS statuts
      FROM cron_runs
      WHERE ran_at >= '2026-08-17' AND (command IN ('bodacc:fix-naf', 'ma:watch-rss') OR command LIKE 'listings:%')
      GROUP BY DATE(ran_at)) j
ORDER BY j.jour;

-- AN10 (Q8 de listings) : SIREN des annonces comparés à SIRENE (nom égal au secteur cherché
-- pour Transentreprise, au titre pour JAL et Greffe) et à companies ; comptes seulement.
SELECT 'AN10' AS mesure, l.source, l.siren_confidence, COUNT(*) AS annonces, SUM(l.is_active = 1) AS actives,
  SUM(s.siren IS NOT NULL) AS dans_sirene, SUM(LOWER(s.raison_sociale) = LOWER(l.secteur_raw)) AS nom_sirene_egal_secteur,
  SUM(LOWER(s.raison_sociale) = LOWER(l.titre)) AS nom_sirene_egal_titre, SUM(c.id IS NOT NULL) AS dans_companies,
  SUM(l.siren_resolved_at > l.created_at + INTERVAL 1 HOUR) AS resolues_plus_d_une_heure_apres
FROM listings l
LEFT JOIN sirene_entreprises s ON s.siren = l.siren
LEFT JOIN companies c ON c.siren = l.siren AND c.deleted_at IS NULL
WHERE l.siren IS NOT NULL
GROUP BY l.source, l.siren_confidence ORDER BY l.source, l.siren_confidence;

-- AN11 (Q8 de listings) : âge des annonces actives par source.
SELECT 'AN11' AS mesure, source, COUNT(*) AS actives, SUM(date_publication < CURDATE() - INTERVAL 180 DAY) AS publiees_il_y_a_plus_de_180_j,
  SUM(date_publication < CURDATE() - INTERVAL 365 DAY) AS publiees_il_y_a_plus_d_un_an, MIN(date_publication) AS plus_ancienne, MAX(date_publication) AS plus_recente,
  SUM(date_publication = DATE(created_at)) AS datees_du_jour_de_creation
FROM listings WHERE is_active = 1 GROUP BY source ORDER BY source;

-- AN13 (Q9 de listings) : les comptes des écrans (tuile « En vente officiellement », case
-- « Annonces officielles », Admin, filtre de la page Vendeurs).
SELECT 'AN13' AS mesure, (SELECT COUNT(*) FROM listings WHERE is_active = 1) AS annonces_actives,
  (SELECT COUNT(*) FROM listings WHERE is_active = 1 AND siren IS NOT NULL) AS tuile_en_vente,
  (SELECT COUNT(DISTINCT siren) FROM listings WHERE is_active = 1 AND siren IS NOT NULL) AS case_et_admin,
  (SELECT COUNT(DISTINCT siren) FROM listings WHERE is_active = 1 AND siren IS NOT NULL AND source IN ('jal', 'greffe')) AS sirens_jal_greffe,
  (SELECT COUNT(*) FROM vendeur_potentiels WHERE has_active_listing = 1 AND is_patrimonial = 0) AS filtre_vendeurs,
  (SELECT COUNT(DISTINCT l.siren) FROM listings l JOIN vendeur_scores vs ON vs.siren = l.siren WHERE l.is_active = 1) AS sirens_avec_score_vendeur,
  (SELECT COUNT(*) FROM (SELECT siren FROM listings WHERE is_active = 1 AND siren IS NOT NULL GROUP BY siren HAVING COUNT(*) > 1) d) AS sirens_a_plusieurs_annonces;

-- AN14 (Q7, Q8 de ma_news) : presse par mois de création.
SELECT 'AN14' AS mesure, DATE_FORMAT(created_at, '%Y-%m') AS mois, COUNT(*) AS articles, SUM(claude_processed = 0) AS en_attente,
  SUM(is_relevant = 1) AS pertinents, SUM(is_relevant = 1 AND cible IS NOT NULL AND cible <> '') AS pertinents_avec_cible,
  SUM(siren IS NOT NULL) AS avec_siren,
  SUM(claude_processed = 1 AND is_relevant = 0 AND type_operation IS NULL AND montant_euros IS NULL AND acheteur IS NULL AND cible IS NULL AND ville IS NULL AND secteur IS NULL AND is_pme IS NULL AND pays_acheteur IS NULL) AS signature_neutre,
  SUM(is_pme IS NULL) AS is_pme_nul, SUM(date_publication < DATE(created_at) - INTERVAL 365 DAY) AS publies_plus_d_un_an_avant,
  SUM(date_publication < '2026-01-01') AS publies_avant_2026
FROM ma_news GROUP BY mois WITH ROLLUP;

-- AN15 (Q8 de ma_news) : jours de création à 10 signatures neutres ou plus (un lot de 10 en échec
-- en laisse 10 ; la signature ne prouve pas l'échec).
SELECT 'AN15' AS mesure, DATE(created_at) AS jour, COUNT(*) AS articles,
  SUM(claude_processed = 1 AND is_relevant = 0 AND type_operation IS NULL AND montant_euros IS NULL AND acheteur IS NULL AND cible IS NULL AND ville IS NULL AND secteur IS NULL AND is_pme IS NULL AND pays_acheteur IS NULL) AS signature_neutre
FROM ma_news GROUP BY jour HAVING signature_neutre >= 10 ORDER BY jour;

-- AN16 (Q8 de ma_news) : confiance des SIREN, doublons, colonne jamais écrite.
SELECT 'AN16a' AS mesure, siren_confidence, COUNT(*) AS articles, SUM(ville IS NOT NULL) AS avec_ville, COUNT(DISTINCT siren) AS sirens
FROM ma_news WHERE siren IS NOT NULL GROUP BY siren_confidence ORDER BY siren_confidence;
SELECT 'AN16b' AS mesure, (SELECT COUNT(*) FROM (SELECT external_id FROM ma_news GROUP BY external_id HAVING COUNT(*) > 1) d) AS articles_sous_deux_sources,
  (SELECT COUNT(*) FROM (SELECT titre FROM ma_news GROUP BY titre HAVING COUNT(*) > 1) t) AS titres_en_double,
  (SELECT COUNT(*) FROM ma_news WHERE entreprises_raw IS NOT NULL) AS entreprises_raw_renseigne;

-- AN12 (Q8 de listings) : annonces géocodées loin de leur département ; référence : position
-- moyenne des entreprises géocodées du département (20 au moins), Corse ramenée à 20.
SELECT 'AN12' AS mesure, l.source, l.dept REGEXP '^9[78]' AS outre_mer, COUNT(*) AS geocodees, SUM(ref.dept IS NULL) AS sans_reference,
  SUM(ST_Distance_Sphere(POINT(l.longitude, l.latitude), POINT(ref.lng, ref.lat)) > 150000) AS plus_de_150_km,
  SUM(ST_Distance_Sphere(POINT(l.longitude, l.latitude), POINT(ref.lng, ref.lat)) > 250000) AS plus_de_250_km,
  ROUND(MAX(ST_Distance_Sphere(POINT(l.longitude, l.latitude), POINT(ref.lng, ref.lat))) / 1000) AS max_km
FROM (SELECT source, latitude, longitude, CASE WHEN LOWER(departement) IN ('2a', '2b') THEN '20' ELSE departement END AS dept FROM listings WHERE latitude IS NOT NULL) l
LEFT JOIN (SELECT CASE WHEN postal_code REGEXP '^9[78]' THEN LEFT(postal_code, 3) WHEN postal_code LIKE '20%' THEN '20' ELSE LEFT(postal_code, 2) END AS dept,
             AVG(latitude) AS lat, AVG(longitude) AS lng
           FROM companies WHERE deleted_at IS NULL AND latitude IS NOT NULL AND longitude IS NOT NULL AND postal_code REGEXP '^[0-9]{5}$'
           GROUP BY dept HAVING COUNT(*) >= 20) ref ON ref.dept = l.dept
GROUP BY l.source, outre_mer ORDER BY l.source, outre_mer;

-- AN9 (Q8 de listings) : le SIREN d'une annonce est-il celui du cédant ou de l'acquéreur d'une
-- cession BODACC publiée de 30 jours avant à 180 jours après l'annonce ? Sur une cession, `siren`
-- est l'acquéreur ; le cédant n'est que dans le JSON (`listeprecedentproprietaire`). Le DISTINCT
-- oblige la lecture du JSON une seule fois, jointe ensuite par hachage ; sans lui, le plan relit
-- toutes les cessions pour chaque annonce (dev : arrêt au délai de 5 min ; 1 min 51 s pour la
-- requête du relevé B, jointe par OR).
SELECT 'AN9a' AS mesure, IF(m.avant_2026_08_17, 'avant', 'apres') AS creee_2026_08_17, m.source, m.siren_confidence,
  COUNT(*) AS annonces, SUM(m.est_cedant AND NOT m.est_acquereur) AS cedant_seul, SUM(m.est_acquereur AND NOT m.est_cedant) AS acquereur_seul,
  SUM(m.est_cedant AND m.est_acquereur) AS les_deux, SUM(NOT m.est_cedant AND NOT m.est_acquereur) AS sans_cession_proche, SUM(m.is_active) AS actives
FROM (SELECT l.id, l.source, l.siren_confidence, l.is_active, l.created_at < '2026-08-17 15:00:00' AS avant_2026_08_17,
        MAX(c.ced IS NOT NULL) AS est_cedant,
        EXISTS (SELECT 1 FROM bodacc_scan b WHERE b.siren = l.siren AND b.type_annonce = 'cession_fonds' AND b.date_publication >= '2025-06-01'
                AND b.date_publication BETWEEN l.date_publication - INTERVAL 30 DAY AND l.date_publication + INTERVAL 180 DAY) AS est_acquereur
      FROM listings l
      LEFT JOIN (SELECT DISTINCT y.ced, y.dp FROM (
                   SELECT x.dp, REPLACE(IF(JSON_VALID(x.lpp), JSON_UNQUOTE(JSON_EXTRACT(x.lpp, '$.personne[0].numeroImmatriculation.numeroIdentification')), NULL), ' ', '') AS ced
                   FROM (SELECT date_publication AS dp, JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.listeprecedentproprietaire')) AS lpp
                         FROM bodacc_scan WHERE type_annonce = 'cession_fonds' AND date_publication >= '2025-06-01') x) y
                 WHERE y.ced IS NOT NULL) c
        ON c.ced = l.siren AND c.dp BETWEEN l.date_publication - INTERVAL 30 DAY AND l.date_publication + INTERVAL 180 DAY
      WHERE l.siren IS NOT NULL
      GROUP BY l.id, l.source, l.siren_confidence, l.is_active, l.siren, l.date_publication, l.created_at) m
GROUP BY creee_2026_08_17, m.source, m.siren_confidence ORDER BY creee_2026_08_17 DESC, m.source, m.siren_confidence;
-- AN9b : SIREN distincts d'annonces actives trouvés en acquéreur seul, et ce qu'ils reçoivent.
SELECT 'AN9b' AS mesure, COUNT(*) AS sirens_acquereurs_actifs, SUM(vs.siren IS NOT NULL) AS avec_score_vendeur,
  SUM(CAST(JSON_EXTRACT(vs.details, '$.listing_detected.score') AS UNSIGNED) = 20) AS bonus_20,
  SUM(CAST(JSON_EXTRACT(vs.details, '$.listing_detected.score') AS UNSIGNED) = 10) AS bonus_10,
  SUM(vp.has_official_listing = 1) AS vendeur_annonce_officielle, SUM(co.listing_source IS NOT NULL) AS companies_marquees, SUM(co.id IS NOT NULL) AS dans_companies
FROM (SELECT DISTINCT m.siren FROM (
        SELECT l.siren, l.is_active, MAX(c.ced IS NOT NULL) AS est_cedant,
          EXISTS (SELECT 1 FROM bodacc_scan b WHERE b.siren = l.siren AND b.type_annonce = 'cession_fonds' AND b.date_publication >= '2025-06-01'
                  AND b.date_publication BETWEEN l.date_publication - INTERVAL 30 DAY AND l.date_publication + INTERVAL 180 DAY) AS est_acquereur
        FROM listings l
        LEFT JOIN (SELECT DISTINCT y.ced, y.dp FROM (
                     SELECT x.dp, REPLACE(IF(JSON_VALID(x.lpp), JSON_UNQUOTE(JSON_EXTRACT(x.lpp, '$.personne[0].numeroImmatriculation.numeroIdentification')), NULL), ' ', '') AS ced
                     FROM (SELECT date_publication AS dp, JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.listeprecedentproprietaire')) AS lpp
                           FROM bodacc_scan WHERE type_annonce = 'cession_fonds' AND date_publication >= '2025-06-01') x) y
                   WHERE y.ced IS NOT NULL) c
          ON c.ced = l.siren AND c.dp BETWEEN l.date_publication - INTERVAL 30 DAY AND l.date_publication + INTERVAL 180 DAY
        WHERE l.siren IS NOT NULL
        GROUP BY l.id, l.siren, l.is_active, l.date_publication) m
      WHERE m.est_acquereur = 1 AND m.est_cedant = 0 AND m.is_active = 1) a
LEFT JOIN vendeur_scores vs ON vs.siren = a.siren
LEFT JOIN vendeur_potentiels vp ON vp.siren = a.siren
LEFT JOIN companies co ON co.siren = a.siren AND co.deleted_at IS NULL;

-- AN99 : heure de fin.
SELECT 'AN99' AS mesure, NOW() AS finie_a;
