# vendeur_potentiels

Preuves fusionnées des relevés A et B (#290, étape 3 de `database/audit/METHODE.md`), 2026-10-24.
Sources : relevé A (mesures de dev de 14:24 à 15:01 UTC) et relevé B (14:25 à 15:15 UTC), gardés
hors dépôt ; fusion : chaque écart tranché par une commande lancée de 15:24 à 16:10 UTC, heure
donnée avec chaque extrait. `$DB` = `{ echo 'SET SESSION TRANSACTION READ ONLY; SET time_zone = "+00:00"; SET SESSION information_schema_stats_expiry = 0;'; cat; } | docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; une requête s'écrit
`echo "…" | $DB`. Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, le
2026-10-20 à 08:16 UTC) ; `$P` = `database/audit/complement-scores-prod.txt` (M1 à M6, lancée vers
14:22 UTC le 2026-10-24) ; `$C` = `database/audit/complement-bodacc-scan-prod.txt` (D1c, mesures
P4 et P7) ; `$V` = `database/audit/verification-urgents-prod.txt` (D1c, mesures V4) ; `$Q` =
`database/audit/complement-scores-fusion-prod.txt` (M7 à M15, 2026-10-24 de 16:38:31 à 16:42:45
UTC ; lecture : section « Mesures de production du 2026-10-24 », que désignent les renvois
« dernière section ») ; `$T` = `database/audit/complement-scores-relecture-prod.txt` (M16 à M23,
2026-10-25 de 03:52:33 à 03:54:50 UTC ; lecture : section « Mesures de production du 2026-10-25 »).
Dev : `$D` =
sortie de dev de `complement-scores.sql` (2026-10-24, 14:17 UTC) et `$F` = sortie de dev de
`database/audit/complement-scores-fusion.sql` (M7 à M15, 2026-10-24 de 15:49:19 à 15:49:44 UTC),
et `$G` = sortie de dev de `database/audit/complement-scores-relecture.sql` (M16 à M23, 2026-10-24 à
20:01 UTC), gardées hors dépôt. Heures en UTC, sauf « Paris » ; l'application tourne en UTC (`config/app.php`) ;
00:45 Paris = 22:45 UTC en octobre 2026 avant le 25. Un chiffre de dev est marqué « dev ». La table
de dev a été reconstruite le 2026-10-22 à 22:45 (dernière nuit où les crons de dev ont tourné) ;
celle de prod date du 2026-09-03 (Q5). Commandes lancées depuis la racine du dépôt.

## Q1 — Schéma

- 32 colonnes (dev, 15:39) : `siren` `char(9)` unique ; `raison_sociale`, `ville`, `nom_dirigeant`,
  `fonction_dirigeant`, `types_signaux` en `varchar(255)` ; `code_postal` `char(2)`, qui porte un
  code département (commentaire de migration) ; `departement_carte` `varchar(3)` (outre-mer sur 3
  caractères) ; `date_naissance_dirigeant` `varchar(7)` ; `age_dirigeant` `smallint unsigned` ;
  `opportunity_score` et `vendeur_score` `tinyint unsigned` ; `valuation_median` `decimal(15,2)` ;
  drapeaux `tinyint(1)` ; `rebuilt_at` timestamp. 16 index (clé primaire, unique `siren`, 14
  secondaires dont `(nb_signaux, siren)` et `(is_patrimonial, nb_signaux, siren)`), aucun sur
  `company_id` ; aucune clé étrangère.
  `echo "SELECT GROUP_CONCAT(CONCAT(column_name, ' ', column_type) ORDER BY ordinal_position SEPARATOR ' | ') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'vendeur_potentiels'; SELECT COUNT(DISTINCT index_name), GROUP_CONCAT(DISTINCT IF(seq_in_index = 2, index_name, NULL)) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'vendeur_potentiels';" | $DB` (15:39) ;
  `sed -n 9p database/migrations/2026_08_13_000001_add_ville_to_vendeur_potentiels.php`
  ```
  id bigint unsigned | siren char(9) | raison_sociale varchar(255) | code_naf varchar(12) | famille varchar(100) | code_postal char(2) | ville varchar(255) |
  departement_carte varchar(3) | date_naissance_dirigeant varchar(7) | age_dirigeant smallint unsigned | nom_dirigeant varchar(255) | fonction_dirigeant varchar(255) |
  nb_signaux int unsigned | dernier_signal date | types_signaux varchar(255) | signal_direction … en_dissolution tinyint(1) | company_id bigint unsigned | health_status varchar(50) |
  effectifs int | opportunity_score tinyint unsigned | opportunity_level varchar(20) | vendeur_score tinyint unsigned | vendeur_level varchar(20) | vendeur_confidence varchar(10) |
  valuation_median decimal(15,2) | has_active_listing tinyint(1) | has_official_listing tinyint(1) | is_patrimonial tinyint(1) | rebuilt_at timestamp
  16	vendeur_potentiels_nbsig_siren_idx,vp_patrimonial_signaux_idx
  * ⚠️ `code_postal` est un `char(2)` — c'est un code DÉPARTEMENT, pas un code
  ```
- Prod (M1) : `rebuilt_at` et `dernier_signal` sont ses seules colonnes de date, nullables, sans
  `ON UPDATE` ; `raison_sociale` limitée à 255 caractères (message d'erreur de prod, Q5) ; le reste
  du schéma de prod non mesuré (M7). (Corrigé par la prod : 16 index et empreinte des 32 colonnes
  identiques à la dev ; `$Q` l. 18-33 et 47 ; dernière section.)
  `sed -n '12,13p' $P`
  ```
  vendeur_potentiels	dernier_signal	date	1	NULL	0
  vendeur_potentiels	rebuilt_at	timestamp	1	NULL	0
  ```
- Migrations : création et index de tri (`0e6cd6f`, 2026-06-01, lot 27), `ville` (`17089e6`,
  2026-08-13, lot 29), NAF pointé et index `code_naf` (`0c48bcd`, 2026-08-17, lot 30), familles en
  slugs (2026-08-17, données, lot 30), `is_patrimonial` et son index (`864de8c`, 2026-08-17, lot 31) ;
  modifications ultérieures : commentaires (`5d996dc`) et garde hors MySQL (`5f91651`). La
  reconstruction recrée la table par `CREATE TABLE … LIKE`, qui copie colonnes et index.
  `for f in $(git grep -l -E "vendeur_potentiels" -- database/migrations); do echo "$(basename $f .php): ajout $(git log --diff-filter=A --format='%h %ad' --date=short -- $f | tail -1) | modifs $(git log --diff-filter=M --format='%h %ad' --date=short -- $f | tr '\n' ' ')"; done` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration REGEXP 'vendeur_potentiels|canonicalize_naf|famille_labels';" | $DB` (15:40)
  ```
  2026_06_01_000002_create_vendeur_potentiels_table: ajout 0e6cd6f 2026-06-01 | modifs 5d996dc 2026-09-22 5f91651 2026-06-01
  2026_06_01_000003_add_default_sort_index_to_vendeur_potentiels: ajout 0e6cd6f 2026-06-01 | modifs 5d996dc 2026-09-22 5f91651 2026-06-01
  2026_08_13_000001_add_ville_to_vendeur_potentiels: ajout 17089e6 2026-08-13 | modifs 5d996dc 2026-09-22 7d3426f 2026-08-14
  2026_08_17_000001_canonicalize_naf_code_format: ajout 0c48bcd 2026-08-17 | modifs dbc56ed 2026-08-18
  2026_08_17_000002_migrate_famille_labels_to_slugs: ajout 0c48bcd 2026-08-17 | modifs 5d996dc 2026-09-22 dbc56ed 2026-08-18
  2026_08_17_000003_add_is_patrimonial_to_vendeur_potentiels: ajout 864de8c 2026-08-17 | modifs 5d996dc 2026-09-22
  lots : 27, 27, 29, 30, 30, 31
  ```
- Les colonnes sources sont plus larges que la cible : `bodacc_scan.date_naissance_dirigeant`
  `varchar(10)` vers `varchar(7)`, et le nom de repli lu dans le JSON (`commercant`,
  `denomination`), sans longueur bornée, vers `varchar(255)`. En mode strict
  (`STRICT_TRANS_TABLES`, dev), un débordement fait échouer tout l'`INSERT … SELECT` (Q8 (1)). Dev :
  nom le plus long 239 caractères, naissance 7 caractères au plus ; prod : nom de 401 caractères au
  plus, naissance 7 (P4c, Q5). Une naissance en 2027 à 2029, permise par l'expression régulière de
  l'âge, donnerait un âge négatif refusé par `smallint unsigned` (supposé, non rejoué ; prod : 0, P4c).
  `echo "SELECT @@global.sql_mode; SELECT column_name, column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'bodacc_scan' AND column_name IN ('raison_sociale', 'date_naissance_dirigeant', 'nom_dirigeant', 'fonction_dirigeant'); SELECT MAX(CHAR_LENGTH(COALESCE(NULLIF(TRIM(raison_sociale), ''), NULLIF(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '\$.fields.commercant')), ''), JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '\$.fields.denomination'))))), MAX(CHAR_LENGTH(date_naissance_dirigeant)), COUNT(*) FROM bodacc_scan WHERE type_annonce = 'modification' AND scan_year IN (2024, 2025, 2026) AND date_publication >= DATE_SUB(NOW(), INTERVAL 24 MONTH);" | $DB` (16:07)
  ```
  ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION
  date_naissance_dirigeant varchar(10) | fonction_dirigeant varchar(100) | nom_dirigeant varchar(255) | raison_sociale varchar(255)
  239	7	275862
  ```
- Table de dev créée par la reconstruction du 2026-10-22 22:45:00 ; compteur à 252085 pour 252084
  lignes ; `vendeur_potentiels_new` absente en dev (supprimée à chaque réussite), présente en prod,
  vide (0,25 Mo, relevé du 2026-10-20 ; fiche D1f, #291). (Précisé par la prod : table de prod
  créée le 2026-09-03 à 22:45:00, compteur 236759 pour 236758 lignes ; `vendeur_potentiels_new`
  recréée le 2026-10-23 à 22:45:00 par la reconstruction de la nuit, compteur à 16384 : l'insertion
  a réservé des identifiants avant d'échouer, puis ses lignes ont été annulées (supposé : allocation
  par lots d'InnoDB ; l'erreur de prod cite la ligne 11652, Q5 ; M7d ne relit pas les lignes de
  cette table, 0 au relevé du 2026-10-20) ; `$Q` l. 54-55.)
  `sed -n '/^M7d/p' $F` ; `grep '^vendeur_potentiels_new' $R | cut -c1-60`
  ```
  M7d	vendeur_potentiels	252085	2026-10-22 22:45:00	252084   (aucune ligne vendeur_potentiels_new en dev)
  38:vendeur_potentiels_new	{"lignes":0,"taille_mo":0.25,…
  ```

## Q2 — Modèle

- Aucun modèle, par choix écrit dans `CLAUDE.md` : lectures par `DB::table('vendeur_potentiels')`,
  conversions de type dans `VendeurRepository` (`(int)`, `(bool)`, `(float)`).
  `grep -n 'vendeur_potentiels' CLAUDE.md | cut -c1-90`
  ```
  48:- `vendeur_potentiels` n'a pas de modèle : `RebuildVendeurPotentielsCommand` la recrée chaque n
  ```

## Q3 — Écrivains

Inventaire : `git grep -n -e 'vendeur_potentiels' -- app routes bootstrap database/seeders database/factories`
(écritures : `RebuildVendeurPotentielsCommand.php:74-220`, `RecomputeOpportunityLevelsCommand.php:38`,
`RecomputeNafFamillesCommand.php:40`, migrations du 2026-08-17).

- W1 — `vendeur:rebuild-potentiels`, cron quotidien à 00:45 Paris (`withoutOverlapping(60)`) : `DROP`
  de `_new` et `_old`, `CREATE TABLE vendeur_potentiels_new LIKE vendeur_potentiels`, un seul
  `INSERT … SELECT` à 31 colonnes nommées, refus du `RENAME` si l'agrégation est vide, `RENAME`
  atomique, `DROP` de `_old`, puis purge et réchauffage de 9 caches. Aucun `try`, `catch` ni
  `finally` : une exception pendant l'`INSERT` laisse `_new` et la table en service intacte, sans
  réchauffage (#296).
  `sed -n '74,79p;201,225p' app/Console/Commands/RebuildVendeurPotentielsCommand.php` ; `grep -c -E "\btry\b|catch \(|finally" app/Console/Commands/RebuildVendeurPotentielsCommand.php` ; `sed -n 92,98p bootstrap/app.php`
  ```
  DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_new');   DB::statement('CREATE TABLE vendeur_potentiels_new LIKE vendeur_potentiels');
  DB::statement($insert);   if ($count === 0) { $this->error('Agrégation vide — la table existante est conservée (pas de swap).'); … return self::FAILURE; }
  DB::statement('RENAME TABLE vendeur_potentiels TO vendeur_potentiels_old, vendeur_potentiels_new TO vendeur_potentiels');
  $this->warmCaches($repository);
  0
  $schedule->command('vendeur:rebuild-potentiels') ->dailyAt('00:45') ->timezone('Europe/Paris') ->withoutOverlapping(60) ->runInBackground()
  ```
- La liste de l'`INSERT` couvre les 31 colonnes de la table hors `id` (invariant de `CLAUDE.md`
  tenu, A et B) ; les expressions du `SELECT` sont dans le même ordre (relevé A).
  `sed -n '79,88p' app/Console/Commands/RebuildVendeurPotentielsCommand.php | tr -d ' \n' | sed -e 's/.*(//' -e 's/).*//' | tr ',' '\n' | sort | tr '\n' ','` ;
  `echo "SELECT GROUP_CONCAT(column_name ORDER BY column_name) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'vendeur_potentiels' AND column_name <> 'id';" | $DB` (16:07)
  ```
  age_dirigeant,code_naf,code_postal,company_id,…,vendeur_score,ville   (les deux listes identiques, 31 noms)
  ```
- Agrégation par SIREN, sur les modifications de 24 mois des années de la fenêtre, hors SIREN à
  cession de 2024-2025 écrits en dur (des acquéreurs, R11) : `raison_sociale` =
  `MAX(COALESCE(nom, commercant, denomination))`, sans coupe ; `code_naf` `MAX` ; `code_postal` =
  `LEFT(…, 2)` du CP BODACC, sinon de `companies`, et `departement_carte` sur 3 caractères pour 97 et
  98 ; âge par `TIMESTAMPDIFF(YEAR, …, NOW())` sur une naissance au format `AAAA-MM` d'année 1900 à
  2029, sans borne de plausibilité ; trois `MAX()` indépendants pour nom, naissance et fonction du
  dirigeant ; `en_dissolution` sur `modificationsgenerales` (24 mois) ; scores reprise et vendeur et
  valorisation par `MAX` ; `is_patrimonial` par `SocietePatrimoniale::sqlFlag()` sur `MAX(revenue)`
  de tous les exercices (#193) ; `rebuilt_at = NOW()`.
  `sed -n '96,101p;127,131p;141,143p;151,170p;174,175p;181,186p' app/Console/Commands/RebuildVendeurPotentielsCommand.php`
  ```
  CASE WHEN agg.code_postal2 IN ('97', '98') THEN LEFT(agg.code_postal_full, 3) ELSE agg.code_postal2 END AS departement_carte,
  CASE WHEN agg.date_naissance_dirigeant REGEXP '^(19[0-9]{2}|20[0-2][0-9])-(0[1-9]|1[0-2])\$' THEN TIMESTAMPDIFF(YEAR, STR_TO_DATE(CONCAT(agg.date_naissance_dirigeant, '-01'), '%Y-%m-%d'), NOW()) ELSE NULL END AS age_dirigeant,
  MAX(COALESCE( NULLIF(TRIM(m.raison_sociale), ''), NULLIF(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.commercant')), ''), JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.denomination')) )) AS raison_sociale,
  LEFT(COALESCE(MAX(NULLIF(m.code_postal, '')), MAX(NULLIF(c.postal_code, ''))), 2) AS code_postal2,
  MAX(m.date_naissance_dirigeant) AS date_naissance_dirigeant, MAX(m.nom_dirigeant) AS nom_dirigeant, MAX(m.fonction_dirigeant) AS fonction_dirigeant,
  MAX(CASE WHEN {$lm} LIKE '%dissolution%' OR {$lm} LIKE '%liquidation amiable%' THEN 1 ELSE 0 END) AS en_dissolution,
  SELECT company_id, MAX(revenue) AS dernier_ca FROM financial_data GROUP BY company_id
  WHERE type_annonce = 'cession_fonds' AND scan_year IN (2024, 2025)
  ```
  `grep -v -E '^\s*(\*|/\*\*|\*/)' app/Support/SocietePatrimoniale.php | grep -E "FORMES_DE_DETENTION|NAF_DE_DETENTION|COALESCE"`
  ```
  public const FORMES_DE_DETENTION = [ '6521', '6534', '6536', '6539', '6540', '6541', '6542', '6599' ];   NAF_DE_DETENTION = [ '64.20', '66.30' ];
  AND COALESCE({$effectifs}, 0) = 0   AND COALESCE({$ca}, 0) = 0
  ```
- W2 — `scoring:recompute-levels` (`opportunity_level`) et W3 — `naf:recompute-familles`
  (`famille`), manuels : écritures perdues à la reconstruction suivante (invariant de `CLAUDE.md`),
  gardées en prod tant qu'elle échoue (aucune trace de leur passage en prod).
  `sed -n 36,39p app/Console/Commands/RecomputeOpportunityLevelsCommand.php` ; `sed -n 38,41p app/Console/Commands/RecomputeNafFamillesCommand.php`
  ```
  'opportunity_scores' => ['score', 'level'], 'vendeur_potentiels' => ['opportunity_score', 'opportunity_level'],
  'sirene_entreprises' => 'code_naf', 'vendeur_potentiels' => 'code_naf',
  ```
- W4 — migrations de données du 2026-08-17 : `code_naf` pointé, `famille` en slugs, sur la table
  d'alors.
  `sed -n 26p database/migrations/2026_08_17_000001_canonicalize_naf_code_format.php` ; `sed -n 50p database/migrations/2026_08_17_000002_migrate_famille_labels_to_slugs.php`
  ```
  'vendeur_potentiels' => 'code_naf',
  private const TABLES = ['vendeur_potentiels', 'sirene_entreprises'];
  ```

## Q4 — Lecteurs

Inventaire de Q3 (lectures : `VendeurRepository.php:34, 57, 100, 142, 841, 870, 891, 944, 957, 971,
1077, 1108, 1395, 1410, 1456, 1508`, `CompanyRepository.php:793`, `EnrichBodaccSireneCommand.php:77`,
`VendeurController.php:59`).

- Module Vendeur : tableau de bord (`getStats`, `getTopVendeurs`, caches 93600 s réchauffés par W1),
  liste `/module-vendeur/vendeurs` (prop `vendeurs`, filtres famille, département, NAF, recherche,
  score, annonce, signaux, fraîcheur, âge, effectifs ; patrimoniaux exclus par défaut ; non cachée),
  listes `familles` et `departements` (3600 s), `patrimonial_count` (1800 s), recherche
  `GET /api/module-vendeur/search`, Analyse (`getAnalyseAggregates`, `getVendeurGeographicData`,
  `getSignauxMensuel` joint à `bodacc_scan`, 93600 s), carte `GET /api/module-vendeur/companies-map`.
  (Corrigé après relecture (5) : la carte du module est en cache de 3600 s par jeu de départements,
  sans cache quand elle suit le cadre visible, et la reconstruction ne la réchauffe pas,
  `VendeurRepository.php:1550-1558`.)
  La fiche vendeur ne lit pas la table (`bodacc_scan`, `vendeur_scores`, `company_valuations` en direct).
  `grep -n -E "Inertia::render|repository->[a-zA-Z]+\(" app/Http/Controllers/ModuleVendeur/VendeurController.php | cut -c1-110` (relevé B)
- Carte d'accueil : couche Vendeurs (`getVendeursByDeptFamille`, `carte.vendeurs_dept_famille.v4`,
  5400 s, `carte:warm` toutes les 30 min), date de fraîcheur de la couche (`MAX(dernier_signal)`,
  `carte.freshness_vendeur.v2`), tableau et export (nom, ville, département, score vendeur, valeur,
  effectifs, signaux, âge, secteur, dirigeant). Le tableau montre l'âge stocké tel quel, et le filtre
  d'âge le lit ; la liste du module Vendeur, elle, recalcule l'âge depuis la date et le masque hors
  18 à 110 ans.
  `sed -n 1395p app/Repository/VendeurRepository.php` ; `sed -n '918,921p;945p' app/Http/Controllers/CarteController.php` ;
  `sed -n 559p resources/js/pages/Carte.tsx` ; `grep -n 'age < 18 || age > 110' resources/js/pages/ModuleVendeur/Vendeurs.tsx`
  ```
  'vendeurs' => DB::table('vendeur_potentiels')->where('is_patrimonial', 0)->max('dernier_signal'),
  // `vendeur_potentiels.age_dirigeant` est un entier figé au rebuild nocturne : le filtre s'applique donc directement …   'age_min' => $o['ageMin'],
  'age' => $r->age_dirigeant !== null ? (int) $r->age_dirigeant : null,
  {row.age != null &&
  129:        return age < 18 || age > 110 ? null : age;
  ```
- Entreprises actives : `CompanyRepository::getPlatformPresence()` (`is_vendeur`, lien vers la
  fiche vendeur). `bodacc:enrich-sirene --priority`, option qu'aucun cron ne passe.
  `sed -n 793p app/Repository/CompanyRepository.php` ; `grep -c -- '--priority' bootstrap/app.php`
  ```
  $isVendeur = DB::table('vendeur_potentiels')->where('siren', $siren)->exists();
  0
  ```
- Caches : `VENDEUR_STATS`, `vendeurTop(10)`, `vendeurAnalyse`, `vendeurCarteGeo`,
  `vendeurSignauxMensuel` (93600 s), `VENDEUR_FAMILLES`, `VENDEUR_DEPARTEMENTS` (3600 s), réchauffés
  par W1 seulement ; `CARTE_VENDEURS` et `CARTE_FRESHNESS_VENDEUR` (5400 s) par `carte:warm` ;
  `VENDEUR_PATRIMONIAL_COUNT` (1800 s).
  `sed -n '241,263p' app/Console/Commands/RebuildVendeurPotentielsCommand.php | grep -E 'CacheKeys::|repository->'` (relevé B)
- Tests : `RebuildVendeurPotentielsTest` fige trois défauts (drapeau sur le plus grand CA, dirigeant
  mêlé de deux annonces, cession de l'année courante non exclue) ; `EnrichSirenePriorityTest`,
  `DepartementRegroupementTest`.
  `grep -n 'public function test' tests/Feature/RebuildVendeurPotentielsTest.php | cut -c1-110`
  ```
  58: test_is_patrimonial_suit_aujourd_hui_le_plus_grand_chiffre_d_affaires · 79: test_le_dirigeant_melange_aujourd_hui_deux_annonces · 106: test_une_cession_de_l_annee_courante_n_exclut_pas_aujourd_hui
  ```

## Q5 — Fraîcheur

- Reconstruite chaque nuit à 00:45 Paris, après les scores (00:00, 00:30) et avant les valorisations
  (01:00) : elle copie la valorisation de la veille (`company_valuations.md`, Q5). Dev : dernière
  réussite le 2026-10-22 à 22:45:36 (`cron_runs`), 252084 lignes, toutes à `rebuilt_at` 2026-10-22
  22:45:00, population identique à celle de `vendeur_scores` (M11a sur dev : 0 absent, 0 en trop).
  (Corrigé après relecture (6) : la reconstruction compare la date de publication à
  `DATE_SUB(NOW(), INTERVAL 24 MONTH)`, une date et heure, et perd le jour seuil, que la passe des
  scores garde, son seuil étant une date ; l'égalité mesurée en dev tient à ce que les
  modifications de 2024 ne sont gardées que pour les derniers jours de chaque mois.)
  `sed -n '/^M11a/p' $F` ; `echo "SELECT MIN(rebuilt_at), MAX(rebuilt_at), COUNT(*) FROM vendeur_potentiels;" | $DB` (15:37)
  ```
  M11a	252084	0	0	4000	40714	1228	568	622	…
  2026-10-22 22:45:00	2026-10-22 22:45:00	252084
  ```
- Prod : succès chaque nuit du 2026-08-25 au 2026-09-03, échec chaque nuit du 2026-09-04 au
  2026-10-19 (46), et encore du 2026-10-17 au 2026-10-21 (V4) ; table figée à 236758 lignes,
  `rebuilt_at` unique 2026-09-03 22:45:00, `dernier_signal` au plus tard le 2026-09-03 ;
  `vendeur_potentiels_new` restée, vide. Cause lue dans le journal du conteneur `scheduler` de prod
  (#296) : `1406 Data too long for column 'raison_sociale'`. En prod, 3 modifications de la fenêtre
  ont un nom de plus de 255 caractères, 401 au plus, la première créée le 2026-09-03 à 19:07:38 ;
  en dev, aucune (239 au plus), d'où la réussite en dev. Supposé (#296) : ces noms longs, tirés du
  JSON, étaient masqués par la raison sociale SIRENE jusqu'à ce que le scan du soir l'efface (R3).
  `grep -E '^P4a' $C | awk -F'\t' '{ if ($3 == 1) s++; if ($4 == 1) f++; if (min == "") min = $2; max = $2 } END { print min, max, s, f }'` ;
  `sed -n '198,199p' $C` ; `sed -n '16,23p' $V` ; `grep -E '^vendeur_potentiels\s' $R | grep -o '"dates":.*'` ;
  `gh issue view 296 --json comments --jq '.comments[0].body' | grep 'production.ERROR'`
  ```
  2026-08-25 2026-10-19 10 46    (P4a : premier jour, dernier jour, succès, échecs)
  P4c	326793	3	401	2026-09-03 19:07:38	7	0    (modifications de la fenêtre, noms > 255, longueur max, premier créé, naissance max, naissances futures)
  V4 2026-10-21 22:45:57 failed · 10-20 22:45:56 failed · 10-19 22:45:57 failed · 10-18 22:45:53 failed · 10-17 22:46:00 failed | V4b 2026-09-03 22:45:00 236758
  "dates":{"dernier_signal":["2024-09-24","2026-09-03"],"rebuilt_at":["2026-09-03 22:45:00","2026-09-03 22:45:00"]}
  [2026-10-21 22:45:56] production.ERROR: SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'raison_sociale' at row 11652 (Connection: mysql, SQL:
  ```
- Réchauffage des caches seulement après une réussite (`warmCaches()` après le `RENAME`) : en prod,
  les caches du module Vendeur (93600 s) ne sont plus réchauffés depuis le 2026-09-04 ; W1 de
  `vendeur_scores` purge chaque nuit `VENDEUR_STATS` et `vendeurAnalyse('')` (Q3 de
  `vendeur_scores`), si bien que le premier visiteur du tableau de bord et de l'Analyse les recalcule
  dans sa requête. Coût (supposé : commentaires du code, non mesuré en prod) : Analyse ~2,7 s à froid,
  signaux mensuels ~360 ms (mesure du 2026-08-18), « jusqu'à ~96 s » selon `VENDEUR_REBUILD_TTL`.
  Écart A/B tranché : A disait « quelques centaines de millisecondes », B « ~17 s » ; le « ~17 s »
  vient d'un commentaire du 2026-06-01 (`0e6cd6f`), remplacé pour les signaux mensuels par la mesure
  du 2026-08-18 (`4ff498c`, ~360 ms) ; les deux restent des commentaires.
  `sed -n '219,225p;231,235p' app/Console/Commands/RebuildVendeurPotentielsCommand.php | grep -E 'RENAME|warmCaches|17 s'` ;
  `grep -n -E '~2,7 s|~360 ms' app/Repository/VendeurRepository.php` ; `grep -n -B1 'const VENDEUR_REBUILD_TTL' app/Support/CacheKeys.php` ;
  `git log --format='%h %ad' --date=short -S'~360 ms vue par défaut' -- app/Repository/VendeurRepository.php` ; `git log --format='%h %ad' --date=short -S'cold path (~17 s)' -- app/Console/Commands/RebuildVendeurPotentielsCommand.php`
  ```
  DB::statement('RENAME TABLE vendeur_potentiels TO vendeur_potentiels_old, vendeur_potentiels_new TO vendeur_potentiels');
  $this->warmCaches($repository);
  * pour que le cold path (~17 s) ne soit jamais subi par l'utilisateur sur la vue par défaut.
  922: // TTL 26 h ≥ 2× l'intervalle du rebuild quotidien → le cold path (~2,7 s) ne réapparaît
  1055: * Cold path mesuré (cache purgé, 3 runs) : ~360 ms vue par défaut, ~455 ms filtrée avant
  /** 26 h ≥ 2× le rebuild quotidien de `vendeur_potentiels` (00h45) — cold path jusqu'à ~96 s. */
  4ff498c 2026-08-18
  0e6cd6f 2026-06-01
  ```

## Q6 — Historique

- Aucun changement de règle depuis le 2026-08-17 (`864de8c`, `is_patrimonial` sur `MAX(revenue)`),
  hors commentaires (`5d996dc`) : la table figée de prod du 2026-09-03 suit le code d'aujourd'hui,
  seule sa donnée est ancienne. Avant : `ville` (2026-08-13), repli du CP sur `companies` (`d7b467d`,
  2026-06-08).
  `git log --follow --format='%h %ad %s' --date=short -- app/Console/Commands/RebuildVendeurPotentielsCommand.php | cut -c1-60` ;
  `git show 5d996dc -- app/Console/Commands/RebuildVendeurPotentielsCommand.php | grep -E '^[-+]' | grep -v -E '^(\+\+\+|---)' | grep -v -E '^[-+]\s*(\*|//|--|/\*\*|\*/|$)'`
  ```
  5d996dc 2026-09-22 · 864de8c 2026-08-17 · 20c7ecf 2026-08-17 · 0c48bcd 2026-08-17 · 17089e6 2026-08-13 · d7b467d 2026-06-08 · 5f91651 2026-06-01 · 29652e0 2026-06-01 · 0e6cd6f 2026-06-01
  -            CacheKeys::VENDEUR_STATS,        // Dashboard (OPT-V3)
  -            CacheKeys::vendeurTop(10),       // Dashboard (OPT-V3)
  +            CacheKeys::VENDEUR_STATS,        // Dashboard
  +            CacheKeys::vendeurTop(10),       // Dashboard
  (seul le commentaire de fin de ligne change)
  ```
- `DEPLOY.md` dit « En cas de crash, la table en service est intacte et il n'y a rien à nettoyer » :
  vrai de la table en service ; `_new` reste jusqu'au `DROP` de la nuit suivante (Q3).
  `sed -n 232p DEPLOY.md`

## Q7 — Mesures de prod

- Table du 2026-09-03 (relevé du 2026-10-20) : 236758 lignes, 133,34 Mo ; renseignés : `code_naf`
  222270 (93,9 %), `code_postal` 220363, `ville` 145682 (61,5 %), naissance 123497, âge 123494, nom du
  dirigeant 123850, fonction 123765, `company_id` 148934, `opportunity_score` 1509, `vendeur_score`
  235258 (1500 sans), `valuation_median` 1650. Le 2026-10-24 : 236758 lignes, 87423 SIREN sans ligne
  `companies`, aucun doublon.
  `grep -E '^vendeur_potentiels\s' $R | cut -f2 | python3 -I -c 'import json,sys; d=json.load(sys.stdin); print(d["lignes"], d["taille_mo"], " ".join(f"{k}={v}" for k,v in d["colonnes"].items() if k in ("code_naf","code_postal","ville","date_naissance_dirigeant","age_dirigeant","nom_dirigeant","fonction_dirigeant","company_id","opportunity_score","vendeur_score","valuation_median")))'` ; `sed -n 93p $P`
  ```
  236758 133.34 code_naf=222270 code_postal=220363 ville=145682 date_naissance_dirigeant=123497 age_dirigeant=123494 nom_dirigeant=123850 fonction_dirigeant=123765 company_id=148934 opportunity_score=1509 vendeur_score=235258 valuation_median=1650
  vendeur_potentiels	236758	87423	0	0
  ```
- Mesures de D1c sur la table figée (P7) : 14488 vendeurs sans NAF rangés en « Autres / Non
  classé », dont 8583 avaient un NAF connu avant la reconstruction ; 4579 SCI comptées comme
  vendeurs faute de forme juridique (R3).
  `grep -n -E '^P7' $C`
  ```
  263:P7a	14488	8583
  265:P7b	4579
  ```
- Vendeurs absents de la table figée : non mesuré. Écart A/B tranché (sur une déduction) : A
  estimait 54400 vendeurs absents (291158 SIREN notés par la passe complète du 2026-10-18 − 236758
  lignes), B 62000 (298855 SIREN notés jusqu'au 2026-10-23 − 236758) ; ce sont deux différences de
  totaux, pas des comptes d'absents. Retenu : au moins 54400 au 2026-10-18 (la passe complète ne
  note que des SIREN de la population, et la table figée n'en contient au plus que 236758 ; supposé :
  les lignes datées des 18 et 19 octobre sont toutes de cette passe ou de celle de 00:30, Q5 de
  `vendeur_scores`) ; le chiffre exact et les lignes sorties de la population : M11a. (Corrigé par
  la prod : population de 300645 SIREN le 2026-10-24, dont 71839 absents de la table figée ; 7952
  lignes de la table sont sorties de la population ; 236758 − 7952 = 228806 vendeurs communs ; la
  borne basse de A tient, l'estimation de B était trop basse ; M11a, `$Q` l. 106.)
  `sed -n '82,87p' $P`
  ```
  vendeur_scores 2026-10-18 208500 · 10-19 82658 · 10-20 2365 · 10-21 1500 · 10-22 1832 · 10-23 2000
  ```
- Dev (table du 2026-10-22) : 252084 lignes ; âges de 0 à 126 ans, 103 sous 18 ans (nés de 2008-12 à
  2025-12) et 2 au-dessus de 110 (nés en 1900 et 1901) ; fonction du dirigeant en code INPI sur 97495
  noms, code `40` (liquidateur) sur 12067, dont 12064 avec un âge (M13b sur dev ; relevé A, 14:49).
  Prod, table figée : fonction en code sur 103568 des 123850 noms, code `40` sur 12749 dont 12746
  avec un âge, 119 âges sous 18 ans et 2 au-dessus de 110 (M13b, `$Q` l. 181).
  `sed -n '/^M13b/p' $F`
  ```
  M13b	252084	116499	97495	12067	12064	103	2
  moins_de_18 103 0 17 2008-12 2025-12 · plus_de_110 2 125 126 1900-01 1901-01   (relevé A)
  ```
- Dev : départements inconnus des cartes (les clés de `departmentCoordinates.ts` sont 01 à 95 et 971
  à 976) : 769 lignes, `[N` 743, `99` 18, `00`, `978`, `D0`, `EC` (2), `N1`, `W1`, `WC` ; 20445 sans
  département. Écart A/B tranché : B comptait 743 `[N`, 1 `978` et 6 codes non numériques ; A en
  ajoutait 18 `99` et 1 `00`, qui ne sont pas des clés : A a raison, 769. (Corrigé par la prod :
  table figée, 806 lignes, dont 780 `[N`, et 16395 sans département ; M21b, `$T` l. 41.)
  `grep -o -E "^\s*'?[0-9AB]{2,3}'?\s*:" resources/js/lib/departmentCoordinates.ts | tr -d " :'" | sort | tr '\n' ' '` ;
  `echo "SELECT departement_carte, COUNT(*), SUM(is_patrimonial = 0) FROM vendeur_potentiels WHERE departement_carte IS NOT NULL AND NOT (departement_carte REGEXP '^[0-9]{2}\$' AND departement_carte NOT IN ('00', '96', '97', '98', '99')) AND departement_carte NOT IN ('971', '972', '973', '974', '975', '976') GROUP BY departement_carte WITH ROLLUP; SELECT COUNT(*), SUM(departement_carte IS NULL) FROM vendeur_potentiels;" | $DB` (15:29)
  ```
  01 02 03 … 94 95 971 972 973 974 975 976   (101 clés)
  [N 743 735 | 00 1 1 | 978 1 1 | 99 18 18 | D0 1 1 | EC 2 2 | N1 1 1 | W1 1 1 | WC 1 1 | total 769 761
  252084	20445
  ```
- Mesures de production qui manquent (numérotation commune aux six fichiers, à la suite de M1 à M6
  de `complement-scores.sql`, regroupées dans `database/audit/complement-scores-fusion.sql`, sortie
  de dev `$F`) :
  - **M7** — index, colonnes, compteurs et date de création de la table et de `vendeur_potentiels_new`
    en prod. Dev : Q1. Faite (dernière section).
  - **M10c** — valeurs copiées dans la table face aux tables du jour : valorisations de non-cibles,
    valorisations et scores reprise différents de ceux d'aujourd'hui. Dev : 715 valorisations de
    non-cibles, 0 et 0 (table reconstruite la veille). Faite : 715, 111 et 0 (dernière section).
  - **M11a** — vendeurs de la population absents de la table figée, lignes sorties de la
    population, score et niveau de la liste différents de ceux de la fiche. Dev : 0, 0, 0, 0.
    Faite : 71839, 7952, 31006, 6754 (dernière section).
  - **M13** — dirigeant recomposé par trois `MAX()` sur la population d'aujourd'hui (M13a), et code
    `40`, âges hors 18 à 110 ans dans la table figée (M13b) : #194 touche-t-il la prod ? Dev : 0
    recomposé ; 12067 codes `40`, 105 âges. Faite : 0 recomposé ; 12749 codes `40`, 121 âges
    (dernière section).
  - **M14** — drapeau patrimonial rejoué sur la population d'aujourd'hui : vendeurs gardés par le plus
    grand CA alors que le dernier est nul, et par des seules lignes `inpi` (#193). Dev : 45, 10, 36.
    Faite : 1195, 187, 53 (dernière section).
  - **M12b** — passages et échecs de `vendeur:rebuild-potentiels` sur 35 jours, après V4. Faite :
    35 échecs sur 35 jours, le dernier le 2026-10-23 (dernière section).

## Q8 — Fiabilité

- (1) **Table figée en prod depuis le 2026-09-03.** Échec chaque nuit depuis le 2026-09-04 (Q5) ;
  population, signaux, âges, scores, valorisations, annonces et familles de cette date ; au moins
  54400 vendeurs entrés depuis manquent (Q7, déduit ; M11a), des vendeurs sortis de la fenêtre y
  restent. (Corrigé par la prod : 71839 vendeurs de la population manquent à la table, 23,9 % des
  300645, et 7952 lignes de la table sont sorties de la population ; 35 échecs de la reconstruction
  sur 35 jours, le dernier le 2026-10-23 à 22:45:55 ; M11a et M12b, `$Q` l. 106 et 136.) Cause : un
  nom de plus de 255 caractères copié sans coupe dans `raison_sociale`, mode strict (Q1, Q5) ; aucune
  exception attrapée, échec visible du seul journal (Q3). Rattachement : #296 ; cause amont R3 ;
  échec invisible R17. (Corrigé après relecture (1) : l'échec est inscrit dans `cron_runs`, statut
  `failed`, et compté par le récapitulatif quotidien des tâches, passé 35 fois en 35 jours en prod
  (M22c), qui n'est envoyé que si `NTFY_TOPIC` est renseigné ; seule la cause n'est que dans le
  journal, R17.)
- (2) **Caches du module Vendeur jamais réchauffés depuis le 2026-09-04** : recalculés dans la
  requête du premier visiteur après chaque purge de 00:30 ou expiration (Q5 ; coût supposé de 0,4 à
  2,7 s selon les commentaires). Rattachement : #296.
- (3) **Familles et périmètre faussés par le vidage des champs SIRENE.** Prod : 8583 vendeurs rangés
  « Autres / Non classé » alors que leur NAF était connu, 4579 SCI comptées comme vendeurs (P7,
  Q7). Dev : 1256 vendeurs à objet de détention (forme juridique d'aujourd'hui), sans effectif ni
  CA, comptés vendeurs parce que leur forme était inconnue au rebuild du 2026-10-22 (enrichie depuis).
  `echo "WITH f AS (SELECT m.siren, MAX(m.forme_juridique) AS forme_aujourdhui, MAX(IF(m.enriched_at <= '2026-10-22 22:45:00', m.forme_juridique, NULL)) AS forme_avant_rebuild, MAX(m.enriched_at) AS dernier_enrichissement FROM bodacc_scan m WHERE m.type_annonce = 'modification' AND m.scan_year IN (2024, 2025, 2026) AND m.date_publication >= '2024-10-22' AND m.siren IS NOT NULL AND m.siren != '' GROUP BY m.siren), fd AS (SELECT company_id, MAX(revenue) AS max_ca FROM financial_data GROUP BY company_id) SELECT COUNT(*), SUM(fd.max_ca > 0), SUM(COALESCE(fd.max_ca, 0) <= 0), SUM(COALESCE(fd.max_ca, 0) <= 0 AND f.dernier_enrichissement > '2026-10-22 22:45:00'), SUM(COALESCE(fd.max_ca, 0) <= 0 AND f.forme_avant_rebuild IS NULL) FROM vendeur_potentiels vp JOIN f ON f.siren = vp.siren LEFT JOIN fd ON fd.company_id = vp.company_id WHERE vp.is_patrimonial = 0 AND COALESCE(vp.effectifs, 0) = 0 AND (f.forme_aujourdhui IN ('6521','6534','6536','6539','6540','6541','6542','6599') OR LEFT(vp.code_naf, 5) IN ('64.20','66.30') OR LEFT(vp.code_naf, 4) IN ('6420','6630'));" | $DB` (15:30)
  ```
  1300	44	1256	1256	1256
  ```
  Rattachement : R3.
- (4) **Drapeau patrimonial sur le plus grand chiffre d'affaires** (D2). Dev, règle rejouée sur la
  population d'aujourd'hui (M14) : 36900 vendeurs à objet de détention et sans effectif, 36855
  patrimoniaux, 45 gardés vendeurs par leur plus grand CA ; 10 d'entre eux ont un dernier exercice à
  CA nul ou absent, et 36 ne doivent ce CA qu'à des lignes `inpi` (le total du passif, #193). Écart
  A/B tranché : A comptait 44 objets de détention parmi 399 vendeurs sans effectif gardés par un CA
  positif, 9 au dernier CA nul et 35 par l'INPI ; B, 44 et 9 parmi 1300 non patrimoniaux à objet de
  détention ; les deux bases diffèrent (A part du CA, B de la forme d'aujourd'hui, qui ajoute les 1256
  de (3)), les comptes concordent. Retenu : M14, qui rejoue la règle entière (45, 10, 36).
  `sed -n '/^M14/p' $F`
  ```
  M14	252084	36900	36855	45	10	36
  ```
  Prod (M14, `$Q` l. 183) : sur 300645 vendeurs, 53102 à objet de détention et sans effectif, 51907
  patrimoniaux, 1195 gardés vendeurs par leur plus grand CA, dont 187 au dernier CA nul ou absent et
  53 par les seules lignes `inpi` ; effectifs, forme et NAF lus pendant la mesure (dernière
  section). Rattachement : #193.
- (5) **Dirigeant du vendeur.** Trois `MAX()` indépendants (D3) : 0 SIREN de dev au triplet ou au
  couple nom et naissance recomposé, aucun SIREN à deux noms (M13a ; A et B concordent) :
  l'enrichissement INPI écrit le même dirigeant sur toutes les lignes d'un SIREN
  (`ImportInpiFormalitesCommand.php:583-600`, relevé B) ; défaut latent, figé par le test l. 79 ;
  prod : M13a. Code INPI `40` (liquidateur) pris pour la fonction du dirigeant : dev 12067, dont
  12064 avec un âge (M13b ; trouvaille de D1d, `reparations.md`). (Corrigé par la prod : 0 SIREN
  recomposé sur les 119348 vendeurs à nom de la population, aucun à deux noms ; dans la table figée,
  code `40` sur 12749 vendeurs, dont 12746 avec un âge ; M13a et M13b, `$Q` l. 179 et 181.)
  Rattachement : #194 ; R31 pour le code `40`.
  `sed -n '/^M13a/p' $F`
  ```
  M13a	252084	116522	0	0	0
  ```
- (6) **Âge du dirigeant non borné.** Dev : 103 vendeurs de 0 à 17 ans, 2 de 125 et 126 ans (Q7) ;
  prod, table figée : 119 sous 18 ans, 2 au-dessus de 110 (M13b, `$Q` l. 181).
  Cause : le rebuild n'applique que l'expression régulière, pas `AgeDirigeant::plausible()` (18 à
  110 ans) ; le tableau de la carte d'accueil affiche cet âge et le filtre d'âge le lit (Q4). Âge
  figé à la date de la reconstruction : en prod, au 2026-09-03 (déduit). Rattachement : R35, à
  étendre à cette table (source `bodacc_scan`).
- (7) **Départements inconnus des cartes** : dev, 769 lignes (`[N` 743), ignorées sans erreur par
  les cartes ; l'outre-mer est regroupé sous `97` dans `code_postal`, donc dans la liste et le filtre
  par département (Q1, Q7). (Corrigé par la prod : table figée de 236758 lignes, 806 à un
  département inconnu des cartes, dont 780 `[N` ; 16395 sans département (6,9 %) ; 6826 lignes
  d'outre-mer sous `97` dans `code_postal` (2,9 %) ; M21b, `$T` l. 41.) Rattachement : #192 ; R24
  pour l'affichage de `[N`.
- (8) **Population fausse à la source** : acquéreurs retirés au lieu des cédants (R11), cessions de
  2026 non exclues (#196, test l. 106). (Corrigé par la prod : 8052 SIREN à modification sur 24
  mois retirés comme « déjà cédés », dont 7861 acquéreurs ; M23, `$T` l. 49.) Rattachement : R11,
  #196.
- (9) **Valeurs copiées figées** : valorisation de non-cible (dev : 715 des 1693 valorisations de la
  table, `company_valuations.md` (1)), score reprise figé (`opportunity_scores.md` (2)), valorisation
  de la veille, la reconstruction de 00:45 précédant la valorisation de 01:00 (Q5). Prod : M10c.
  (Corrigé par la prod : 715 des 1650 valorisations de la table figée viennent de non-cibles,
  calculées du 2025-12-12 au 2026-06-01 ; 111 des 935 valorisations de cibles diffèrent de celle du
  jour ; les 1509 scores reprise copiés égalent ceux du jour, le score étant lui-même figé ; M10c,
  `$Q` l. 101-102.) Rattachement : `company_valuations` (1), `opportunity_scores` (2) ; ordre des
  crons : nouveau (mineur). (Corrigé après relecture (3) : les 111 tiennent au gel de la table depuis
  le 2026-09-03, #296 ; l'ordre de 00:45 et 01:00 Paris n'a pas d'effet mesuré, aucune des 978
  valorisations de cibles de dev ne différant, M10c sur dev.)
- (10) **Admin aveugle à la reconstruction** : la liste des crons de la page Admin, écrite en dur,
  ne nomme ni `vendeur:rebuild-potentiels` ni la passe `--force` vendeur, et montre la valorisation
  sans `--force`. Rattachement : R16. (Corrigé après relecture (2) : la liste n'affiche l'état
  d'aucune tâche ; l'échec n'est visible que dans `cron_runs` et le récapitulatif quotidien, s'il
  est envoyé.)
  `grep -c -E "rebuild-potentiels|calculate-scores --force" app/Services/AdminStatusService.php` ; `grep -n "'command' => 'valuation:calculate" app/Services/AdminStatusService.php | cut -c1-140`
  ```
  0
  433: ['name' => 'Calcul valorisations', 'schedule' => 'Quotidien à 01h', 'command' => 'valuation:calculate --only-targets', …
  ```

## Q9 — Conséquences

- Prod, depuis le 2026-09-04 : liste, recherche, tableau de bord, Analyse, couche Vendeurs de la
  carte et son export ignorent les vendeurs apparus depuis (au moins 54400 ; corrigé par la prod :
  71839, M11a) et gardent 7952 vendeurs sortis de la population (Précisé par la prod : dont 6070
  non patrimoniaux, donc listés par défaut ; M16, `$T` l. 2) ; leurs chiffres, âges et
  tris datent du 2026-09-03 ; la date affichée sous le filtre « Fraîcheur » de la carte est le
  2026-09-03 ; la courbe mensuelle de l'Analyse ne compte, pour septembre et octobre, que les signaux
  des SIREN connus au 2026-09-03 (jointure, Q4) ; un vendeur récent n'est ni listé, ni trouvé, ni
  signalé vendeur sur les Entreprises actives, mais sa fiche par URL montre des données d'aujourd'hui
  (Q8 (1)).
- Premier visiteur du tableau de bord vendeur et de l'Analyse : calcul à froid dans sa requête
  chaque jour (supposé, durée non mesurée en prod) (Q8 (2)).
- Familles, périmètre et drapeau patrimonial faux pour des milliers de vendeurs de prod (Q8 (3), (4)) ;
  dirigeant liquidateur et âges « 0 ans » ou « 126 ans » affichés et filtrables (dev) ; vendeurs sans
  cercle ni département sur les cartes, outre-mer confondu dans le filtre (Q8 (5) à (7)).
- Score et valorisation de la liste différents de ceux de la fiche ; valorisation de non-cible ou
  de la veille (Q8 (9)) ; prod : score vendeur différent pour 31006 vendeurs, niveau pour 6754
  (M11a), valorisation pour 111 (M10c).

## Mesures de production du 2026-10-24

`database/audit/complement-scores-fusion.sql` (M7 à M15), lancée en prod en lecture seule, avec
l'accord de l'utilisateur, le 2026-10-24 (samedi) de 16:38:31 à 16:42:45 UTC (18:38 à 18:42 Paris) ;
sortie `$Q` = `database/audit/complement-scores-fusion-prod.txt` (187 lignes, numéros cités).
Lancée hors du créneau de son en-tête (un jour de semaine, 09:00 à 10:45 Paris) :
`enrich:annuaire` (12:00 Paris, verrou de 960 min, écrit les effectifs de `companies`) et
`bodacc:reenrich-cession-naf` (16:00 Paris, environ 3 h 45 à `--limit=3000 --delay=4500`, réécrit
nom, NAF, forme juridique et date de création de toutes les annonces des SIREN à cession sans NAF ;
`ReenrichCessionNafCommand.php:77`, `BodaccScanService.php:465-481`) pouvaient tourner pendant la
mesure (supposé, non vérifié). Chiffres qui en dépendent : M14 (effectifs, forme juridique et NAF
des modifications de ces SIREN ; au débit de 4,5 s par SIREN, une soixantaine de SIREN réenrichis en
4 min, effet supposé négligeable). M11 et M13 ne lisent ni le NAF ni la forme : la population ne
dépend que du type, de l'année, de la date et du SIREN des annonces, et l'enrichissement SIRENE
n'écrit pas le dirigeant (`BodaccScanService.php:465-481`) ; sans effet. La table elle-même est
figée (reconstruction en échec). Mesures de cette table : M7, M10c, M11a, M12b, M13, M14.

- **M7, schéma.** 16 index et empreinte des 32 colonnes identiques à la dev (`opportunity_scores.md`,
  dernière section, pour la comparaison des six tables) ; table de prod créée le 2026-09-03 à
  22:45:00, compteur 236759 pour 236758 lignes ; `vendeur_potentiels_new` recréée le 2026-10-23 à
  22:45:00, compteur à 16384 (M7d ne lit pas ses lignes : la colonne `plus_grand_id` n'y a pas de
  branche et vaut NULL par construction). Ferme la question M7 de Q7.
  `sed -n '18,33p;47p;54,55p' $Q`
  ```
  M7a vendeur_potentiels PRIMARY 1 id | …_age_dirigeant_index | …_code_naf_idx | … | …_nbsig_siren_idx 0 nb_signaux,siren | …_siren_unique 1 siren | … | vp_patrimonial_signaux_idx 0 is_patrimonial,nb_signaux,siren   (16 lignes)
  M7c	vendeur_potentiels	32	1128914227
  M7d	vendeur_potentiels	236759	2026-09-03 22:45:00	236758
  M7d	vendeur_potentiels_new	16384	2026-10-23 22:45:00	NULL
  ```
- **M10c, valeurs copiées.** Par entreprise du vendeur : non-cibles 147272 vendeurs, 715 valorisés
  dans la table, calculés du 2025-12-12 au 2026-06-01, aucun différent du jour ; cibles 1662
  vendeurs, 935 valorisés, 111 différents de la valorisation du jour, 1509 scores reprise copiés,
  aucun différent du score du jour. Chiffre Q8 (9) ; ferme la question M10c de Q7.
  `sed -n '100,102p' $Q`
  ```
  mesure	is_target	vendeurs_avec_entreprise	valorises_dans_la_liste	valorisation_differente	calcul_min	calcul_max	score_reprise_dans_la_liste	score_reprise_different
  M10c	0	147272	715	0	2025-12-12 18:12:33	2026-06-01 10:56:49	0	0
  M10c	1	1662	935	111	2026-04-24 23:00:00	2026-10-23 23:02:15	1509	0
  ```
- **M11a, population face à la table figée.** 300645 SIREN dans la population ; 71839 absents de la
  table ; 7952 lignes de la table hors de la population ; score de la liste différent de celui de la
  fiche pour 31006 vendeurs, niveau pour 6754. Lecture vérifiée contre la requête :
  `population_absente_de_la_liste` = SIREN de la population sans ligne dans `vendeur_potentiels`,
  `liste_hors_population` = lignes de `vendeur_potentiels` hors de la population, les deux comparaisons
  de la fiche portant sur les vendeurs présents dans les deux tables. Remplace l'estimation de Q7 et
  chiffre Q8 (1) ; ferme la question M11a de Q7.
  `sed -n '106p' $Q`
  ```
  M11a	300645	71839	7952	1680	40063	3210	628	2640	2026-05-26 13:35:49	2026-09-27 21:56:11	31006	6754	0	763
  ```
- **M12b, reconstruction.** `vendeur:rebuild-potentiels` : 35 échecs sur 35 jours, du 2026-09-19
  22:45:36 au 2026-10-23 22:45:55, aucun succès. Prolonge V4 (dernier échec relevé le 2026-10-21) ;
  ferme la question M12b de Q7.
  `sed -n '131p;136p' $Q`
  ```
  mesure	command	status	passages	premier	dernier
  M12b	vendeur:rebuild-potentiels	failed	35	2026-09-19 22:45:36	2026-10-23 22:45:55
  ```
- **M13, dirigeant.** Population : 300645 vendeurs, 119348 à nom, aucun à deux noms, aucun triplet
  ni couple nom et naissance recomposé (#194 latent en prod aussi). Table figée : 123850 noms,
  fonction en code INPI pour 103568, code `40` (liquidateur) pour 12749 dont 12746 avec un âge ; 119
  âges sous 18 ans, 2 au-dessus de 110. Chiffre Q8 (5) et (6) ; ferme la question M13 de Q7.
  `sed -n '178,181p' $Q`
  ```
  mesure	vendeurs	avec_nom	plusieurs_noms	triplet_recompose	nom_naissance_recompose
  M13a	300645	119348	0	0	0
  mesure	vendeurs	avec_nom	fonction_en_code	fonction_liquidateur	liquidateur_avec_age	age_sous_18	age_au_dessus_de_110
  M13b	236758	123850	103568	12749	12746	119	2
  ```
- **M14, drapeau patrimonial.** Règle rejouée sur la population d'aujourd'hui : 53102 vendeurs à
  objet de détention et sans effectif, 51907 patrimoniaux, 1195 gardés vendeurs par leur plus grand
  CA ; 187 d'entre eux ont un dernier exercice à CA nul ou absent, 53 ne doivent leur CA qu'à des
  lignes `inpi`. Lecture vérifiée contre la requête : `gardes_par_le_plus_grand_ca` = objet de
  détention, effectif nul et `MAX(revenue)` non nul ; `dernier_ca_nul_ou_absent` en est la part dont
  l'exercice le plus récent a un CA nul ou absent. Chiffre Q8 (4) en prod (dev : 45, 10, 36) ; ferme
  la question M14 de Q7.
  `sed -n '182,183p' $Q`
  ```
  mesure	vendeurs	objet_de_detention_sans_effectif	patrimoniaux	gardes_par_le_plus_grand_ca	dernier_ca_nul_ou_absent	ca_seulement_par_des_lignes_inpi
  M14	300645	53102	51907	1195	187	53
  ```
- Précisé dans le corps : Q1 (schéma, création de la table et de `vendeur_potentiels_new`), Q7
  (absents, âges, codes `40`, liste des mesures), Q8 (1), (4), (5), (6) et (9), Q9.


## Q10 — Aucun chantier B1

- « Aucun » tient : table sans donnée propre, recréée chaque nuit par `CREATE TABLE … LIKE`,
  `INSERT … SELECT` et `RENAME` ; ses défauts sont ceux de la reconstruction et de ses sources.
  Mais le correctif de #296, qui touche ses données, casse ou change ceci, à préparer avec lui :
  - Touche : toutes les lignes (+71839 vendeurs, −7952 sortis de la population, M11a) et toutes les
    pages du module, la couche Vendeurs de la carte d'accueil, son export, la page Entreprises
    actives (`VendeurRepository.php:34, 57, 100, 142, 841, 870, 891, 944, 957, 971, 1077, 1108,
    1395, 1410, 1456, 1508`, `CarteController.php:918-945`, `CompanyRepository.php:793`,
    `EnrichBodaccSireneCommand.php:77`, `VendeurController.php:59`) ; les 9 caches réchauffés par la
    reconstruction (`RebuildVendeurPotentielsCommand.php:241-263`) et ceux de `carte:warm`
    (`carte.vendeurs_dept_famille.v4`, `carte.freshness_vendeur.v2`, 5400 s).
  - Correctif par le SQL (`LEFT(…, 255)` du nom, garde de la naissance) : aucun changement de
    schéma, liste de l'`INSERT` inchangée. Par le schéma (élargir `raison_sociale`) : migration sur
    la table en service, que `CREATE TABLE … LIKE` recopie ensuite (l. 76) ; à jouer hors de 00:45
    à 01:45 Paris (verrou de 60 min, `bootstrap/app.php:95`), à l'étape 5 de `deploy.sh`. Autres
    débordements latents du même `INSERT` : naissance `varchar(10)` vers `varchar(7)`, âge négatif
    pour une naissance de 2027 à 2029 dans un `smallint unsigned` (preuves Q1 ; prod : 7
    caractères au plus, 0 naissance future, P4c).
  - Verrous : en `REPEATABLE READ` (dev ; prod M22), l'`INSERT … SELECT` pose un verrou partagé sur
    chaque ligne lue de `bodacc_scan`, `companies`, `opportunity_scores`, `vendeur_scores`,
    `company_valuations`, `financial_data` et `listings` pendant toute sa durée. Aujourd'hui il
    échoue en une minute environ (fin inscrite à 22:45:55 UTC, M12b) ; rétabli, il tiendra ces
    verrous plus longtemps, face à la passe complète du dimanche (`vendeur_scores`, jusqu'à 03:37
    Paris le 2026-10-18), à l'enrichissement SIRENE de 23:30 Paris (`bodacc_scan`) et, s'il dure plus
    de 15 min, à la valorisation de 01:00 Paris : leurs écritures attendront jusqu'à
    `innodb_lock_wait_timeout` (50 s en dev) puis échoueront ligne par ligne (supposé, non rejoué).
    Le `RENAME` (l. 219) attend la fin des lectures ouvertes de la table et bloque les suivantes ;
    `lock_wait_timeout` vaut 31536000 s en dev (M22). (Corrigé par la prod : `REPEATABLE-READ`,
    `innodb_lock_wait_timeout` de 50 s et `lock_wait_timeout` de 31536000 s, soit 365 jours, en prod
    aussi ; M22b, `$T` l. 45.)
  - Place disque : `vendeur_potentiels_new` coexiste avec la table jusqu'au `RENAME`, environ
    133 Mo de plus (taille de la table au relevé du 2026-10-20), rendus au `DROP` de l'ancienne.
  - `deploy.sh` ne lance pas la reconstruction (ce n'est pas une commande `*:warm`, l. 180) : la
    première réussite sera la nuit suivant le déploiement, ou une passe à la main.
  - Invariant de `CLAUDE.md` : toute colonne ajoutée (par exemple un département sur 3 caractères
    pour #192) entre dans la liste de l'`INSERT`, au même rang (l. 79-88).
  `sed -n 74,76p app/Console/Commands/RebuildVendeurPotentielsCommand.php` ; `sed -n 136p database/audit/complement-scores-fusion-prod.txt`
  ```
  DROP TABLE IF EXISTS vendeur_potentiels_new · DROP TABLE IF EXISTS vendeur_potentiels_old · CREATE TABLE vendeur_potentiels_new LIKE vendeur_potentiels
  M12b	vendeur:rebuild-potentiels	failed	35	2026-09-19 22:45:36	2026-10-23 22:45:55
  ```
- Préalables du correctif : R3 (cause amont), le test de #296 ; R17 pour le message d'échec.

## Relecture neutre du 2026-10-24

1. **Fausse** — Fiabilité (1) : « Aucune erreur n'est attrapée : la table en service reste intacte,
   la table de travail vide, et l'échec ne se voit que dans le journal ». L'échec est inscrit dans
   `cron_runs` (statut `failed`, par `RecordCronRun`), d'où viennent les « 46 échecs » et le « aucun
   succès sur les 35 nuits » du même défaut (P4a, M12b), et `monitor:cron-digest` le liste chaque jour à 20:00 Paris dans son
   récapitulatif ntfy (« 🔴 ECHECS »), si `NTFY_TOPIC` est renseigné en prod (variable déclarée sur
   `app` et l'ancre `&worker-env` ; valeur non lue). Seule la cause n'est que dans le journal
   (`cron_runs` n'a pas de message : R17). Correction : « l'échec est inscrit dans `cron_runs` et
   listé par le récapitulatif quotidien des tâches (si ntfy est configuré en prod), mais sa cause
   n'est que dans le journal ». (Corrigé par la prod : le récapitulatif a réussi ses 35 passages
   des 35 derniers jours, à 18:00 UTC, 20:00 Paris ; mais `success` ne prouve pas l'envoi, la
   commande rendant un succès même sans `NTFY_TOPIC` ; l'envoi reste à confirmer, hors base ;
   M22c, `$T` l. 47, section du 2026-10-25.)
   `sed -n '46,50p' app/Listeners/RecordCronRun.php` ; `sed -n '37,47p;80p;103p' app/Console/Commands/CronDigestCommand.php` ; `grep -n 'NTFY_TOPIC' docker-compose.prod.yml` ; `sed -n 428,431p bootstrap/app.php`
   ```
   if ($event instanceof ScheduledTaskFailed) { $status = 'failed'; … } else { $status = (($task->exitCode ?? 0) === 0) ? 'success' : 'failed';
   $runs = CronRun::where('ran_at', '>=', $since)->get()->groupBy('command'); … if ($rows->contains(fn ($r) => $r->status === 'failed')) { $failed[$command] = $last->ran_at;
   $sent = $ntfy->send($message, 'Cimeo - Recap crons', $tags);   $lines[] = '🔴 ECHECS (' . count($failed) . ') : ' …
   45:      NTFY_TOPIC: ${NTFY_TOPIC:-} · 87:      NTFY_TOPIC: ${NTFY_TOPIC:-}
   $schedule->command('monitor:cron-digest') ->dailyAt('20:00') ->timezone('Europe/Paris')
   ```
   Corrigée : fiche (1) et preuves Q8 (1), avec la prod : 35 passages réussis du récapitulatif en
   35 jours (M22c), envoi non prouvé, la commande réussissant même sans `NTFY_TOPIC`
   (`CronDigestCommand.php:80-83`, `NtfyService.php:29-33`). Vérifié le 2026-10-25 par
   `sed -n '46,50p' app/Listeners/RecordCronRun.php`.
   Envoi confirmé hors base par l'utilisateur le 2026-10-25, en réponse à la question posée à la
   validation des verdicts : il reçoit chaque soir le récapitulatif sur son téléphone. L'échec de
   la reconstruction lui a donc été signalé chaque soir, sans sa cause (fiche (1) et (10)).
2. **Imprécise** — Fiabilité (10) : « L'administrateur ne voit pas les échecs de chaque nuit depuis le
   2026-09-04 ». La liste de l'Admin n'affiche aucun état, pour aucune tâche (nom, horaire,
   commande, description) : y nommer la reconstruction n'en montrerait pas les échecs. Les échecs
   sont dans `cron_runs` et dans le récapitulatif ntfy (relecture (1)). Correction : « La page Admin
   n'affiche l'état d'aucune tâche, et sa liste écrite en dur omet la reconstruction et la passe
   `--force` du dimanche ; l'échec n'est visible que dans `cron_runs` et le récapitulatif ntfy
   quotidien (s'il est configuré) ».
   `sed -n 428,431p app/Services/AdminStatusService.php | cut -c1-120` ; `git grep -n -e 'CronRun::' -e 'cron_runs' -- app resources/js | grep -v -e Listeners -e Models`
   ```
   private function buildCrons(): array { return [ ['name' => 'Scoring Vendeur', 'schedule' => 'Quotidien à 00h30', 'command' => 'vendeur:calculate-scores', 'description' => …
   CronDigestCommand.php:37 · AppServiceProvider.php:24   (seul lecteur : le récapitulatif)
   ```
   Corrigée : fiche (10) et preuves Q8 (10). Vérifié le 2026-10-25 par
   `sed -n 428,432p app/Services/AdminStatusService.php` : nom, horaire, commande et description,
   sans état.
3. **Imprécise** — Fiabilité (9) : « Prod, table figée : … 111 des 935 valorisations de cibles diffèrent
   de celle du jour … Pour ces 111, la liste et la carte montrent une autre valeur que la fiche — … ordre
   des deux tâches : nouveau, à lister en D1e (mineur) ». En prod, les 111 viennent de la table figée
   depuis le 2026-09-03 (sept semaines de passes de valorisation), non de l'ordre de 00:45 et 01:00
   Paris ; sur dev, où la table a été reconstruite la veille, cet ordre ne fait différer aucune des
   978 valorisations de cibles. Correction : rattacher les 111 à #296, et écrire pour l'ordre des
   tâches « effet nul mesuré en dev (0 sur 978) ».
   Preuves de `company_valuations`, Q8 (1), M10c sur dev : `M10c	1	1645	978	0	…`.
   Corrigée : fiche (9), les 111 rattachés à #296 et l'ordre des tâches donné sans effet mesuré ;
   preuves Q8 (9).
4. **Imprécise** — Fiabilité (5) : « nourrit aussi le critère d'âge du score vendeur (30 points sur
   100) ». Le critère vaut 30 des 115 points de base, ramenés à 100, soit environ 26 points du
   score ; les bonus (20 et 12) s'ajoutent hors de ce total. Le commentaire du critère dit aussi
   « 30 pts sur 100 », comme la trouvaille pour D1c de `reparations.md` (hors famille : à signaler).
   Correction : « (30 des 115 points de base, environ 26 points du score sur 100) ».
   `sed -n 74,75p app/Services/Scoring/VendeurScorer.php` ; `grep -h -o -E "'max' => [0-9]+" app/Services/Scoring/Criteria/Vendeur/{AgeDirigeant,IntensiteSignaux,TypeSignaux,Anciennete,SecteurCession,RetardDepot}Criterion.php | sort -u`
   ```
   $baseNormalized = $baseMax > 0 ? (int) round(($baseScore / $baseMax) * 100) : 0;   $score = min(100, $baseNormalized + $bonusRaw);
   'max' => 10 · 'max' => 15 · 'max' => 20 · 'max' => 25 · 'max' => 30   (âge 30, intensité 25, types 20, ancienneté 15, retard 15, secteur 10 : 115)
   ```
   Corrigée : fiche (5). Vérifié le 2026-10-25, critère par critère, par
   `grep -h -o -E "'max' => [0-9]+" app/Services/Scoring/Criteria/Vendeur/<critère>Criterion.php | sort -u` :
   30, 25, 20, 15, 15 et 10, soit 115 ; et `sed -n 74,75p app/Services/Scoring/VendeurScorer.php`. Le
   même « 30 pts sur 100 » de la trouvaille pour D1c de `reparations.md` et du commentaire du
   critère est hors des fichiers de cette étape : signalé, non corrigé.
5. **Imprécise** — Lue par : « carte `GET /api/module-vendeur/companies-map`, avec des caches de 93600 s
   que seule la reconstruction réchauffe ». La carte du module est en cache 3600 s par jeu de
   départements, sans cache quand elle suit le cadre visible, et la reconstruction ne la réchauffe
   pas. Correction : séparer « Analyse (… 93600 s, réchauffés par la seule reconstruction) » et
   « carte du module (3600 s, non réchauffée) ».
   `sed -n '1550,1558p' app/Repository/VendeurRepository.php | grep -E 'bounds|remember'` ; `grep -n 'const TTL_MEDIUM' app/Support/CacheKeys.php`
   ```
   if ($bounds !== null) { return $build(); }   return Cache::remember($cacheKey, CacheKeys::TTL_MEDIUM, $build);
   247:    const TTL_MEDIUM = 3600;       // 1h
   ```
   Corrigée : fiche (Lue par) et preuves Q4. Vérifié le 2026-10-25 par
   `sed -n '1550,1558p' app/Repository/VendeurRepository.php | grep -n -E 'bounds|remember'`.
6. **Imprécise** — Rôle : « une ligne par SIREN … de la population vendeur (SIREN à modification
   BODACC publiée depuis 24 mois, …) », et preuves Q5 (« population identique à celle de
   `vendeur_scores` »). La reconstruction compare la date de publication à `DATE_SUB(NOW(), INTERVAL
   24 MONTH)`, une date et heure : elle perd le jour seuil, que la passe des scores garde (seuil en
   date). Un SIREN dont la seule modification de la fenêtre tombe ce jour-là est noté mais absent de
   la liste ce jour-là ; l'égalité mesurée en dev tient à ce que les modifications de 2024 ne sont
   gardées que pour les derniers jours de chaque mois. Correction : « (24 mois moins le jour seuil,
   que la passe des scores garde) » ; nouveau, interne.
   `grep -n "DATE_SUB(NOW(), INTERVAL 24 MONTH)" app/Console/Commands/RebuildVendeurPotentielsCommand.php app/Console/Commands/SyncVendeursToCompaniesCommand.php` ; `sed -n '34p;86p' app/Console/Commands/CalculateVendeurScoresCommand.php` ;
   `echo "SELECT DATE('2024-10-24') >= DATE_SUB(TIMESTAMP('2026-10-24 22:45:00'), INTERVAL 24 MONTH), DATE('2024-10-24') >= '2024-10-24';" | $DB` (dev, 19:29 UTC)
   ```
   RebuildVendeurPotentielsCommand.php:186 · SyncVendeursToCompaniesCommand.php:257
   $cutoff    = now()->subMonths(24)->format('Y-m-d');   ->where('m.date_publication', '>=', $cutoff)
   0	1
   ```
   Corrigée : fiche (Rôle et nouveau défaut (11), interne, réparation R56 (`database/audit/reparations.md`)) et preuves Q5. Vérifié
   le 2026-10-25 par `grep -n "DATE_SUB(NOW(), INTERVAL 24 MONTH)" app/Console/Commands/RebuildVendeurPotentielsCommand.php app/Console/Commands/SyncVendeursToCompaniesCommand.php`
   (l. 186 et 257) et `sed -n '34p;86p' app/Console/Commands/CalculateVendeurScoresCommand.php`.
7. **Forme** — Fiabilité (7) : « prod non mesuré » : contraire à la décision du 2026-10-22 ; mesure
   M21 (P7) proposée, testée sur dev (19:30:45 UTC) :
   `P7	252084	20445	769	743	6705` (lignes, sans département, département inconnu des cartes,
   `[N`, outre-mer sous `97` dans `code_postal` ; dev). Le dernier compte, 6705, manque à la fiche. (Corrigé par la prod :
   236758, 16395, 806, 780 et 6826 ; M21b, `$T` l. 41.)
   Corrigée : fiche (7) chiffrée en prod par M21b, outre-mer sous `97` compris ; preuves Q7 et
   Q8 (7).

## Mesures de production du 2026-10-25

`database/audit/complement-scores-relecture.sql` (M16 à M23), demandée par la relecture neutre,
lancée en prod en lecture seule, avec l'accord de l'utilisateur, le 2026-10-25 (dimanche) de
03:52:33 à 03:54:50 UTC (04:52 à 04:54 Paris, heure d'hiver) ; sortie `$T` (49 lignes, numéros
cités), sortie de dev `$G` ; le sens de chaque colonne citée est vérifié contre la requête. Lancée
hors du créneau de son en-tête (09:15 à 10:45 Paris) ; aucune des tâches qui pouvaient tourner
(`opportunity_scores.md`, même section) n'écrit ce que lisent M21b (la table, figée par l'échec de
sa reconstruction), M23 (type, année, date, SIREN et acheteur des annonces) ni M22c
(`cron_runs`) : sans effet. Mesures de cette table : M21b, M22b, M22c, M23 ; M16 et M19, mesures de
`vendeur_scores` et de `company_valuations`, la touchent aussi.

- **M21b, départements inconnus des cartes** (relecture (7) ; défaut (7)). Table figée, 236758
  lignes : 16395 sans département (6,9 %) ; 806 à un département que les cartes ignorent (0,3 %),
  dont 780 `[N`, début de `[NON-DIFFUSIBLE]` ; 6826 lignes d'outre-mer sous `97` dans `code_postal`
  (2,9 %), regroupées dans la liste et le filtre par département. `departement_inconnu_des_cartes`
  compte tout département non nul hors des clés des cartes (01 à 95, 971 à 976), `[N` compris.
  Dev : 252084, 20445, 769, 743 et 6705.
  `sed -n '40,41p' $T`
  ```
  mesure	lignes	sans_departement	departement_inconnu_des_cartes	non_diffusible	outre_mer_sous_97_dans_code_postal
  M21b	236758	16395	806	780	6826
  ```
- **M23, SIREN retirés comme « déjà cédés »** (défaut (8), R11). 8052 des 308697 SIREN à
  modification sur 24 mois sont retirés de la population, dont 7861 acquéreurs
  (`vendeur_scores.md`, même section ; `$T` l. 49).
- **M22c, récapitulatif des tâches** (relecture (1)). `monitor:cron-digest` a réussi ses 35
  passages des 35 derniers jours, du 2026-09-20 au 2026-10-24, chaque jour vers 18:00 UTC (20:00
  Paris, heure d'été) : il a tourné chaque soir depuis l'échec de la reconstruction (dev : 9
  passages). Mais `success` ne prouve pas l'envoi : la commande rend un succès même sans
  `NTFY_TOPIC`, le service n'écrivant alors qu'un avertissement au journal. Qu'un destinataire ait
  reçu la liste des échecs reste à confirmer par l'utilisateur, hors base.
  `sed -n '46,47p' $T` ; `sed -n '80,83p' app/Console/Commands/CronDigestCommand.php` ; `sed -n '29,33p' app/Services/NtfyService.php`
  ```
  mesure	command	status	passages	premier	dernier
  M22c	monitor:cron-digest	success	35	2026-09-20 18:00:01	2026-10-24 18:00:01
  $sent = $ntfy->send($message, 'Cimeo - Recap crons', $tags);   $this->info($sent ? '✅ Récap envoyé via ntfy.' : '⚠️ Échec envoi ntfy (voir logs).');   return self::SUCCESS;
  $topic = config('services.ntfy.topic');   if (empty($topic)) { Log::warning('NtfyService: NTFY_TOPIC non configuré — notification ignorée.'); return false;
  ```
- **M22b, réglages des verrous** (Q10, correctif de #296, « Verrous »). `REPEATABLE-READ`, 50 s et
  31536000 s, les valeurs de dev (`$T` l. 45, extrait dans `opportunity_scores.md`, même section) :
  l'`INSERT … SELECT` rétabli posera ses verrous partagés comme Q10 le décrit, et le `RENAME` peut
  attendre une lecture ouverte jusqu'à 365 jours, en bloquant les lectures suivantes.
- **M16 et M19, mesures d'autres tables.** Des 7952 lignes de la table figée sorties de la
  population (M11a), 6070 ne sont pas patrimoniales, donc listées par défaut (M16,
  `vendeur_scores.md`, même section) ; 715 de ses valorisations viennent de non-cibles (M19, comme
  M10c ; `company_valuations.md`, même section).
- Précisé dans le corps : Q7, Q8 (7) et (8), Q9, Q10, relecture (1) et (7).

## Écarts A/B tranchés par la fusion (2026-10-24)

Liste des écarts entre les relevés indépendants A et B (gardés hors dépôt) qui portent sur cette table : 5 des 34 de la fusion, numérotés comme elle. Chacun a été tranché par une commande, dont la sortie est à la question citée ; seuls certains y portent la mention « Écart A/B tranché ». Ajoutée le 2026-10-25 après la revue. Les mesures de production versées plus haut priment sur ce qu'elles corrigent (« Corrigé par la prod »).

24. vendeur_potentiels Q7 — vendeurs absents de la table figée : 54400 (A) ou 62000 (B) : deux différences de totaux ; retenu « au moins 54400 au 2026-10-18 » (borne déduite), M11a.
25. vendeur_potentiels Q7 — départements inconnus des cartes : 769 (A) ou 743 + 1 + 6 (B) : A (`99` 18 et `00` 1 ne sont pas des clés de `departmentCoordinates.ts`).
26. vendeur_potentiels Q8 (4) — drapeau patrimonial : base 399 (A) ou 1300 (B) : bases différentes, 44 et 9 concordants ; les 1256 de plus de B ont une forme juridique inconnue au rebuild du 2026-10-22, enrichie depuis ; M14 (dev 45, 10, 36) retenu.
27. vendeur_potentiels Q5 — coût des caches à froid : « quelques centaines de ms » (A) ou « ~17 s » (B) : les commentaires du code donnent ~360 ms pour les signaux mensuels (`4ff498c`, 2026-08-18, plus récent que le « ~17 s » de `0e6cd6f`) et ~2,7 s pour l'Analyse ; supposé, non mesuré en prod.
28. vendeur_potentiels Q8 (3) — familles et SCI faussées par R3 (8583, 4579 en prod) : présent chez B seul ; retenu (P7 de D1c).
