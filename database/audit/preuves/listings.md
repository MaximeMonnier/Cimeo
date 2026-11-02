# listings

Preuves fusionnées des relevés A et B (#291, étape 3 de `database/audit/METHODE.md`), 2026-10-25.
Sources : relevés A et B du 2026-10-25 (mesures de dev de 10:39 à 13:55 UTC), gardés hors dépôt ;
fusion : chaque écart tranché par une commande lancée de 15:23 à 18:57 UTC, heure donnée avec les
extraits qui en dépendent. `$DB` = `docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; chaque requête commence par
`SET SESSION max_execution_time = 300000; SET SESSION TRANSACTION READ ONLY; SET time_zone = '+00:00';`
(et `SET SESSION information_schema_stats_expiry = 0;` quand elle lit `information_schema`) et sa
sortie passe par `2>&1 | grep -v Warning` : préfixe et suffixe omis ; une requête s'écrit
`echo "…" | $DB`. Mesure regroupée AN0 à AN99 de la fusion (SQL dans le fichier de travail, hors
dépôt) : passée sur dev le 2026-10-25 de 15:55:14 à 15:55:20 UTC, sortie de dev citée par son
identifiant. `$L` = `storage/logs/laravel.log` (journal de dev, première ligne le 2026-08-24).
Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, 2026-10-20 08:16 UTC ;
colonnes = nombre de valeurs non nulles, d'où un compte égal au total pour `is_active`, `NOT
NULL`) ; `$Q` = `database/audit/complement-scores-fusion-prod.txt` (M12b, 2026-10-24 de 16:38:31 à
16:42:45 UTC) ; `$E` = `database/audit/complement-entreprises-relecture-prod.txt` (LI1, versionnée le
2026-10-24 à 13:19 Paris) ; `$X` = `database/audit/complement-divers-prod.txt` (cache, prise le
2026-10-25 de 10:32 à 10:36 UTC, entre les commits `9cf2c98` et `0f4e8a4`). Heures en UTC, sauf
« Paris » ; l'application tourne en UTC (`config/app.php`). Un chiffre de dev est marqué « dev ».
La dev est la copie de la prod restaurée le 2026-08-17 vers 15:00 UTC (`bodacc_scan_jobs.md`,
Q7) : une annonce créée avant `2026-08-17 15:00:00`, et une ligne `cron_runs` d'avant cette heure,
sont dites « copie » (supposées identiques à la prod de ce jour) ; après, la dev écrit elle-même,
par son propre planificateur, qui n'a tourné que du 2026-08-18 au 2026-08-23 et sept jours
d'octobre (Q5). Aucun SIREN, titre, nom, commune ni URL ne sort ici. Commandes lancées depuis la
racine du dépôt.

## Q1 — Schéma

- 24 colonnes, en dev comme en prod : `source` varchar(50) obligatoire ; `external_id`
  varchar(100), `url` text, `titre` varchar(500), `secteur_raw` varchar(200), `commune`
  varchar(100), `departement` char(3), `region` varchar(100), `ca_min`, `ca_max`, `prix_demande`
  bigint unsigned, `motif_cession` varchar(200), `date_publication` date, `siren` char(9),
  `siren_confidence` tinyint unsigned, `siren_resolved_at` timestamp, `latitude`, `longitude`
  decimal(10,7), `geocoded_at` timestamp, nullables ; `is_active` `NOT NULL DEFAULT 1` ;
  `scraped_at` `NOT NULL DEFAULT CURRENT_TIMESTAMP` ; horodatages. Index unique
  `(source, external_id)`, sur une colonne nullable (deux `external_id` nuls ne se heurteraient
  pas ; aucun écrivain n'en écrit de nul : repli `md5` de l'adresse pour JAL et Transentreprise,
  identifiant lu dans l'adresse pour Greffe) ; index `siren`, `(departement, date_publication)`,
  `(is_active, date_publication)`, `source` ; aucune clé étrangère, ni depuis ni vers la table.
  `echo "SELECT table_name, COUNT(*) colonnes, GROUP_CONCAT(column_name ORDER BY ordinal_position SEPARATOR ',') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name IN ('listings', 'ma_news', 'csv_imports') GROUP BY table_name;" | $DB` (15:24) ;
  `awk -F'\t' 'NR==22 { s = $2; sub(/.*"colonnes":\{/, "", s); sub(/\}.*/, "", s); n = split(s, a, ","); print $1, n }' $R` ;
  `echo "SHOW CREATE TABLE listings\G" | $DB` (relevés A et B) ; mesures AN3a et AN4b sur dev (15:55) ;
  `git grep -n -E "md5\(|externalId" -- app/Services/GreffeScraperService.php app/Services/JalScraperService.php app/Services/RssWatcherService.php | cut -c1-150`
  ```
  listings	24	id,source,external_id,url,titre,secteur_raw,commune,departement,region,ca_min,ca_max,prix_demande,motif_cession,date_publication,siren,siren_confidence,siren_resolved_at,latitude,longitude,geocoded_at,is_active,scraped_at,created_at,updated_at
  listings 24
  `external_id` varchar(100) DEFAULT NULL, … `is_active` tinyint(1) NOT NULL DEFAULT '1', `scraped_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP, … ) ENGINE=InnoDB AUTO_INCREMENT=2108
  AN3a : une seule clé étrangère sur ces trois tables, celle de rcs_changes_2025 vers csv_imports
  AN4b	listings	listings_active_date_idx	0	is_active,date_publication · listings_dept_date_idx	0	departement,date_publication · listings_siren_idx	0	siren
  AN4b	listings	listings_source_idx	0	source · PRIMARY	1	id · uq_listings_source_external	1	source,external_id
  GreffeScraperService.php:270:            $externalId = $match[2];
  JalScraperService.php:260:            if ($externalId === null) {   261:                $externalId = md5($url);
  RssWatcherService.php:165:            externalId:      $externalId ?? md5($link),
  ```
- Deux migrations d'un seul commit chacune, jamais modifiées : création (`11de4dd`, 2026-05-24,
  lot 26 en dev) et coordonnées `latitude`, `longitude`, `geocoded_at` (`a250976`, 2026-06-07,
  lot 28).
  `git log --format='%h %ad %s' --date=short --name-only -- database/migrations/2026_05_24_000001_create_listings_table.php database/migrations/2026_06_07_000001_add_geocoding_to_listings_table.php` (extrait de la commande commune aux trois tables) ;
  `echo "SELECT migration, batch FROM migrations WHERE migration REGEXP 'csv_imports|rcs_changes|listings|ma_news' ORDER BY id;" | $DB`
  ```
  a250976 2026-06-07 feat: ajout des annonces legale sur la page daccueil et de plus gros signaux de cession sur — …add_geocoding_to_listings_table.php
  11de4dd 2026-05-24 features: analyse des fulx rss pour transentreprise — …create_listings_table.php
  2026_05_24_000001_create_listings_table	26 · 2026_06_07_000001_add_geocoding_to_listings_table	28
  ```
- Dev : table recréée par la restauration le 2026-08-17 à 15:07:59 ; 2107 lignes, ids de 1 à 2107,
  compteur à 2108 : aucun trou, donc aucune ligne supprimée et aucune insertion échouée depuis la
  création de la table en prod (supposé : la restauration garde les ids ; aucun écrivain ne
  supprime, Q3). Codes département : deux chiffres, outre-mer sur trois (`971` à `974`), Corse en
  `2a` et `2b` minuscules (Transentreprise seulement) ; 103 annonces Transentreprise et 1 JAL sans
  département.
  `echo "…; SELECT MIN(id), MAX(id), COUNT(*) FROM listings;" | $DB` (18:46) ; mesure AN1b sur dev ;
  `echo "SELECT source, departement, COUNT(*) FROM listings WHERE departement IS NULL OR departement NOT REGEXP '^[0-9]{2}$' GROUP BY source, departement ORDER BY source, departement;" | $DB` (15:44)
  ```
  1	2107	2107
  AN1b	listings	2026-08-17 15:07:59	2108	1757	1.95	6
  greffe 971 2 · greffe 974 1 · jal NULL 1 · jal 971 4 · jal 972 2 · jal 973 1 · jal 974 1
  transentreprise NULL 103 · transentreprise 2a 3 · transentreprise 2b 15 · transentreprise 972 1
  ```
- Prod : les mêmes 24 colonnes (ci-dessus) ; index, compteur, plus grand id et date de création non
  mesurés (AN1a, AN1b, AN4a, AN4b).

## Q2 — Modèle

- Aucun modèle Eloquent : écritures et lectures par `DB::table('listings')` et SQL brut.
  `ls app/Models/ | grep -i -E 'listing|potentiel|news|csv'`
  ```
  CsvImport.php
  MaNews.php
  ```
- Le DTO `App\DTO\Listing\ScrapedListingDto` porte 13 colonnes (`source` à `date_publication`) :
  ni `siren`, ni `is_active`, ni les coordonnées ; une mise à jour par le DTO n'efface donc jamais
  un SIREN. Pas d'ENUM, rien d'écrit hors schéma.
  `sed -n '25,39p' app/DTO/Listing/ScrapedListingDto.php | grep -o -E "'[a-z_]+'" | sort -u | wc -l` ;
  `sed -n '25,39p' app/DTO/Listing/ScrapedListingDto.php | grep -o -E "'[a-z_]+'" | tr '\n' ' '` (relevé B)
  ```
  13
  'source' 'external_id' 'url' 'titre' 'secteur_raw' 'commune' 'departement' 'region' 'ca_min' 'ca_max' 'prix_demande' 'motif_cession' 'date_publication'
  ```

## Q3 — Écrivains

Inventaire des accès à la table dans `app` (écritures : `ListingRepository.php:31, 42, 62, 104,
124`, `GeocodeListingsCommand.php:76`) ; aucune suppression, ni Eloquent ni SQL brut, aucun seeder,
aucune route ni aucun job.
`git grep -n -E "DB::table\('listings'\)|FROM listings|from\('listings" -- app | cut -c1-130` ;
`git grep -n -E "ma_news|MaNews|listings" -- app routes database/seeders | grep -i -E "delete\(|truncate|forceDelete|destroy|DELETE FROM"` (vide)
```
GeocodeListingsCommand.php:35, 76 · RebuildVendeurPotentielsCommand.php:195 · ResolveListingSirensCommand.php:84 · VendeurController.php:55
CompanyRepository.php:794 · ListingRepository.php:25, 31, 42, 62, 104, 124, 138, 151 · VendeurRepository.php:62, 64, 692, 1142, 1149, 1203, 1213, 1323, 1334, 1396, 1753, 1768, 1911
AdminStatusService.php:157, 158, 165 · GreffeScraperService.php:113 · JalScraperService.php:110 · ListingDetectedCriterion.php:51
```
Crons (`sed -n '436,495p' bootstrap/app.php`), tous `->timezone('Europe/Paris')`, `runInBackground()` :
```
listings:scrape --source=all                     dailyAt('07:00')     withoutOverlapping()
listings:resolve-sirens --source=all --limit=200 dailyAt('08:00')     withoutOverlapping()
listings:geocode --limit=300                     dailyAt('08:30')     withoutOverlapping(60)
listings:cleanup --source=all --limit=500        weeklyOn(0, '09:00') withoutOverlapping(30)   (dimanche)
```

- W1 — `ListingRepository::upsertListing()` : si `(source, external_id)` existe, met à jour les 13
  colonnes du DTO, `is_active = 1` et `updated_at` ; sinon insère les 13 colonnes, `is_active = 1`,
  `scraped_at`, `created_at`, `updated_at`. Appelé par les trois services de `listings:scrape`.
- W2 — `upsertListingWithSiren()` : W1, puis `siren`, `siren_confidence = 100`,
  `siren_resolved_at`, puis les cinq colonnes `listing_*` de `companies` (`updateCompanyListing()`,
  preuves `companies.md`, W12 et LI1 ; colonnes sans lecteur, chantier B1 de la fiche
  `companies`). Appelé par JAL et Greffe quand la page détail porte un SIREN.
- W3 — `tryResolveSiren()` : `SirenResolverService::resolve(nom, commune, departement)` (Annuaire
  Entreprises, `recherche-entreprises.api.gouv.fr`), puis `siren`, `siren_confidence`,
  `siren_resolved_at` et `companies.listing_*`. Nom cherché : le titre pour JAL et Greffe, le
  secteur (`secteur_raw`) pour Transentreprise. Rien n'est écrit sous 70 de confiance ni sur une
  réponse refusée ; le barème donne 60 points à la ressemblance du nom, 30 (ou 20) à la commune, 10
  à une entreprise active : 100 est donc possible sans SIREN lu dans le texte. La méthode ne
  regarde pas si l'annonce a déjà un SIREN : elle le remplace par tout résultat d'au moins 70.
  Appelée par JAL et Greffe quand le texte n'a pas de SIREN, par Transentreprise pour chaque
  article du flux à chaque passage, et par `listings:resolve-sirens`.
  `grep -n -v -E '^\s*(\*|/\*\*|\*/|//)' app/Repository/ListingRepository.php | sed -n '1,200p' | cut -c1-150` (extrait) ;
  `sed -n '85,110p' app/Services/RssWatcherService.php` ; `sed -n '170,200p' app/Services/SirenResolverService.php` (barème, preuves `ma_news.md`, Q3)
  ```
  25: $exists = DB::table('listings') ->where('source', $dto->source) ->where('external_id', $dto->externalId) ->exists();
  30: if ($exists) { DB::table('listings') … ->update(array_merge($dto->toArray(), [ 'is_active' => true, 'updated_at' => now(), ])); return false; }
  42: DB::table('listings')->insert(array_merge($dto->toArray(), [ 'is_active' => true, 'scraped_at' => now(), 'created_at' => now(), 'updated_at' => now(), ]));
  58: public function upsertListingWithSiren(…) { $isNew = $this->upsertListing($dto); … ->update([ 'siren' => $siren, 'siren_confidence' => 100, 'siren_resolved_at' => now(), … ]); $this->updateCompanyListing($dto, $siren);
  82: public function tryResolveSiren(ScrapedListingDto $dto): bool
  86: $nom = in_array($dto->source, ['jal', 'greffe'], true) ? $dto->titre : ($dto->secteurRaw ?? $dto->titre);
  94: $result = $this->sirenResolver->resolve( $nom, $dto->commune, $dto->departement, );   100: if ($result === null) { return false; }
  104: DB::table('listings') … ->update([ 'siren' => $result['siren'], 'siren_confidence' => $result['confidence'], 'siren_resolved_at' => now(), … ]);   114: $this->updateCompanyListing($dto, $result['siren']);
  161: private function updateCompanyListing(…) { DB::table('companies') ->where('siren', $siren) ->whereNull('deleted_at') ->update([ 'listing_source' …, 'listing_url' …, 'listing_detected_at' …, 'listing_prix_demande' …, 'listing_motif' …
  $isNew = $this->listingRepository->upsertListing($dto);   if ($this->listingRepository->tryResolveSiren($dto)) { $stats['resolved']++; }
  ```
  Les 8 SIREN Transentreprise de dev ont tous été écrits plus d'un jour après la création de
  l'annonce, par un passage du flux (05:00 UTC) ou de `listings:resolve-sirens` (06:02 UTC)
  (dev, 15:31) :
  `echo "SELECT id, created_at, siren_resolved_at, updated_at, is_active, siren_confidence, commune IS NOT NULL avec_commune FROM listings WHERE source = 'transentreprise' AND siren IS NOT NULL ORDER BY id;" | $DB`
  ```
  403 2026-05-30 05:00:29 → 2026-06-04 05:00:28 · 636 06-13 → 10-09 06:02:18 · 722 06-18 → 10-10 06:03:02 · 909 06-26 → 07-01 05:00:29
  992 07-03 → 07-04 05:00:07 · 1647 08-14 → 08-19 05:00:17 · 1846 10-09 → 10-10 05:00:42 · 1912 10-20 → 10-25 06:01:01
  ```
- W4 — `markInactive()` (`is_active = 0`, `updated_at`), appelé par `listings:cleanup` (dimanche
  09:00 Paris) quand une requête `HEAD` rend 404. Le code lu est celui de la première réponse
  (`$headers[0]`) alors que les redirections sont suivies : une annonce qui redirige (301, 302)
  puis rend 404 n'est jamais retirée, un 410 non plus, ni une page d'expiration servie en 200.
  Sélection : `getActiveUrls()`, `is_active = 1`, `LIMIT 500`, sans `ORDER BY` ; en dev, le plan
  parcourt la table dans l'ordre des id (AN7e). Sortie toujours `SUCCESS` (sauf option fausse).
  `sed -n '40,70p;88,125p' app/Console/Commands/CleanupListingsCommand.php` ;
  `grep -n -E "getActiveUrls|return Command::|return self::" app/Console/Commands/CleanupListingsCommand.php app/Console/Commands/GeocodeListingsCommand.php`
  ```
  $statusCode = $this->getHttpStatus($row->url);   if ($statusCode === 404) { if (!$dryRun) { $repository->markInactive($row->source, $row->external_id);
  'method' => 'HEAD', 'timeout' => 10, … 'follow_location' => true, 'max_redirects' => 5, 'ignore_errors' => true,
  $headers = @get_headers($url, false, $ctx);   // Premier header : "HTTP/1.1 200 OK" ou "HTTP/2 404 Not Found"   if (preg_match('#HTTP/\S+\s+(\d{3})#', $headers[0], $m)) {
  CleanupListingsCommand.php:29: return Command::FAILURE;   :34: $listings = $repository->getActiveUrls($source, $limit);   :39, :87: return Command::SUCCESS;
  ```
- W5 — `listings:geocode` (08:30 Paris) : `latitude`, `longitude`, `geocoded_at`, `updated_at` des
  annonces actives à commune et sans coordonnées, 300 au plus, les plus récentes d'abord ; un échec
  n'écrit rien et revient chaque jour ; `--force` existe mais n'est pas planifié (une commune
  réécrite par W1 garde ses anciennes coordonnées). Centroïde de la commune par la BAN : si aucun
  résultat n'est dans le département de l'annonce (ou si l'annonce n'a pas de département), le
  premier résultat, d'un autre département, est gardé.
  `sed -n '30,50p;70,85p' app/Console/Commands/GeocodeListingsCommand.php` ; `grep -c 'listings:geocode --force' bootstrap/app.php` ;
  `sed -n '125,175p' app/Services/BanGeocoderService.php`
  ```
  ->where('is_active', true) ->whereNotNull('commune') ->where('commune', '!=', '');   if (! $force) { … $q->whereNull('latitude') ->orWhereNull('longitude');
  $rows = $query->orderByDesc('date_publication')->limit($limit)->get();
  DB::table('listings')->where('id', $row->id)->update([ 'latitude' => $coords['lat'], 'longitude' => $coords['lng'], 'geocoded_at' => now(), 'updated_at' => now(), ]);
  0
  // 1er résultat valable conservé en repli si aucun ne matche le département.   $fallback ??= $coords;
  if ($this->matchesDept($citycode, $postcode, $dept)) { return [ … ]; }   …   return ['lng' => (float) $fallback[0], 'lat' => (float) $fallback[1]];
  ```
- W6 — `listings:resolve-sirens` (08:00 Paris) : W3 sur `getUnresolved()` = `siren IS NULL AND
  is_active = 1 LIMIT 200`, sans `ORDER BY` ni trace d'échec (les mêmes lignes reviennent le
  lendemain) ; en dev, le plan passe par l'index `siren` (AN7e) ; puis il recalcule le score
  vendeur des SIREN trouvés (preuves `vendeur_scores.md`, W3), sans la clé `types_signaux`, ce que
  fige `tests/Feature/Scoring/VendeurScoresHorsScorerTest.php` (#196). Sortie toujours `SUCCESS`.
  `sed -n '136,144p' app/Repository/ListingRepository.php` (même extrait de dépôt) ;
  `grep -n -E "getUnresolved|tryResolveSiren|recalculateVendeurScores|return Command::|return self::|types_signaux|array_slice" app/Console/Commands/ResolveListingSirensCommand.php | cut -c1-150` ;
  `grep -n -E "types_signaux|resolve-sirens|ResolveListingSirens|#196" tests/Feature/Scoring/VendeurScoresHorsScorerTest.php | cut -c1-150`
  ```
  return DB::table('listings') ->whereNull('siren') ->where('is_active', true) ->when($source !== 'all', …) ->limit($limit) ->get();
  37: $listings = $repository->getUnresolved($source, $limit);   81: if ($repository->tryResolveSiren($dto)) {   121: $this->recalculateVendeurScores(array_slice($resolvedSirens, 0, 200), $vendeurScorer);   126: return Command::SUCCESS;
  15: * Fige les scores vendeur qu'écrivent `listings:resolve-sirens` et `bodacc:sync-vendeurs` hors de
  16: * `vendeur:calculate-scores`, avant que D6 (#196) ne leur fasse lire les types de signaux : sans la
  ```
- Les trois sources de `listings:scrape` :
  - JAL (`JalScraperService`, annonces-legales.fr) : deux listes, `cession-de-fonds-de-commerce` et
    `dissolution-amiable`, rangées sous la même `source = 'jal'`, sans colonne de type ; seule la
    page 1 (les 100 dernières) ; une annonce déjà en base est ignorée avant toute écriture (jamais
    mise à jour, jamais réactivée) ; SIREN : premier « sous le numéro … » (puis trois autres motifs)
    du texte de la page détail ; `secteur_raw`, `region` et `ca_max` toujours nuls, `ca_min` cherché
    dans le texte (jamais trouvé en dev) ; adresse : domaine du site ajouté à un chemin relatif.
  - Greffe (`GreffeScraperService`, lelegaliste.fr) : cessions de fonds seules, 5 pages au plus ;
    annonce existante ignorée ; titre = nom du cédant tiré du détail ; SIREN : premier SIREN ou RCS du
    texte, pris pour le cédant (« Le cédant est mentionné EN PREMIER ») ; `secteur_raw` = activité
    tirée du texte ; `region`, `ca_min`, `ca_max` nuls ; motif cherché dans tout le texte de la page ;
    date de la liste, sinon le jour du passage.
  - Transentreprise (`RssWatcherService`, flux RSS) : chaque article du flux est réécrit (W1) et
    re-résolu (W3) à chaque passage ; `secteur_raw` tiré du titre, `departement` et `region` de
    l'adresse ; commune, CA, prix et motif cherchés dans la description, `ca_min` et `ca_max` par
    les mêmes motifs (le paramètre de type n'y sert pas) ; Corse en `2a`/`2b` ; date du flux, sinon
    le jour du passage.
  `grep -n -E "TYPES|dissolution|sous le num|siren|SIREN|preg_match|extractMotif|str_contains|'départ'|'depart'|secteurRaw:|region:|caMin:|caMax:|hasNext|alreadyExists" app/Services/JalScraperService.php | cut -c1-170` (extrait) ;
  `sed -n '248,272p' app/Services/JalScraperService.php` ;
  `grep -n -E "TYPES|MAX_PAGES|alreadyExists|secteurRaw:|region:|caMin:|caMax:|prixDemande:|motifCession:|datePublication:|'date' +=>|function extractMotif|function extractActivite|'dissolution'|sidebar|strip_tags|extractSiren|upsertListingWithSiren|tryResolveSiren" app/Services/GreffeScraperService.php | cut -c1-160` ;
  `sed -n '376,420p;455,500p' app/Services/GreffeScraperService.php` (extraits) ; `sed -n '230,300p' app/Services/RssWatcherService.php` (extraits)
  ```
  28: private const TYPES = [   30: 'dissolution-amiable',   101: $hasNext = false;   110: $alreadyExists = DB::table('listings')   115: if ($alreadyExists) {
  138: secteurRaw: null,   141: region: null,   142: caMin: $detail['ca_min'],   143: caMax: null,   157: if ($detail['siren'] !== null) { // SIREN trouvé directement dans le texte — confiance 100%
  311: if (preg_match('/sous\s+le\s+num[eé]ro\s+(\d{9})/iu', $text, $m)) {   388: 'départ' => 'départ',   401: if (str_contains($lower, $keyword)) {
  $url  = str_starts_with($path, 'http') ? $path : self::BASE_URL . $path;
  Greffe 32: TYPES · 37: MAX_PAGES = 5 · 118: if ($alreadyExists) { · 154: secteurRaw: $detail['activite'], · 157-159: region, caMin, caMax: null · 162: datePublication: $row['date'],
  Greffe 288: 'date' => $context['date'] ?? now()->format('Y-m-d'), · 359: $text = html_entity_decode(strip_tags($html), …) · 464: 'dissolution' => 'dissolution',
  Greffe * Le cédant est mentionné EN PREMIER dans l'annonce, avant l'acquéreur. * On prend le premier SIREN/RCS trouvé = celui du cédant.
  Greffe * ⚠️ lelegaliste.fr injecte du texte de sidebar dans le texte brut — d'où le filtrage des * valeurs parasites connues.
  RSS 'ca_min' => $this->extractCa($text, 'min'),   'ca_max' => $this->extractCa($text, 'max'),   private function extractCa(string $text, string $type): ?int   (motifs sans $type)
  ```
- Aucune route web, aucun job ni seeder n'écrit la table ; les tests l'écrivent dans la base de
  test seulement.
  `git grep -n -E "DB::table\('listings'\)|listings" -- tests | cut -c1-120`
  ```
  tests/Feature/Scoring/ScorersGoldenTest.php:281:                DB::table('listings')->insert($annonce + [
  tests/Feature/Scoring/VendeurScoresHorsScorerTest.php:58:        DB::table('listings')->insert([
  ```
- Commentaire contredit : `SirenResolverService` dit qu'un SIREN sous 70 est « conservé dans
  listings », alors que `resolve()` rend `null` sous 70 et que rien n'est écrit.
  `grep -n -E "ACCEPTANCE_THRESHOLD|…|SIREN conservé|…" app/Services/SirenResolverService.php` (commande complète : `ma_news.md`, Q3)
  ```
  15: *   < 70 → SIREN conservé dans listings mais sans liaison companies
  61: if ($best === null || $best['confidence'] < self::ACCEPTANCE_THRESHOLD) {   62: return null;
  ```

## Q4 — Lecteurs

- R1 — `VendeurRepository::getListings()` (l. 1753-1850, sans cache) : annonces actives, une par
  SIREN (Greffe, puis JAL, puis Transentreprise), jointes à `companies`, `vendeur_scores` et aux
  valorisations. Débouchés : la page `/module-vendeur/annonces?source=annonces-legales`, prop
  `listings` (`Annonces.tsx` : titre ou secteur, motif, « SIREN identifié », bouton « Voir la fiche
  vendeur » à la place de « Voir l'annonce originale » dès qu'un SIREN existe) ; le tableau de la
  carte d'accueil `/`, couche annonces (`CarteController::annoncesTable()`, l. 964-1012 : lien
  `/entreprise/{siren}` si SIREN, sinon l'adresse de l'annonce, département converti) ; et l'export
  CSV de la carte (`/export.csv`, `exportCsv()` → `layerRows()` → `annoncesTable()`, appelé par
  `Carte.tsx:2276`).
  `sed -n '1755,1800p' app/Repository/VendeurRepository.php | grep -n -E "DB::table|leftJoin|where\('listings.is_active|dedup|ROW_NUMBER|PARTITION|ORDER BY" | cut -c1-170` ;
  `grep -n -E "SIREN identifié|module-vendeur/vendeurs/|annonce originale|Voir la fiche vendeur|row.siren \?|row\.url" resources/js/pages/ModuleVendeur/Annonces.tsx | cut -c1-150` ;
  `grep -n -E "dept_canonical" app/Repository/VendeurRepository.php app/Http/Controllers/CarteController.php resources/js/pages/ModuleVendeur/Annonces.tsx` ;
  `grep -n -E "function layerRows|function layerCount|'annonces' =>|annoncesTable|annoncesCount" app/Http/Controllers/CarteController.php | cut -c1-140` ;
  `grep -n -E "exportCsv|export\?|/export" routes/web.php resources/js/pages/Carte.tsx resources/js/components/carte/HomeMap.tsx | cut -c1-160` ;
  `grep -n -E "export\.csv|home\.export|exportUrl" resources/js/components/carte/*.tsx resources/js/pages/*.tsx | cut -c1-150`
  ```
  2: DB::raw("ROW_NUMBER() OVER ( 3: PARTITION BY siren 4: ORDER BY CASE source   14: $query = DB::table('listings')   15: ->leftJoinSub($dedupSub, 'dedup', …)
  16: ->leftJoin('companies AS c', …)   19: ->leftJoin('vendeur_scores AS vs', 'vs.siren', '=', 'listings.siren')   20: ->leftJoinSub($valuationSub, 'cv', …)   21: ->where('listings.is_active', true);
  579: SIREN identifié : {row.siren}   602: {row.siren ? (   604: href={`/module-vendeur/vendeurs/${row.siren}`}   607: Voir la fiche vendeur   612: href={row.url}   617: Voir l'annonce originale
  CarteController.php:986:            'dept' => $r->dept_canonical,   VendeurRepository.php:1836:                DB::raw("({$deptSqlSelect}) AS dept_canonical"),
  656: private function layerRows(string $tab, array $o): array   660: 'annonces' => $this->annoncesTable($o),   964: private function annoncesTable(array $o): array
  routes/web.php:22:        Route::get('/export.csv', [CarteController::class, 'exportCsv'])->name('home.export');
  resources/js/pages/Carte.tsx:2276:                                    href={`${route('home.export')}?${toQueryString(export
  ```
- R2 — `getListingsMapData()` (cache `vendeur.listings_map.v3`, 3600 s, sans réchauffage) : cercles
  par département d'`Annonces.tsx` (prop `listings_map`) et couche annonces de la carte d'accueil
  (`layers.annonces`, `getCarteAnnonces()`, `CarteController.php:224`).
- R3 — `getListingsMapItems()` (cache `vendeur.listings_map_items.v4`, 3600 s) : points
  d'`Annonces.tsx` (`listings_map_items`) et de la carte d'accueil (`annoncesItems`,
  `Inertia::optional`, l. 246) ; position = coordonnées de l'entreprise du SIREN, sinon de la commune
  de l'annonce ; sans les deux, préfecture du département avec un léger décalage ; popup vers
  `/entreprise/{siren}`.
  `git grep -n -E "COALESCE\(c\.(latitude|longitude)|JAL : SIREN direct|ScrapeListingsCommand" -- app tests | cut -c1-150` (extrait) ;
  `sed -n '468,480p' resources/js/components/carte/HomeMap.tsx` ;
  `grep -n -E "picsum|Street View|streetview|row\.url|item\.url" resources/js/components/carte/HomeMap.tsx | cut -c1-170` (extrait)
  ```
  app/Repository/VendeurRepository.php:1201:                    COALESCE(c.latitude,  l.latitude)  AS lat,   :1202: COALESCE(c.longitude, l.longitude) AS lng
  if (item.lat != null && item.lng != null) return [item.lat, item.lng];   const c = item.departement ? departmentCoordinates[item.departement] : null;   …   return [c.lat + jitter(1), c.lng + jitter(7)];
  42:    return `https://picsum.photos/seed/${row.siren ?? row.url}/300/120`;   489:        url: item.siren ? `/entreprise/${item.siren}` : item.url,
  ```
- R4 — `getListingsDepartements()` (sans cache, l. 1911) : liste des départements d'`Annonces.tsx`.
- R5 — `getListingsStats()` (cache `vendeur.listings_stats.v1`, 3600 s) : encart « Annonces » de
  `/module-vendeur/analyse` (prop `listings_stats` : totaux par source, SIREN résolus, cinq premiers
  départements bruts, sans la conversion de `listingDeptSql()` : Corse en `2a`/`2b`).
  `sed -n '1140,1156p' app/Repository/VendeurRepository.php` (extrait) ; `git grep -n -E "listingDeptSql|function listingDept" -- app | cut -c1-140`
  ```
  // Top 5 départements (colonne `departement` déjà extraite à l'import)
  SELECT departement AS dept, COUNT(*) AS count FROM listings WHERE is_active = 1 AND departement IS NOT NULL AND departement != '' GROUP BY departement ORDER BY count DESC LIMIT 5
  VendeurRepository.php:1187, 1303, 1811, 1821, 1909 : $this->listingDeptSql(…)   (1289 : la définition ; aucun appel dans getListingsStats)
  ```
- R6 — `VendeurRepository::getStats()` (cache `vendeur.stats.v7`, 93600 s, réchauffé par la seule
  reconstruction des vendeurs, vidé chaque nuit par `vendeur:calculate-scores`) : tuiles du tableau
  de bord `/module-vendeur` « Annonces de cession » (`nb_annonces_actives`, annonces actives) et
  « En vente officiellement » (`nb_en_vente`, lignes actives à SIREN, toutes sources, libellée
  « vendeurs avec annonce JAL ou Greffe résolue »), dont le clic ouvre la liste des vendeurs
  filtrée `has_listing=1` (R10).
  `sed -n 62,64p app/Repository/VendeurRepository.php` (relevé A) ;
  `sed -n '244,270p' resources/js/pages/ModuleVendeur/Dashboard.tsx | grep -n -E "has_listing|nb_en_vente|JAL ou Greffe|En vente|nb_annonces"`
  ```
  SELECT 'annonces_actives' AS k, COUNT(*) AS v FROM listings WHERE is_active = 1 … SELECT 'en_vente',  COUNT(*) FROM listings WHERE is_active = 1 AND siren IS NOT NULL
  3: {/* En vente officiellement */}   8: data: { has_listing: '1' },   22: {fmt(stats.nb_en_vente)}   25: vendeurs avec annonce JAL ou Greffe résolue
  ```
- R7 — `/module-vendeur/vendeurs`, prop `listing_count` (cache
  `vendeur.listing_active_siren_count.v1`, 1800 s) : SIREN distincts d'annonces actives, toutes
  sources, affichés à côté de la case « Annonces officielles », qui filtre
  `vendeur_potentiels.has_active_listing` (R10).
  `sed -n 55p app/Http/Controllers/ModuleVendeur/VendeurController.php | cut -c1-200` (relevés A et B) ; `sed -n '384,390p' resources/js/pages/ModuleVendeur/Vendeurs.tsx`
  ```
  'listing_count' => Cache::remember(CacheKeys::VENDEUR_LISTING_ACTIVE_SIREN_COUNT, CacheKeys::TTL_SHORT, fn () => DB::table('listings')->where('is_active', true)->whereNotNull('siren')->distinct()->count('siren')
  Annonces officielles   {listing_count > 0 && ( <span className="text-xs text-muted-foreground">({listing_count})</span>
  ```
- R8 — `getListingDetected()` (sans cache, l. 690-718) : meilleure annonce active du SIREN, Greffe
  puis JAL puis confiance, sans départage final ; bloc « Annonce de cession officielle » de la fiche
  `/module-vendeur/vendeurs/{siren}`, par les trois chemins de `getVendeurDetail()`.
  `sed -n '688,720p' app/Repository/VendeurRepository.php | grep -n -E "function|where|orderBy|first|select"`
  ```
  3: private function getListingDetected(string $siren): ?array   6: ->where('siren', $siren)   7: ->where('is_active', true)   8: ->orderByRaw("   15: ->orderByDesc('siren_confidence')   17: ->first();
  ```
- R9 — `ListingDetectedCriterion` (bonus hors dénominateur du score vendeur) : annonce active JAL ou
  Greffe à confiance d'au moins 70 → 20 points, autre annonce active → 10, sans limite de date ; lu
  par `VendeurScorer`, donc par chaque écrivain de `vendeur_scores`. Son commentaire présente toute
  annonce JAL ou Greffe comme « confirmation explicite de mise en vente » et la confiance 100 comme
  un SIREN extrait du texte.
  `sed -n '8,20p;45,95p' app/Services/Scoring/Criteria/Vendeur/ListingDetectedCriterion.php` (extraits)
  ```
  * Un SIREN présent dans `listings` (source JAL ou Greffe, confiance ≥ 70) représente
  * une confirmation explicite de mise en vente — signal le plus fort du VendeurScorer.
  *   - 'jal'    : annonces-legales.fr — SIREN extrait du texte légal (confiance 100%)
  ->where('siren', $siren) ->where('is_active', true) ->orderByRaw(" CASE WHEN source = 'greffe' THEN 2 WHEN source = 'jal' THEN 1 ELSE 0 END DESC ") ->orderByDesc('siren_confidence')
  return ['score' => 20, 'max' => 20, 'details' => $detail];   return ['score' => 10, 'max' => 20, 'details' => $detail];
  ```
- R10 — `vendeur:rebuild-potentiels` : `has_active_listing` (annonce active, toutes sources) et
  `has_official_listing` (JAL ou Greffe) de `vendeur_potentiels`, lus par le filtre de R7, la
  pastille d'annonce de la liste des vendeurs, la colonne `has_listing` du tableau de la carte et
  l'agrégat « avec annonce » de l'Analyse ; table figée en prod depuis le 2026-09-03
  (`vendeur_potentiels.md`, Q8 (1)).
  `sed -n '192,197p' app/Console/Commands/RebuildVendeurPotentielsCommand.php` (relevé A) ;
  `git grep -n -E "has_active_listing|has_official_listing" -- app resources/js | grep -v -E "RebuildVendeurPotentielsCommand|migrations" | cut -c1-150`
  ```
  MAX(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS any_active,   MAX(CASE WHEN is_active = 1 AND source IN ('jal', 'greffe') THEN 1 ELSE 0 END) AS any_official   FROM listings WHERE siren IS NOT NULL GROUP BY siren
  CarteController.php:955 'has_listing' · VendeurRepository.php:212 where('has_active_listing', 1) · :269 · :999 SUM(has_official_listing = 1) AS avec_annonce
  Vendeurs.tsx:498 {row.has_active_listing && ( · ModuleEntreprisesActives/Detail.tsx:185 (R11)
  ```
- R11 — `CompanyRepository::getPlatformPresence()` (sans cache) : `presence.has_active_listing` de
  la fiche Entreprises actives (« Une annonce de cession active la mentionne »).
  `sed -n '792,798p' app/Repository/CompanyRepository.php`
  ```
  $hasListing = DB::table('listings') ->where('siren', $siren) ->where('is_active', true) ->exists();
  ```
- R12 — `getCarteMaxDates()` (cache `carte.freshness_vendeur.v2`, 5400 s, réchauffé toutes les
  30 minutes par `carte:warm`) : date de la dernière annonce active sous le filtre « Fraîcheur » de
  la carte d'accueil.
  `sed -n '1392,1398p' app/Repository/VendeurRepository.php` ; `sed -n '10,18p;28,45p' app/Console/Commands/WarmCarteCommand.php` (extraits)
  ```
  return Cache::remember(CacheKeys::CARTE_FRESHNESS_VENDEUR, CacheKeys::CARTE_TTL, fn () => [ … 'annonces' => DB::table('listings')->where('is_active', true)->max('date_publication') ?: null, ]);
  * La couche annonces (~9 ms) n'est pas réchauffée, son cold path est négligeable.
  Cache::forget(CacheKeys::CARTE_FRESHNESS_VENDEUR);   …   $vendeur->getCarteMaxDates();
  ```
- R13 — Page Admin (cache `admin.status.aggregates`, 600 s, toutes les 4 min) : comptes `listings`
  (toutes les lignes, actives ou non), `listings_resolved` et `vendeur_listing_detected` (SIREN
  distincts d'annonces actives, toutes sources) ; tuiles « Annonces légales (JAL + RSS) » (Greffe
  absent du libellé), « Annonces avec SIREN résolu », ligne « Annonce cession officielle » de la
  couverture du module Vendeur, rapportée au nombre de scores vendeur ; la liste des tâches nomme le
  scrape, la résolution et le nettoyage, pas le géocodage, et décrit le scrape « JAL : SIREN direct
  ~81% ».
  `sed -n '19p;26p;150,166p;196,206p;249p;440,448p' app/Services/AdminStatusService.php | cut -c1-170` (extrait) ;
  `grep -c -E "ma:watch-rss|listings:geocode|vendeur:rebuild" app/Services/AdminStatusService.php` ;
  `grep -n -E "ma:watch-rss|listings:geocode|vendeur:rebuild" app/Services/AdminStatusService.php | cut -c1-140` ;
  `sed -n 444p app/Services/AdminStatusService.php | grep -o -E "'description' => '[^']*'"`
  ```
  UNION ALL SELECT 'listings', COUNT(*) FROM listings · 'listings_resolved' … WHERE siren IS NOT NULL · 'vendeur_listing_detected', COUNT(DISTINCT l.siren) FROM listings l WHERE l.is_active = 1 AND l.siren IS NOT NULL
  ['table' => 'listings', 'label' => 'Annonces légales (JAL + RSS)', …] · ['table' => 'listings', 'label' => 'Annonces avec SIREN résolu', …]
  ['label' => 'Annonce cession officielle',   'value' => $nbVendeurListings,  'total' => max(1, $nbVendeurScores), 'color' => 'purple'],
  'Annonces légales — scrape' 07h · 'Annonces légales — SIREN' 08h · 'Annonces légales — cleanup' dim. 09h
  1
  439:            ['name' => 'Presse M&A', …   (aucune ligne listings:geocode)
  'description' => 'JAL annonces-legales.fr + Greffes lelegaliste.fr + Transentreprise RSS → table listings. JAL : SIREN direct ~81%. Greffe : SIREN cédant direct ~97% (mesuré 2026-05-25 : 149 annonces, 145 SIREN). ⚠️ CGU Transentreprise : usage personnel uniquement.'
  ```
- R14 — Lectures des écrivains : `getUnresolved()`, `getActiveUrls()`, sélection de
  `listings:geocode`, tests d'existence des scrapers, relecture du SIREN écrit par
  `listings:resolve-sirens` (l. 84).
- Tests : `ScorersGoldenTest` (critère R9), `VendeurScoresHorsScorerTest` (W6) ;
  `CriteresVocabulaireTest` lit la liste des sources dans `ScrapeListingsCommand`, pas la table.
  Aucune date de calcul (`geocoded_at`, `siren_resolved_at`) n'est lue par le front ni par les
  contrôleurs ; aucune valorisation ne lit la table.
  (sortie `git grep` de R3, `CriteresVocabulaireTest.php:230, 234`) ;
  `git grep -n -E "geocoded_at|siren_resolved_at|claude_processed|fetched_at" -- resources/js app/Http app/Repository/VendeurRepository.php` (vide) ;
  `git grep -n -E "ma_news|MaNews|listings" -- app/Services/Scoring app/Services/Valuation app/Http/Controllers/OpportunitiesController.php`
  ```
  app/Services/Scoring/Criteria/Vendeur/ListingDetectedCriterion.php:8, 10, 51   (aucune ligne Valuation)
  ```

## Q5 — Fraîcheur

- Crons : W1 07:00, W6 08:00, W5 08:30 Paris chaque jour, W4 le dimanche à 09:00 (en UTC, une heure
  de moins depuis le 2026-10-25). Une annonce JAL ou Greffe n'est jamais relue après sa création
  (W1) : son `updated_at` ne dit pas qu'elle est encore publiée ; une annonce Transentreprise l'est
  chaque jour où elle est dans le flux, SIREN compris (W3). Rien ne marque une tentative de
  résolution ou de géocodage ratée : la même sélection revient (W5, W6) ; le nettoyage ne voit que
  les 500 premières annonces actives du plan (W4).
- Valeurs calculées jamais recalculées : coordonnées (`whereNull`, `--force` non planifié, alors
  que W1 réécrit la commune des annonces Transentreprise) et SIREN des annonces JAL et Greffe
  (`whereNull('siren')`, aucune passe complète) ; aucune date de calcul n'est affichée (Q4) : la
  règle de `CLAUDE.md` (« planifier aussi une passe `--force`, ou dater le résultat à l'écran »)
  n'est tenue ni pour `listings:geocode` ni pour `listings:resolve-sirens`.
  `grep -n -E "whereNull|planifier aussi une passe" CLAUDE.md`
  ```
  - Un calcul périodique qui ne sélectionne que les lignes sans résultat (`doesntHave`, `whereNull`)
    ne recalcule jamais une ligne existante : planifier aussi une passe `--force`, ou dater le résultat
  ```
- Caches : R2, R3, R5 (3600 s), R7 (1800 s), aucun réchauffé ni vidé au passage des crons ; R6
  (93600 s, réchauffé seulement par une reconstruction réussie, aucune en prod depuis le
  2026-09-03) ; R12 (5400 s, `carte:warm` toutes les 30 min) ; R13 (600 s, toutes les 4 min).
  `deploy.sh` vide tout le cache (étape 7, `optimize:clear`) puis lance les commandes `*:warm`
  (étape 7c ; fichier lu avec l'outil Read), dont aucune ne réchauffe R2, R3, R5 ni R7. En prod, le
  2026-10-25 de 10:32 à 10:36 UTC, aucune clé `vendeur.*` n'était en cache ; la forme
  `carte.freshness` (2 lignes : les deux seules clés de cette forme dans le code, dont
  `carte.freshness_vendeur.v2`, déduit) et `admin.status.aggregates` portaient des données de la
  table.
  `git grep -l 'class Warm' -- app/Console/Commands` ; `git grep -n -F 'carte.freshness' -- app config` ;
  `cat $X` (extrait) ; `deploy.sh`, lu avec l'outil Read (l. 143 et 180 ; une commande shell qui cite ce fichier est refusée)
  ```
  WarmAdminStatusCommand.php · WarmAnalyseSectorielleCommand.php · WarmAnalyticsCommand.php · WarmCarteCommand.php · WarmDashboardCommand.php · WarmMarcheCommand.php
  app/Support/CacheKeys.php:56:    const CARTE_FRESHNESS_REPRISES = 'carte.freshness_reprises.v1'; …
  app/Support/CacheKeys.php:58:    const CARTE_FRESHNESS_VENDEUR = 'carte.freshness_vendeur.v2';  // MAX(dernier_signal) + MAX(date_publication) — <1 ms
  laravel-cache-admin.status	1	1123	0 · laravel-cache-carte.freshness	2	90	0   (aucune forme laravel-cache-vendeur)
  143: docker exec laravel-inertia-app-prod php artisan optimize:clear   180: WARMS=$(printf '%s\n' "$COMMANDES" | awk '{print $1}' | grep -E ':warm(-|$)' || true)
  ```
- Passages de dev et de la copie (dev, 15:46) ; le planificateur de dev a été arrêté du 2026-10-23
  après 06:30 au 2026-10-24 à 09:18 UTC, et il a sauté la minute de 07:30 UTC (08:30 Paris) le
  2026-10-25 : d'où l'absence de `listings:geocode` ce jour-là (aucune fin inscrite, aucune ligne de
  journal).
  `echo "SELECT command, ran_at < '2026-08-17 15:00:00' copie_de_prod, status, COUNT(*), COUNT(DISTINCT DATE(ran_at)) jours, MIN(ran_at), MAX(ran_at) FROM cron_runs WHERE command REGEXP '^(listings:|ma:|vendeur:rebuild)' GROUP BY 1, 2, 3 ORDER BY 1, 2 DESC, 3;" | $DB` ;
  `docker compose logs scheduler --since 2026-10-25T07:20:00Z --until 2026-10-25T07:40:00Z --timestamps 2>&1 | grep -o -E '2026-10-25T07:[0-9]{2}' | sort | uniq -c` ;
  `echo "SELECT DISTINCT DATE(ran_at) FROM cron_runs WHERE command = 'listings:scrape' AND ran_at >= '2026-08-17 15:00:00' ORDER BY 1;" | $DB` (15:48)
  ```
  listings:cleanup	1	success	11	11	2026-06-07 07:05:58	2026-08-16 07:06:39 · 0	success	3	3	2026-08-23 07:06:31	2026-10-25 08:06:27
  listings:geocode	1	success	70	70	2026-06-09 06:30:20	2026-08-17 06:38:40 · 0	success	12	12	2026-08-18 06:31:00	2026-10-23 06:30:34
  listings:resolve-sirens	1	success	76	76	2026-06-03 06:03:16	2026-08-17 06:10:28 · 0	success	13	13	2026-08-18 06:02:50	2026-10-25 07:03:22
  listings:scrape	1	failed	4	4	2026-06-03 05:05:13	2026-06-06 05:03:15 · 1	success	72	72	2026-06-07 05:16:22	2026-08-17 05:05:19
  listings:scrape	0	success	13	13	2026-08-18 05:04:18	2026-10-25 06:05:32
  07:20 … 07:29, 07:31 … 07:34, 07:36 … 07:39   (pas de 07:30 ni de 07:35)
  2026-08-18 … 2026-08-23 · 2026-10-04 · 10-09 · 10-10 · 10-20 · 10-21 · 10-23 · 10-25
  ```
- Rien n'a écrit la table pendant la mesure regroupée de dev (15:55:14 à 15:55:20 UTC) : seules des
  tâches de cache ont tourné depuis 15:00 UTC, et `bodacc:reenrich-cession-naf`, fini à 15:10:56,
  n'écrit pas `listings`.
  `docker compose logs scheduler --since 2026-10-25T14:58:00Z --until 2026-10-25T15:58:00Z --timestamps 2>&1 | grep -E 'Running \[' | cut -c1-160` ;
  `echo "SELECT command, status, ran_at FROM cron_runs WHERE ran_at >= '2026-10-25 13:00:00' AND command NOT IN ('admin:warm-status', 'dashboard:warm', 'analytics:warm', 'carte:warm') ORDER BY ran_at;" | $DB`
  ```
  15:00:00 Running ['artisan' bodacc:reenrich-cession-naf --limit=3000 --delay=4500] · puis admin:warm-status, dashboard:warm, analytics:warm, carte:warm seulement
  enrich:legifrance	success	2026-10-25 13:00:07 · bodacc:reenrich-cession-naf	success	2026-10-25 15:10:56
  ```

## Q6 — Historique

- Tous les écrivains existent depuis le 2026-05-24 ou le 2026-05-25 (première ligne de prod le
  2026-05-26 à 21:28:34) ; ensuite : `9c5f2a4` (2026-05-26, options JSON du détail des scores de
  W6), `e6893f9` (2026-06-06 à 15:00 UTC, code de sortie du scrape), `a250976` et `f406cba`
  (2026-06-07 : colonnes et commande de géocodage, puis sélection « latitude ou longitude nulle »
  et erreurs rattrapées), `7d3426f` (2026-08-14, commentaires seuls). Règles stables depuis la
  création : sélections sans `ORDER BY`, JAL avec `dissolution-amiable` (`cf2f060`), motif
  `dissolution` du Greffe (`c7d50e7`), seuil de 70. Aucune annonce n'avait de coordonnées avant le
  premier géocodage de prod, le 2026-06-08 à 07:34:26 (`geocoded_at`, Q7).
  `for f in …; do echo "$(basename $f .php): $(git log --diff-filter=A …) | après le 2026-05-26 : $(git log --since=2026-05-26T21:00:00 …)"; done` (relevé A) ;
  `git show 7d3426f -- (écrivains) | grep -E '^[-+]' | grep -v -E '^(\+\+\+|---)' | grep -v -E '^[-+]\s*(\*|//|/\*\*|\*/|$)'` (vide, relevés A et B) ;
  `git show cf2f060:app/Services/JalScraperService.php | grep -n -A4 'private const TYPES'` ;
  `git log --format='%h %ad' --date=short -S"=> 'dissolution'," -- app/Services/GreffeScraperService.php` (relevé A)
  ```
  RssWatcherService: 11de4dd 2026-05-24 | après le 2026-05-26 :
  JalScraperService: cf2f060 2026-05-24 | après : 7d3426f · GreffeScraperService: c7d50e7 2026-05-25 | après : 7d3426f · ListingRepository: cf2f060 | après : 7d3426f
  ScrapeListingsCommand: 11de4dd | après : 7d3426f e6893f9 · ResolveListingSirensCommand: cf2f060 | après : 7d3426f 9c5f2a4 · GeocodeListingsCommand: a250976 | f406cba a250976 · CleanupListingsCommand: cf2f060 |
  30:    private const TYPES = [   31-        'cession-de-fonds-de-commerce',   32-        'dissolution-amiable',
  c7d50e7 2026-05-25
  ```
- Les 4 échecs du scrape de la copie (2026-06-03 au 2026-06-06) tombent avant `e6893f9`
  (2026-06-06 à 17:00:35 Paris) : jusque-là, toute erreur, même d'une seule annonce, passait la
  commande en échec ; depuis, elle n'échoue que si aucune annonce n'est insérée ni mise à jour et
  qu'une erreur survient. Premier succès le 2026-06-07 à 05:16:22. Les erreurs elles-mêmes sont
  inconnues (journal de prod de juin non lu).
  `git show e6893f9 --format='%h %ad %s' --date=iso -- app/Console/Commands/ScrapeListingsCommand.php | grep -E '^e6893f9|^[-+].*(FAILURE|producedWork|SUCCESS)'` ;
  `sed -n '80,95p' app/Console/Commands/ScrapeListingsCommand.php` (extrait)
  ```
  e6893f9 2026-06-06 17:00:35 +0200 feat: ajout de donne manquante sur la page daccueil et reactivation des requete api annuaire et inpi
  -        return $totals['errors'] > 0 ? Command::FAILURE : Command::SUCCESS;
  +        $producedWork = ($totals['inserted'] + $totals['updated']) > 0;
  +        if (! $producedWork && $totals['errors'] > 0) {
  ```

## Q7 — Mesures de prod

- Prod, relevé du 2026-10-20 : 2553 annonces, 2.05 Mo ; renseignés : `siren` 406 (15.9 %),
  `latitude` 508 (19.9 %), `commune` 564 (22.1 %), `departement` 2419, `secteur_raw` et `region` 2048,
  `prix_demande` 542, `motif_cession` 895, `ca_min` et `ca_max` 167 ; `is_active` 2553 parce que
  `NOT NULL` (le nombre d'actives n'est pas connu) ; publications du 2025-07-12 au 2026-10-20 ;
  créations du 2026-05-26 21:28:34 au 2026-10-20 05:06:57 ; SIREN écrits jusqu'au 2026-10-20 à
  05:06:57, au scrape ; géocodages du 2026-06-08 07:34:26 au 2026-10-19 06:31:32. Règle 8 : les
  quatre crons tournent avant 07:00 UTC, la mesure à 08:08-08:16 UTC (supposé : le géocodage, 300
  annonces au plus, avait fini).
  `grep -P '^listings\t' $R | grep -o -E '"(lignes|taille_mo|external_id|secteur_raw|commune|departement|region|ca_min|ca_max|prix_demande|motif_cession|siren|latitude|is_active)":[0-9.]+' | tr '\n' ' '` (relevé A) ;
  `grep -P '^listings\t' $R | grep -o -E '"dates":.*'` (relevé A)
  ```
  "lignes":2553 "taille_mo":2.05 "external_id":2553 "secteur_raw":2048 "commune":564 "departement":2419 "region":2048 "ca_min":167 "ca_max":167 "prix_demande":542 "motif_cession":895 "siren":406 "latitude":508 "is_active":2553
  "dates":{"date_publication":["2025-07-12","2026-10-20"],"siren_resolved_at":["2026-05-26 21:29:40","2026-10-20 05:06:57"],"geocoded_at":["2026-06-08 07:34:26","2026-10-19 06:31:32"],"scraped_at":["2026-05-26 21:28:34","2026-10-20 05:06:57"],"created_at":["2026-05-26 21:28:34","2026-10-20 05:06:57"],…}
  ```
- Prod : `listings:resolve-sirens` 35 succès du 2026-09-20 au 2026-10-24 (M12b) ; 31 entreprises
  portent des colonnes `listing_*`, toutes copiées d'une annonce active (LI1).
  `sed -n 132p $Q` ; `sed -n '15,16p' $E`
  ```
  M12b	listings:resolve-sirens	success	35	2026-09-20 06:26:08	2026-10-24 06:03:01
  mesure	avec_annonce	siren_dans_listings	memes_valeurs_hors_date	annonce_active	premiere_detection	derniere_detection
  LI1	31	31	31	31	2026-05-26 21:30:24	2026-10-23 05:02:12
  ```
- Dev, mesure AN5 (15:55) : 2107 annonces, 1838 actives, 457 à SIREN (21.7 %), 503 géocodées.
  Greffe 224 (toutes actives, 216 à SIREN, toutes à confiance 100), JAL 293 (toutes actives, 233 à
  SIREN, dont 55 sous 100), Transentreprise 1590 (1321 actives, 8 à SIREN, 45 avec commune). 269
  annonces inactives, toutes Transentreprise : aucune JAL ni Greffe n'a jamais été désactivée.
  ```
  AN5	greffe	avant	192	192	185	185	0	7	192	191	1	192	0	0	NULL	2	192	NULL	2026-05-26 21:31:43	2026-08-12 05:04:05
  AN5	greffe	apres	32	32	31	31	0	1	32	31	1	32	0	0	NULL	0	3	NULL	2026-08-18 05:01:41	2026-10-23 05:02:42
  AN5	jal	avant	211	211	160	137	23	51	211	175	36	5	0	0	NULL	3	206	NULL	2026-05-26 21:29:40	2026-08-15 05:02:04
  AN5	jal	apres	82	82	73	41	32	9	82	64	18	3	0	0	NULL	2	3	NULL	2026-08-18 05:00:17	2026-10-25 06:01:11
  AN5	transentreprise	avant	1257	988	6	0	6	984	35	34	1	396	1257	107	107	0	987	741	2026-05-26 21:28:34	2026-08-16 05:00:00
  AN5	transentreprise	apres	333	333	2	0	2	331	10	8	2	112	333	21	21	1	52	NULL	2026-08-18 05:00:00	2026-10-25 06:00:36
  ```
  (colonnes : source, création avant ou après le 2026-08-17 15:00, lignes, actives, avec SIREN,
  confiance 100, sous 100, actives sans SIREN, avec commune, géocodées, actives à géocoder, avec
  motif, avec secteur, avec CA, CA min = max, prix à 1 €, actives non revues depuis 30 jours, plus
  grand id inactif, première et dernière création)
- Copie et prod comparées. La copie compte 1660 annonces (Greffe 192, JAL 211, Transentreprise
  1257) et 351 SIREN aujourd'hui, dont 9 datés d'après la restauration (6 JAL, 3 Transentreprise) :
  342 SIREN à la restauration, à 3 près au plus (une date Transentreprise peut être une résolution
  refaite, W3). La prod gagne donc 893 annonces et 64 SIREN du 2026-08-17 au 2026-10-20 ; la dev,
  447 annonces et 115 SIREN sur ses 13 passages (déduit, sous l'hypothèse de la copie identique).
  Composition de prod supposée d'après `region`, que seul Transentreprise écrit : environ 2048
  Transentreprise et 505 JAL et Greffe, d'où environ 102 JAL et Greffe de plus depuis la copie
  (AN5 la mesurera). (Corrigé par la prod, le 2026-10-25 : 2653 annonces, 2135 Transentreprise
  dont 878 créées après la copie, 293 JAL dont 82, 225 Greffe dont 33 ; section « Mesures de
  production du 2026-10-25 ».)
  `echo "SELECT source, SUM(siren_resolved_at >= '2026-08-17 15:00:00') siren_dates_apres, SUM(geocoded_at >= '2026-08-17 15:00:00') geocodees_apres FROM listings WHERE created_at < '2026-08-17 15:00:00' GROUP BY source; …" | $DB` (18:46) ; AN5 (colonne `avec_secteur`)
  ```
  greffe	0	23 · jal	6	52 · transentreprise	3	16
  avec_secteur : greffe 0 · jal 0 · transentreprise 1257 + 333 = 1590   (Transentreprise seul écrit secteur_raw et region)
  ```

## Q8 — Fiabilité

- (1) SIREN de l'acquéreur pris pour celui du cédant. Une cession BODACC (`bodacc_scan`,
  `type_annonce = 'cession_fonds'`) porte en `siren` l'acquéreur (preuves `bodacc_scan.md`, Q8-5) et
  le cédant seulement dans son JSON (`listeprecedentproprietaire`). Pour chaque annonce à SIREN, on
  cherche les cessions publiées de 30 jours avant à 180 jours après l'annonce. Dev : sur 457
  annonces à SIREN, 74 ont un SIREN qui n'y apparaît qu'en acquéreur, 9 en acquéreur et en cédant,
  234 en cédant seul, 140 sans cession proche ; JAL résolus par le nom (confiance 70) : 37 sur 55 ;
  JAL à 100 : 27 sur 178 ; Greffe : 10 sur 216. Copie : JAL 37 sur 160, Greffe 9 sur 185. Sur les 73
  SIREN distincts d'annonces actives en acquéreur seul : 3 ont un score vendeur, 2 avec le bonus de
  20 points du critère, 3 sont marqués « annonce officielle » dans `vendeur_potentiels`, aucun n'est
  dans `companies`. Cause : le nom de la liste JAL, qui sert à la recherche, est souvent celui de
  l'acquéreur, qui publie l'avis (déduit : 37 des 55 recherches par ce nom trouvent un acquéreur) ;
  pour le texte, le premier « sous le numéro » ou le premier SIREN peut être celui de l'acquéreur,
  contre la règle écrite du scraper Greffe (supposé, textes non conservés).
  Mesures AN9a et AN9b sur dev (15:55 ; mêmes chiffres qu'à 15:41) :
  ```
  AN9a	avant	greffe	100	185	125	9	5	46	185 · avant	jal	70	23	0	18	0	5	23 · avant	jal	100	137	79	19	4	35	137
  AN9a	avant	transentreprise	70	5	0	0	0	5	3 · avant	transentreprise	90	1	0	0	0	1	1
  AN9a	apres	greffe	100	31	13	1	0	17	31 · apres	jal	70	32	3	19	0	10	32 · apres	jal	100	41	14	8	0	19	41 · apres	transentreprise	70	2	0	0	0	2	2
  AN9b	73	3	2	0	3	0	0
  ```
  (colonnes d'AN9a : création avant ou après le 2026-08-17, source, confiance, annonces, cédant
  seul, acquéreur seul, les deux, sans cession proche, actives ; d'AN9b : SIREN actifs en acquéreur
  seul, avec score vendeur, bonus 20, bonus 10, annonce officielle chez les vendeurs, marqués dans
  `companies`, présents dans `companies`)
  Coût : la requête du relevé B, jointe par `OR` sur une table dérivée sans index, a duré 1 min 51 s
  (dev, 10:50:31 à 10:52:22) ; la lecture seule du JSON des 61474 cessions publiées depuis le
  2025-06-01 prend 17 s à froid (15:33:20 à 15:33:37) ; sans `DISTINCT`, le plan fond la table du
  cédant dans la boucle et relit toutes les cessions pour chaque annonce (189 millions de lignes
  estimées : arrêt au délai de 5 min, 15:34) ; avec `DISTINCT`, la table du cédant est lue une fois
  puis jointe par hachage, et l'acquéreur passe par l'index `siren` : 6 s (15:41:16 à 15:41:22),
  mêmes chiffres que B.
  `echo "EXPLAIN FORMAT=TREE WITH ced AS (SELECT y.ced, y.dp FROM (…) y), m AS (… LEFT JOIN ced c …) …" | $DB | sed -n '2p' | grep -o -E '\-> [^\\]*' | head -30` (sans puis avec `DISTINCT`)
  ```
  sans : -> Nested loop left join  (cost=52.6e+6 rows=189e+6) · -> Filter: ((replace(if(json_valid(…)) = l.siren) …) · -> Index lookup on bodacc_scan using bodacc_scan_type_cession_idx (type_annonce='cession_fonds')  (cost=73759 rows=414266)
  avec : -> Left hash join (<hash>(c.ced)=<hash>(l.siren)) … · -> Materialize CTE ced  (cost=139385..139385 rows=207133) · -> Index lookup on b using bodacc_scan_2025_siren_index (siren=l.siren)
  ```
- (2) SIREN Transentreprise trouvés par le secteur : 8 annonces Transentreprise à SIREN sur 1590 (7 à
  la confiance minimale de 70, dont 6 sans commune, 1 à 90) ; pour 6 des 7 à 70, la raison sociale
  SIRENE du SIREN est égale au secteur de l'annonce, à la casse près ; aucune n'a de ligne
  `companies` ni de cession BODACC proche. Cause : W3 cherche `secteur_raw` comme un nom ; un nom
  identique et une entreprise active suffisent (60 + 10). Supposé faux pour les 8 (une société nommée
  comme le secteur n'est pas l'entreprise à vendre). Mesure AN10 sur dev :
  ```
  AN10	transentreprise	70	7	5	6	6	3	0	7 · transentreprise	90	1	1	1	0	0	0	1
  ```
  (colonnes : source, confiance, annonces, actives, dans SIRENE, nom SIRENE égal au secteur, égal au
  titre, dans `companies`, résolues plus d'une heure après la création)
- (3) Confiance 100 ne veut pas dire « SIREN lu dans le texte » : le résolveur donne 100 à un nom et
  une commune identiques et une entreprise active (W3) ; en dev, 10 annonces JAL et 1 Greffe à
  confiance 100 ont reçu leur SIREN plus d'une heure après leur création, donc par le résolveur (une
  annonce JAL ou Greffe n'est jamais relue, W1). Le critère (« SIREN extrait du texte légal
  (confiance 100%) ») et l'Admin (« JAL : SIREN direct ~81% ») le présentent comme extrait (Q4, R9 et
  R13). Mesure AN10 sur dev :
  ```
  AN10	greffe	100	216	216	189	NULL	138	16	1 · jal	70	55	55	47	NULL	47	1	21 · jal	100	178	178	168	NULL	25	7	10
  ```
- (4) Motif « dissolution » sur toutes les annonces Greffe : 224 sur 224 en dev (192 de la copie,
  32 de la dev). Cause : `extractMotif()` cherche ses mots dans tout le texte de la page, que le site
  mêle de texte de navigation (commentaire du scraper), et `dissolution` est l'un d'eux ; supposé :
  le mot est dans la navigation du site (page non relue ; aucun autre motif n'apparaît). Le motif
  `départ` répond aussi à « département » (`str_contains`, JAL et Transentreprise) : JAL 8,
  Transentreprise 63, faux en partie (supposé, textes non conservés).
  Mesure AN6 sur dev ; `echo "SELECT source, created_at < '2026-08-17 15:00:00' copie, motif_cession, COUNT(*) FROM listings GROUP BY source, copie, motif_cession ORDER BY source, copie DESC, COUNT(*) DESC;" | $DB` (15:44) ;
  `grep -n -E "'départ'|'depart'|str_contains" app/Services/RssWatcherService.php`
  ```
  310:            'départ'         => 'départ',   311:            'depart'         => 'départ',   322:            if (str_contains($lower, $keyword)) {
  AN6	greffe	dissolution	224 · jal	NULL	285 · jal	départ	8 · transentreprise	NULL	1082 · retraite	426 · départ	63 · nouveau projet	9 · raisons de santé	6 · mutation	3 · raisons familiales	1
  greffe	1	dissolution	192 · greffe	0	dissolution	32 · jal	1	départ	5 · jal	0	départ	3 · transentreprise	1	départ	49 · transentreprise	0	départ	14
  ```
- (5) Annonces retirées mal détectées : `listings:cleanup` ne lit que 500 annonces actives, celles du
  plan (dev : parcours de la table, ids 71 à 769) ; les 1338 autres actives (72.8 %), dont 217 JAL ou
  Greffe, ne sont jamais contrôlées tant que les premières restent actives. JAL et Greffe, jamais
  désactivées, y occupent 300 places. Seul un 404 direct retire (W4). Désactivations : 20 dans la
  copie (ids 514 au plus, pour des ids allant jusqu'à 1660), 230 en dev le 2026-10-04 (ids 1 à 521),
  18 le 2026-10-25 (ids 543 à 741). De plus, 1039 annonces Transentreprise actives n'ont été vues à
  aucun des 7 passages de dev depuis le 2026-10-04 (le flux en porte 108 ce jour) : sortir du flux
  ne prouve pas le retrait (supposé : flux des quelque 100 dernières offres), mais ces annonces
  restent actives sans contrôle.
  Mesures AN7a, AN7b, AN7e sur dev ; `echo "SELECT DATE(updated_at) jour, COUNT(*) desactivees, MIN(id), MAX(id) FROM listings WHERE is_active = 0 GROUP BY jour ORDER BY jour; SELECT SUM(updated_at < '2026-08-17 15:00:00') desactivees_dans_la_copie, MAX(IF(updated_at < '2026-08-17 15:00:00', id, NULL)) plus_grand_id_copie, (SELECT MAX(id) FROM listings WHERE created_at < '2026-08-17 15:00:00') plus_grand_id_de_la_copie FROM listings WHERE is_active = 0; …" | $DB` (15:43) ;
  `echo "SELECT SUM(is_active = 1) actives, SUM(is_active = 1 AND updated_at >= '2026-10-25 05:00:00') vues_au_scrape_du_jour, SUM(is_active = 1 AND updated_at < '2026-09-25') non_revues_depuis_le_2026_09_25, SUM(is_active = 1 AND updated_at < '2026-10-04') non_revues_aux_7_passages_d_octobre, … FROM listings WHERE source = 'transentreprise'; …" | $DB` (15:48)
  ```
  AN7a	500	71	769	136	164	200
  AN7b	1838	1338	217	741
  AN7e : 1	SIMPLE	listings	NULL	ALL	listings_active_date_idx	NULL	NULL	NULL	1757	100.00	Using where
  2026-05-31 1 · 06-07 1 · 07-05 2 · 07-12 1 · 07-19 2 · 07-26 3 · 08-02 3 · 08-09 5 · 08-16 2 (copie) · 08-23 1 · 2026-10-04	230	1	521 · 2026-10-25	18	543	741
  20	514	1660
  1321	108	1039	1039	953	2026-06-11 05:03:27
  ```
- (6) Résolution différée bloquée sur les mêmes 200 annonces : `listings:resolve-sirens` relit
  chaque jour les 200 annonces actives sans SIREN du plan (dev : ids 80 à 740, dont 174
  Transentreprise, quasi irrésolubles, 20 JAL et 6 Greffe) ; les 1183 autres, dont 42 JAL ou Greffe,
  ne sont tentées qu'une fois, au scrape. Dans la copie, le résolveur (confiance sous 100) n'a rien
  trouvé du 2026-07-05 au 2026-08-17 ; cause supposée : fenêtre figée, et appels du scrape (fin vers
  05:05 UTC) pendant `bodacc:fix-naf`, qui finit à 05:25-05:31 UTC dès le 2026-07-05 et appelle la
  même API (preuves `ma_news.md`, Q8 (3)).
  Mesures AN7c, AN7d, AN7e sur dev ; `echo "SELECT DATE(siren_resolved_at) jour, HOUR(siren_resolved_at) heure_utc, COUNT(*) resolus_sous_100 FROM listings WHERE siren_confidence < 100 GROUP BY jour, heure_utc ORDER BY jour, heure_utc;" | $DB` (15:49)
  ```
  AN7c	200	80	740	20	6	174
  AN7d	1383	1183	42
  AN7e : 1	SIMPLE	listings	NULL	ref	listings_siren_idx,listings_active_date_idx	listings_siren_idx	37	const	1650	100.00	Using index condition; Using where
  2026-06-04 5h 1 · 6h 14 · 06-26 6h 3 · 07-01 5h 1 · 07-03 5h 1 · 07-04 5h 2 · (rien jusqu'à la restauration) · 08-19 5h 1 · 08-21 5h 1 · 10-04 5h 23 · 10-09 5h 2, 6h 5 · 10-10 5h 1, 6h 1 · 10-20 5h 4 · 10-21 5h 1 · 10-25 6h 2
  ```
- (7) Coordonnées : 59 annonces actives à commune sans coordonnées en dev (54 JAL, 2 Greffe, 3
  Transentreprise), retentées chaque jour sans succès (cause inconnue : la BAN ne rend aucun
  résultat) ; 1282 annonces Transentreprise actives sur 1321 n'ont pas de commune (97 %), donc aucun
  point précis : la carte les pose sur la préfecture, décalée (R3). 15 des 503 annonces géocodées
  sont à plus de 250 km de la position moyenne des entreprises géocodées de leur département (13 en
  métropole, 2 annonces JAL d'outre-mer posées en métropole, jusqu'à 9184 km) : repli du géocodage
  sur une commune homonyme d'un autre département (W5, déduit). Sans `--force` planifié, une commune
  réécrite garde ses anciennes coordonnées (W5).
  `echo "SELECT source, SUM(is_active = 1) actives, SUM(is_active = 1 AND commune IS NOT NULL AND commune <> '') actives_avec_commune, SUM(is_active = 1 AND commune IS NOT NULL AND commune <> '' AND (latitude IS NULL OR longitude IS NULL)) a_geocoder, SUM(is_active = 1 AND (commune IS NULL OR commune = '')) actives_sans_commune, SUM(latitude IS NOT NULL) geocodees FROM listings GROUP BY source WITH ROLLUP; …" | $DB` (15:48) ; mesure AN12 sur dev
  ```
  greffe	224	224	2	0	222 · jal	293	293	54	0	239 · transentreprise	1321	39	3	1282	42 · NULL	1838	556	59	1282	503
  AN12	greffe	0	219	0	4	3	729 · greffe	1	3	0	0	0	37
  AN12	jal	0	237	0	7	7	455 · jal	1	2	0	2	2	9184
  AN12	transentreprise	NULL	1	1	NULL	NULL	NULL · transentreprise	0	41	0	5	3	6404
  ```
  (colonnes d'AN12 : source, outre-mer, géocodées, sans référence, à plus de 150 km, à plus de
  250 km, distance maximale en km ; une annonce Transentreprise géocodée n'a pas de département)
- (8) Activité du fonds jamais lue sur le Greffe : `secteur_raw` vide sur les 224 annonces Greffe
  (dev) alors que W1 l'écrit depuis `extractActivite()` ; aucun autre écrivain ne l'efface (Q3).
  Cause inconnue : les quatre motifs d'extraction ne trouvent rien (page source non relue). Prod :
  `secteur_raw` = `region` = 2048 (Q7), donc 0 sur le Greffe (supposé).
- (9) Dissolutions JAL mêlées aux cessions : le scraper lit aussi `dissolution-amiable` (Q3), rangé
  comme une annonce de cession, sans moyen de les distinguer en base. Indice : 6 des 233 annonces
  JAL à SIREN ont une modification BODACC citant une dissolution de 60 jours avant à 120 jours après
  l'annonce (les modifications sont incomplètes dans `bodacc_scan`, défaut (2) de sa fiche) : part
  inconnue. En dev, la liste `dissolution-amiable` n'a pu être lue à aucun des 7 passages journalisés
  depuis le 2026-10-04 ; part de prod inconnue (journal de prod).
  `echo "SELECT l.source, COUNT(*) annonces_a_siren, SUM(EXISTS (SELECT 1 FROM bodacc_scan m WHERE m.siren = l.siren AND m.type_annonce = 'modification' AND m.date_publication BETWEEN l.date_publication - INTERVAL 60 DAY AND l.date_publication + INTERVAL 120 DAY AND LOWER(m.bodacc_raw) LIKE '%dissolution%')) modif_dissolution, … FROM listings l WHERE l.siren IS NOT NULL AND l.source IN ('jal', 'greffe') GROUP BY l.source;" | $DB` (15:44) ;
  `grep -E 'local\.WARNING: JalScraperService: impossible de fetcher dissolution-amiable' $L | cut -c1-21 | tr '\n' ' '`
  ```
  jal	233	6 · greffe	216	5
  [2026-10-04 05:02:06] [2026-10-09 05:02:24] [2026-10-10 05:02:16] [2026-10-20 05:02:53] [2026-10-21 05:02:58] [2026-10-23 05:02:37] [2026-10-25 06:02:42]
  ```
- (10) Comptes qui ne se recoupent pas (dev, AN13) : tuile « En vente officiellement » 455 (lignes,
  dont 6 Transentreprise, libellées « vendeurs avec annonce JAL ou Greffe résolue »), case « Annonces
  officielles (437) » et Admin 437 (SIREN distincts de toutes les sources), dont 34 seulement ont un
  score vendeur, alors que l'Admin les rapporte au nombre de scores vendeur ; le filtre où mènent la
  tuile et la case liste 33 vendeurs. 16 SIREN portent plusieurs annonces actives (34 lignes),
  chaque fois de la même source. Causes : lignes comptées au lieu de SIREN (R6), toutes sources pour
  des libellés « officiels » (R6, R7, R13), filtre sur la population de `vendeur_potentiels` (R10),
  figée en prod depuis le 2026-09-03.
  Mesure AN13 sur dev ; `echo "SELECT (SELECT COUNT(*) FROM listings WHERE is_active = 1 AND siren IS NOT NULL AND source = 'transentreprise') dont_transentreprise, …; SELECT COUNT(*) sirens, SUM(nb_sources > 1) multi_sources, SUM(n) lignes FROM (SELECT siren, COUNT(*) n, COUNT(DISTINCT source) nb_sources FROM listings WHERE is_active = 1 AND siren IS NOT NULL GROUP BY siren HAVING COUNT(*) > 1) d;" | $DB` (15:47, 15:48)
  ```
  AN13	1838	455	437	431	33	34	16
  dont_transentreprise 6 · 16	0	34
  ```
- (11) Codes département : aucun code de trois caractères hors outre-mer ; 18 Corse en `2a`/`2b`
  (Transentreprise), ramenés à `20` partout par `listingDeptSql()` sauf dans les cinq premiers
  départements de l'Analyse (R5) et la pastille « Dép. » de la page Annonces, qui lit
  `row.departement` brut (le tableau de la carte lit `dept_canonical`, R1), contre la règle de
  `CLAUDE.md` (codes des clés de `departmentCoordinates.ts`, Corse `20`). Dates : aucune dans le
  futur ; 143 égales au jour de création (53 Greffe, 69 JAL, 21 Transentreprise), dont une partie
  peut venir du repli « date du jour » du Greffe et de Transentreprise (supposé).
  `grep -n -E "Dép\.|departement" resources/js/pages/ModuleVendeur/Annonces.tsx | cut -c1-150` (extrait) ;
  `echo "…; SELECT source, SUM(date_publication > DATE(created_at)) futur, SUM(date_publication = DATE(created_at)) egale_jour_creation, SUM(date_publication IS NULL) nulle, SUM(scraped_at <> created_at) scraped_diff FROM listings GROUP BY source;" | $DB` (15:44)
  ```
  555:                            {row.commune ? row.commune : `Dép. ${row.departement}`}   556: {row.commune && row.departement ? ` (${row.departement})` : ''}
  greffe	0	53	0	0 · jal	0	69	0	0 · transentreprise	0	21	0	0
  ```
- (12) Ventes faites lues comme mises en vente : une annonce JAL ou Greffe publie une vente faite
  (« a cédé … moyennant le prix », publication obligatoire au titre de l'article L141-12 du Code de
  commerce), pas une entreprise à vendre ; le critère la lit comme « confirmation explicite de mise
  en vente » (R9) et la garde active sans limite de date : en dev, 136 annonces Greffe actives ont
  plus de 180 jours, 46 plus d'un an (supposé pour la nature des annonces : exemples des
  commentaires du code, annonces non relues).
  `sed -n 289p app/Services/JalScraperService.php` (relevé A) ; `sed -n 13p app/Services/GreffeScraperService.php` (relevé A) ; mesure AN11 sur dev
  ```
   *    a cédé ... moyennant le prix de 16000 €"
   * Données publiques — publication obligatoire au titre de l'art. L141-12 du Code de commerce.
  AN11	greffe	224	136	46	2025-07-12	2026-10-23	53 · jal	293	81	0	2026-02-09	2026-10-24	69 · transentreprise	1321	0	0	2026-06-05	2026-10-24	0
  ```
- (13) Prix douteux : 8 annonces à 1 € (dev : 2 Greffe, 5 JAL, 1 Transentreprise), cause inconnue
  (cession à l'euro symbolique ou capture partielle du nombre).
  `echo "…; SELECT source, prix_demande, COUNT(*) FROM listings WHERE prix_demande < 5000 GROUP BY source, prix_demande ORDER BY source, prix_demande; …" | $DB` (15:44)
  ```
  greffe 1 2 · greffe 100 1 · greffe 1000 2 · greffe 1500 1 · greffe 2000 2 · greffe 3000 1 · greffe 4000 1
  jal 1 5 · jal 131 1 · jal 3000 1 · transentreprise 1 1
  ```
- (14) Colonnes vides par construction : `region` et `secteur_raw` n'existent que pour
  Transentreprise (Q3), et `region` n'a aucun lecteur ; `ca_min` = `ca_max` sur les 128 annonces
  Transentreprise qui en ont un (mêmes motifs pour les deux) ; `ca_min` du JAL cherché mais jamais
  trouvé en dev, `ca_max` du JAL et les deux du Greffe jamais écrits ; 103 annonces Transentreprise
  sans département ont une adresse qui ne porte qu'une région (supposé, d'après les segments
  d'adresse).
  `echo "…; SELECT source, SUM(secteur_raw IS NOT NULL) secteur, SUM(region IS NOT NULL) region, SUM(ca_min IS NOT NULL) ca_min, SUM(ca_max IS NOT NULL) ca_max, SUM(ca_min = ca_max) ca_egaux, SUM(prix_demande IS NOT NULL) prix, SUM(motif_cession IS NOT NULL) motif, SUM(departement IS NULL) sans_dept FROM listings GROUP BY source; …" | $DB` (15:44) ;
  `git grep -n -E "listings\.region|'region'|\.region\b" -- app/Repository/VendeurRepository.php app/Http/Controllers resources/js/pages/ModuleVendeur resources/js/pages/Carte.tsx resources/js/components/carte` (vide)
  ```
  greffe	0	0	0	0	NULL	221	224	0 · jal	0	0	0	0	NULL	174	8	1 · transentreprise	1590	1590	128	128	128	114	508	103
  ```
- (15) SIREN Transentreprise réécrit à chaque passage du flux (W3) : un SIREN déjà trouvé est
  remplacé par tout autre résultat d'au moins 70, et sa date réécrite ; non mesurable en base
  (l'ancienne valeur n'est pas gardée).
- (16) Commentaire contredit de `SirenResolverService.php:15` (Q3).

## Q9 — Conséquences

- Annonces de cession présentées avec le SIREN, l'effectif, la valorisation et la fiche vendeur de
  l'acquéreur (dev : 74 annonces, Q8 (1)) ou d'une société nommée comme le secteur (8, Q8 (2)), sur
  la page Annonces, le tableau, les points et l'export de la carte, et la fiche vendeur ; la carte
  pose le point à l'adresse de cette entreprise quand elle est géocodée (R3) ; le lien
  `/entreprise/{siren}` du tableau et des popups crée la ligne `companies` de ce SIREN absent, par un
  appel SIRENE (`CLAUDE.md`), pour une entreprise qui n'est pas le cédant ; la page Annonces remplace
  alors le lien vers l'annonce d'origine par la fiche vendeur.
- Score vendeur : bonus de 20 points « Annonce de cession publiée » donné à des acquéreurs (dev : 2),
  de 10 à des sociétés sans rapport (Transentreprise), et à des ventes déjà faites, parfois vieilles
  de plus d'un an, peut-être à des dissolutions (Q8 (1), (2), (9), (12)) ; ces SIREN sont marqués
  « annonce officielle » dans la liste des vendeurs (dev : 3), figée en prod au 2026-09-03 (R10).
- Toutes les annonces Greffe affichent le motif « dissolution » (page Annonces, popups, tableau et
  export de la carte), copié aussi dans `companies.listing_motif` ; des motifs « départ » peuvent
  venir du mot « département » (Q8 (4)).
- Annonces sorties du marché comptées et listées comme actives (tuiles, carte, Annonces, Analyse,
  Admin, case « Annonces officielles », bonus du score, `has_active_listing`) : contrôle limité aux
  500 premières (Q8 (5)).
- Annonces JAL et Greffe sans SIREN au-delà de la fenêtre jamais reliées à un vendeur ni au bonus
  du score (Q8 (6)).
- Points faux de plusieurs centaines à plusieurs milliers de kilomètres (dev : 15), et 97 % des
  annonces Transentreprise posées sur la préfecture (Q8 (7)).
- Chiffres contradictoires d'un écran à l'autre : en dev, 455 « vendeurs » annoncés par la tuile,
  437 à la case et à l'Admin, 33 dans la liste où elles mènent (Q8 (10)).
- Libellés : « Annonces légales (JAL + RSS) » à l'Admin omet Greffe et compte les annonces
  inactives ; la liste des tâches de l'Admin omet `listings:geocode` ; les cinq premiers départements
  de l'Analyse et la pastille « Dép. » de la page Annonces affichent `2a`/`2b` (Q4, Q8 (11)).
- Photo de repli de la carte : pour une annonce sans SIREN, la graine picsum est l'adresse de
  l'annonce, non encodée (ligne 32 d'`AMELIORATIONS.md`, Q4 R3).

## Mesures de prod manquantes

Mesure regroupée du groupe (identifiants AN0 à AN99, SQL gardé dans le fichier de travail de la
fusion, hors dépôt, jusqu'à son versement sous `database/audit/`) ; pour cette table :

- **AN1a, AN1b** — lignes, plus grand id, compteur, date de création : des annonces ont-elles été
  supprimées ou des insertions ont-elles échoué en prod ?
- **AN4a, AN4b** — empreinte des colonnes et index de prod : schéma identique à la dev ?
- **AN5** — par source et par date de création (avant ou après la copie) : actives, SIREN par
  confiance, communes, géocodages, motifs, secteurs, CA, prix à 1 €, annonces actives non revues
  depuis 30 jours, plus grand id inactif : composition réelle de la prod (Q7) et ampleur de Q8 (3),
  (5), (7), (13), (14).
- **AN6** — motifs par source : « dissolution » sur tout le Greffe en prod (Q8 (4)) ?
- **AN7a à AN7e** — ce que lisent réellement le nettoyage et la résolution différée en prod, par
  leurs requêtes exactes, et leurs plans : fenêtres de Q8 (5) et (6) en prod.
- **AN8** — par jour depuis la copie : annonces créées, SIREN trouvés (sous 100 et à 100), fin de
  `bodacc:fix-naf`, du scrape et de la résolution : la résolution chevauche-t-elle `bodacc:fix-naf`
  en prod (Q8 (6)) ?
- **AN9a, AN9b** — SIREN cédant ou acquéreur, et leurs effets sur le score et les vendeurs : Q8 (1)
  en prod.
- **AN10** — SIREN comparés à SIRENE et à `companies`, résolus après la création : Q8 (2), (3) en prod.
- **AN11** — âge des annonces actives par source : Q8 (12) en prod.
- **AN12** — annonces géocodées loin de leur département : Q8 (7) en prod.
- **AN13** — comptes des écrans : Q8 (10) en prod.
- Hors base (règle 9), question à l'utilisateur : lignes du journal de prod du scraper JAL (liste
  `dissolution-amiable` illisible ?) et des exceptions du résolveur (Q8 (6), (9)).

## Mesures de production du 2026-10-25

Requête `database/audit/complement-divers-annonces.sql`, sortie
`database/audit/complement-divers-annonces-prod.txt`, lancée le 2026-10-25 de 19:44:58 à 19:45:33
UTC (20:44 à 20:45 Paris, un dimanche), en lecture seule. Règle 8 : les écrivains de `listings`
tournent de 07:00 à 08:30 Paris et le dimanche à 09:00 (Q5) ; rien n'a écrit la table pendant la
mesure. Colonnes (AN5) : source, avant ou après la copie du 2026-08-17, lignes, actives, avec
SIREN, confiance 100, confiance sous 100, actives sans SIREN, avec commune, géocodées, actives à
géocoder, avec motif, avec secteur, avec CA, CA min égal max, prix à 1 euro, actives non revues.

- Volume et schéma (AN1a, AN1b, AN4a, AN4b) : 2653 lignes, ids 1 à 2653, compteur à 2654, table
  créée le 2026-06-08 07:30:07 UTC ; 24 colonnes et 6 index, égaux à la dev.
- Par source (AN5) : Greffe 192 avant la copie et 33 après, toutes actives, 217 à SIREN ; JAL 211
  et 82, toutes actives, 196 à SIREN, 97 actives sans SIREN ; Transentreprise 1257 et 878, 1854
  actives, 6 à SIREN, 1849 actives sans SIREN (Q7, corrigé).
- Motifs (AN6) : « dissolution » sur les 225 annonces Greffe, comme en dev (Q8 (4)).
- Fenêtres (AN7a à AN7e) : le nettoyage lit les 500 actives de plus petit id (ids 71 à 781) ; 1872
  des 2372 actives ne sont jamais lues, dont 218 JAL et Greffe ; la résolution différée lit 200
  lignes (ids 80 à 754) ; 1754 des 1954 actives sans SIREN jamais retentées (dev : 1338 et 1183).
  Plans : index `listings_active_date_idx` puis `listings_siren_idx` (Q8, prouvé en prod).
- Cédant ou acquéreur (AN9a, AN9b) : 52 annonces JAL et Greffe à SIREN ne portent que le SIREN de
  l'acquéreur d'une cession BODACC proche, 9 les deux ; 51 SIREN d'acquéreurs actifs, dont 4 avec
  un score vendeur à +20 et 3 marqués vendeurs par une annonce officielle (dev : 73 SIREN) (Q8 (1),
  prouvé en prod).
- SIREN comparés (AN10) : Transentreprise, 5 annonces à confiance 70 dont le nom SIRENE est le
  secteur (Q8 (2)) ; JAL à confiance 70, 21 sur 24 résolues plus d'une heure après la création.
- Âge (AN11) : Greffe 136 sur 225 publiées il y a plus de 180 jours, 46 plus d'un an (depuis le
  2025-07-12) ; JAL 81 sur 293 ; Transentreprise aucune.
- Géocodage (AN12) : 15 annonces à plus de 250 km de leur département (Greffe 2, JAL 9 dont 2 en
  outre-mer jusqu'à 9184 km, Transentreprise 4 jusqu'à 6404 km).
- Comptes des écrans (AN13) : 2372 actives ; tuile « En vente officiellement » 418, case et Admin
  400, 395 SIREN JAL et Greffe, mais le filtre vendeurs n'en rend que 25 (dev : 455 et 33) (Q8 (10),
  prouvé en prod).

## Vérifications du 2026-10-26

- Journal de prod (`laravel.log`, depuis le 2026-10-21 à 11:00:41), lu avec l'accord de
  l'utilisateur, en lecture seule : `grep -c "impossible de fetcher dissolution-amiable"` → `5` ;
  `grep -c "SirenResolverService: échec résolution"` → `627`. La liste des dissolutions amiables du
  JAL n'a pas été lue 5 fois en 5 jours, et le résolveur échoue en nombre (Q8 (1), (2)).
- Annuaire des entreprises : « non, mais je le sais » (réponse ambiguë de l'utilisateur, gardée
  telle quelle).

## Mesures de production du 2026-10-26 (relecture)

Requête `database/audit/complement-divers-relecture.sql`, demandée par la relecture neutre, sortie
`database/audit/complement-divers-relecture-prod.txt`, lancée le 2026-10-26 vers 09:38 UTC (10:38
Paris, un lundi), en lecture seule, avec l'accord de l'utilisateur. Règle 8 : hors des écrivains de la table (07:00-08:30 Paris).

- Cinq premiers départements des annonces actives (AN17a) : 75 (104), 33 (70), 06 (65), 17 (54), 73
  (54). Corse brute (AN17b) : `2a` 3 annonces actives, `2b` 15, toutes sans commune : la Corse n'entre
  pas dans les cinq premiers de l'Analyse (latent) ; seule la pastille « Dép. » de la page Annonces
  affiche `2a`/`2b`, pour ces 18 annonces.
- Annuaire des entreprises (AN8b, journaux de `enrich:annuaire`, du 2026-09-26 au 2026-10-25) : du
  2026-09-26 au 2026-10-17, presque aucun succès (0 à 2575 par jour, 0 la plupart des jours) pour
  5279 à 34541 journaux par jour, dont des milliers d'attentes trop longues (`delai_depasse`) et
  d'autres échecs ; à partir du 2026-10-18, des succès (114713 le 2026-10-18, 22233 le 2026-10-21),
  puis le 2026-10-25 de nouveau 0 succès sur 2343. Le résolveur des annonces interroge la même API :
  l'arrêt des SIREN tient d'abord à l'Annuaire injoignable depuis la prod (prouvé pour la passe de
  midi, supposé pour celle du matin), puis au chevauchement avec `bodacc:fix-naf` (supposé).

## Q10 — Aucun chantier

Raccourcis des commandes de ce Q10 : `$P` = `database/audit/complement-divers-annonces-prod.txt` (mesure de prod du 2026-10-25, de 19:44:58 à 19:45:33 UTC) ; `$R` = `database/audit/mesures-prod-2026-10-20.txt` ; `$DB` = la commande `mysql` de la base de dev en lecture seule, comme dans les preuves.

Aucun chantier B1 ne s'impose : la table pèse 2.05 Mo, n'a de clé étrangère ni vers elle ni depuis elle, et ses défauts (R69 à R74, et la panne du résolveur de l'erreur 5) sont ceux de ses écrivains, de ses fenêtres et de ses écrans, pas de sa structure. Preuves : `sed -n 11p $P` → `AN1b listings 2026-06-08 07:30:07 2654 2540 2.05 6` ; `sed -n '15,16p' $P` → `AN3a rcs_changes_2025_import_batch_id_foreign rcs_changes_2025 csv_imports NO ACTION NO ACTION`, seule clé d'une mesure qui cherche `listings` dans les deux sens (`sed -n '69,72p' database/audit/complement-divers-annonces.sql` → `WHERE … (referenced_table_name IN ('csv_imports', 'listings', 'ma_news') OR table_name IN ('csv_imports', 'listings', 'ma_news'))`).

Deux nettoyages de structure seraient possibles ; aucun ne vaut un chantier.

- L'index `listings_source_idx` (`source`) répète le début de l'index unique `uq_listings_source_external` (`source`, `external_id`), qui sert les mêmes recherches par source : options `--source` de `getUnresolved()` et `getActiveUrls()` (`ListingRepository.php:141` et `:154`), tests d'existence des scrapers (`JalScraperService.php:110-112`, `GreffeScraperService.php:113`). Aucune requête ne nomme un index de la table, et celui-ci pèse 80 Ko en dev. Preuves : `sed -n '29,34p' $P` → `listings_active_date_idx 0 is_active,date_publication · listings_dept_date_idx 0 departement,date_publication · listings_siren_idx 0 siren · listings_source_idx 0 source · PRIMARY 1 id · uq_listings_source_external 1 source,external_id` ; `git grep -n -E "listings_source_idx|uq_listings_source_external|listings_active_date_idx|listings_siren_idx|listings_dept_date_idx|USE INDEX|FORCE INDEX" -- app database/migrations routes config` → seulement `database/migrations/2026_05_24_000001_create_listings_table.php:33` à `:37` ; `echo "SELECT index_name, ROUND(stat_value * @@innodb_page_size / 1024) ko FROM mysql.innodb_index_stats WHERE database_name = DATABASE() AND table_name = 'listings' AND stat_name = 'size' ORDER BY index_name;" | $DB` → `PRIMARY 1552 · listings_active_date_idx 64 · listings_dept_date_idx 128 · listings_siren_idx 64 · listings_source_idx 80 · uq_listings_source_external 144`. L'index `listings_dept_date_idx` ne sert pas non plus au filtre par département, qui compare une expression (`listingDeptSql()`, `VendeurRepository.php:1289-1296`, appliquée l. 1811-1813) : supposé inutile, à vérifier par un `EXPLAIN` de chaque lecture avant de le retirer.
- Deux colonnes sans lecteur : `region`, écrite par le seul flux Transentreprise (`RssWatcherService.php:171` ; `null` chez Greffe et JAL, `GreffeScraperService.php:157`, `JalScraperService.php:141`) et relue seulement pour refaire le DTO (`ResolveListingSirensCommand.php:64`), la recherche ne lisant que titre, secteur, commune et département (`ListingRepository.php:86-98`) ; `scraped_at`, écrite à l'insertion (`ListingRepository.php:44`), égale à `created_at` sur toutes les lignes de dev (preuves, Q8 (11), colonne `scraped_diff` à 0) et lue par personne. Les retirer toucherait le DTO (`ScrapedListingDto.php:33`), les trois scrapers, `ResolveListingSirensCommand.php:64` et `ListingRepository.php:44`, pour quelques dizaines de Ko ; aucun test ne les écrit (`ScorersGoldenTest.php:281-287`, `VendeurScoresHorsScorerTest.php:58-70`) et aucun cache ne les porte (lectures de `VendeurRepository.php:1186-1220` et `:1302-1340` sans elles). `siren_resolved_at` et `geocoded_at`, sans lecteur elles aussi, sont à garder : ce sont les dates qu'un écran devrait montrer pour tenir la règle « dater le résultat à l'écran » de `CLAUDE.md` (preuves Q5). Preuve : `git grep -n -E "'region'|->region\b|\.region\b|region:|scraped_at|scrapedAt" -- app resources/js tests database/seeders database/factories routes` → `ResolveListingSirensCommand.php:64 · ScrapedListingDto.php:33 · ListingRepository.php:44 · GreffeScraperService.php:157 · JalScraperService.php:141 · RssWatcherService.php:171`.

Si l'un de ces nettoyages était fait, il se mènerait ainsi. La migration tourne à l'étape 5 de `deploy.sh` (l. 130-133), après l'arrêt de tous les conteneurs (l. 73) et avant la relance du scheduler et du worker (l. 168) : aucun des quatre crons de la table (07:00, 08:00, 08:30 et dimanche 09:00 Paris, `bootstrap/app.php:452-492`) ne peut tourner pendant elle, et rien ne tient de verrou de métadonnées sur la table. Sur 2 Mo, la reconstruction prend moins d'une seconde et la place disque ne compte pas (supposé). Aucune sauvegarde de la prod n'existe (#125 abandonnée) : retirer `region` perd ses 2048 valeurs de prod (`grep -P '^listings\t' $R | grep -o '"region":[0-9]*'` → `"region":2048`), qu'un passage du flux ne rend que pour les annonces encore publiées ; retirer `scraped_at` ne perd rien (copie de `created_at`). `deploy.sh` vide ensuite le cache (l. 143) et relance les `*:warm` (l. 172-190), dont aucun ne lit ces colonnes ni cet index.

Ce que d'autres chantiers ou réparations changent dans la table, sans en faire partie :
- le chantier B1 de `companies` retire l'écriture des cinq `listing_*` (`ListingRepository::updateCompanyListing()`, l. 161, appelée l. 72 et l. 114, donc par les trois scrapers et par `listings:resolve-sirens`) ; sa fiche le nomme ; en prod, 5 des 31 entreprises qui les portent sont des acquéreurs (AN9b, erreur 10) ;
- le correctif de la reconstruction (#296) relira la table (`RebuildVendeurPotentielsCommand.php:192-197`, toutes les annonces à SIREN, actives ou non) : `has_active_listing` et `has_official_listing` passeront de l'état du 2026-09-03 22:45 UTC à celui du jour, et le filtre « Annonces officielles » (25 en prod, AN13) suivra les 400 SIREN d'annonces actives, dans la limite de la population vendeur ; les 3 acquéreurs marqués vendeurs (AN9b) le resteront tant que R69 n'est pas réparée ;
- la réparation des fenêtres (R71) demandera sans doute une date de dernier contrôle et une date de dernière tentative de résolution, que rien ne garde aujourd'hui (`updated_at` est réécrit par le flux Transentreprise et jamais pour JAL et Greffe, `ListingRepository.php:31-37` ; `siren_resolved_at` reste nulle tant que rien n'est trouvé, l. 104-111) : deux colonnes à décider avec R71 ;
- séparer les dissolutions amiables (R74) demanderait une colonne de nature d'annonce : le type lu n'est gardé ni en colonne ni dans l'adresse (`JalScraperService.php:275` ; dev : 0 adresse JAL sur 293 ne contient « dissolution », erreur 8) ; une valeur de `source` à part toucherait l'index unique et 30 lignes qui lisent `'jal'` (`git grep -n -E "'jal'" -- app resources/js/pages/ModuleVendeur resources/js/pages/Carte.tsx | wc -l` → `30`, dont `ListingDetectedCriterion.php:23` et `:57`, `RebuildVendeurPotentielsCommand.php:194`, `VendeurRepository.php:698`, `:1209`, `:1330`, `:1760` et `Annonces.tsx:146` à `:540`).

Proposition pour la fiche : garder « aucun », et compléter « N'en fait pas partie » par les colonnes de date de contrôle et de tentative que R71 pourra demander, la colonne de nature d'annonce de R74, et l'écriture des `listing_*` que retire le chantier de `companies`.


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **Couverture, « 1949 actives sans SIREN ».** Juste : 1954 (8 Greffe, 97 JAL, 1849 Transentreprise), le chiffre que la fiche donne elle-même en Fiabilité (3) et que donne AN7d. Preuve : `grep -P '^AN5\t|^AN7d\t' $P | cut -f1-5,9` → `AN5 greffe avant 192 192 7 · greffe apres 33 33 1 · jal avant 211 211 51 · jal apres 82 82 46 · transentreprise avant 1257 976 972 · transentreprise apres 878 878 877 · AN7d 1954 1754 79` (dernière colonne d'AN5 : actives sans SIREN).

2. **Fiabilité (3), « Le nettoyage ne lit que les 500 actives de plus petit id : 1872 des 2372 actives ne sont jamais contrôlées ».** Deux inexactitudes. (a) La requête n'a pas d'`ORDER BY` (`ListingRepository.php:149-157`) : l'ordre est celui du plan. En prod, c'est l'index `(is_active, date_publication)` (AN7e), donc les 500 actives de publication la plus ancienne, à égalité par id ; en dev, le plan est passé du parcours complet (preuves, AN7e du 2026-10-25 : `ALL`) au même index (2026-10-26). Les deux ordres donnent ici la même composition (136 JAL, 164 Greffe, 200 Transentreprise), pas les mêmes lignes : ids 71 à 769 par id, 71 à 781 par date, ceux d'AN7a en prod. (b) « jamais » ne vaut que pour les 300 places JAL et Greffe, jamais désactivées (lignes = actives en AN5) ; les 200 places Transentreprise se libèrent à chaque 404 (plus grand id inactif 775 en prod) : les 1872 autres actives n'entrent dans la fenêtre qu'à ce moment, ce que disent les preuves (Q8 (5), « tant que les premières restent actives ») et que la fiche a perdu. Conséquence inchangée (fenêtre figée). Preuves : `sed -n '69,70p' $P` → `1 SIMPLE listings NULL ref listings_active_date_idx listings_active_date_idx 1 const 2372 100.00 NULL` ; `echo "EXPLAIN SELECT source, external_id, url FROM listings WHERE is_active = 1 LIMIT 500;" | $DB` → `1 SIMPLE listings NULL ref listings_active_date_idx listings_active_date_idx 1 const 1840 100.00 NULL` ; `echo "SELECT 'ordre_pk', COUNT(*), MIN(l.id), MAX(l.id), SUM(l.source = 'jal'), SUM(l.source = 'greffe'), SUM(l.source = 'transentreprise') FROM (SELECT source, external_id, url FROM listings IGNORE INDEX (listings_active_date_idx) WHERE is_active = 1 LIMIT 500) w JOIN listings l ON l.source = w.source AND l.external_id = w.external_id UNION ALL SELECT 'ordre_index_date', … FORCE INDEX (listings_active_date_idx) …;" | $DB` → `ordre_pk 500 71 769 136 164 200 · ordre_index_date 500 71 781 136 164 200` ; `grep -P '^AN7[ab]\t' $P` → `AN7a 500 71 781 136 164 200 · AN7b 2372 1872 218 775`. Correction proposée : « Le nettoyage ne lit que 500 annonces actives, sans ordre écrit (en prod, les plus anciennes par date de publication) : les 300 JAL et Greffe qui s'y trouvent n'en sortent jamais, et les 1872 autres actives n'y entrent qu'au retrait d'une des 200 annonces Transentreprise de la fenêtre. »

3. **Fiabilité (3), « 1754 des 1954 actives sans SIREN jamais retentées ».** Juste : jamais retentées par `listings:resolve-sirens`, mais une annonce Transentreprise encore dans le flux est re-résolue à chaque scrape ; seules les 79 JAL et Greffe hors de la fenêtre (AN7d) ne sont tentées qu'une fois, à leur création, les scrapers JAL et Greffe sautant toute annonce déjà en base (`JalScraperService.php:110-119`, `GreffeScraperService.php:113-118`). Les preuves (Q8 (6), « les 1183 autres […] ne sont tentées qu'une fois, au scrape ») portent la même erreur. Preuves : `sed -n '95,99p' app/Services/RssWatcherService.php` → `$isNew = $this->listingRepository->upsertListing($dto); … if ($this->listingRepository->tryResolveSiren($dto)) {` (dans la boucle sur chaque article du flux) ; `grep -P '^AN7d\t' $P` → `AN7d 1954 1754 79`.

4. **Fiabilité (3), « 627 échecs du résolveur dans le journal du 2026-10-21 au 2026-10-26 », rangés sous le défaut des annonces.** Juste : le message « SirenResolverService: échec résolution » vient aussi de la presse M&A (`MaNewsWatcherService.php:302`, `ma:watch-rss`), et il n'est écrit que sur une exception (délai, connexion) : un refus HTTP (429, 5xx) rend `null` sans trace. Le compte ne mesure donc ni les seuls échecs des annonces, ni tous leurs échecs. Preuves : `git grep -n -E "SirenResolverService|sirenResolver->resolve|échec résolution" -- app` → `ListingRepository.php:94 … MaNewsWatcherService.php:302 … SirenResolverService.php:68` ; `sed -n '42,73p' app/Services/SirenResolverService.php` → `if (! $response->successful()) { return null; }` (l. 49-50) … `} catch (\Throwable $e) { Log::warning('SirenResolverService: échec résolution'` (l. 67-68) ; dev : `grep -a "SirenResolverService: échec résolution" storage/logs/laravel.log | cut -c2-14 | sort | uniq -c` → `3 2026-10-21 06`.

5. **Sorties de prod non versées (AN8, et la colonne « actives non revues » d'AN5), qui changent la cause de R71.** (a) En prod, aucune annonce ne porte de SIREN de confiance sous 100, que seul le résolveur écrit (`ListingRepository.php:104-111` ; le SIREN lu dans le texte reçoit 100, l. 62-70), daté du 2026-08-17 au 2026-10-18 (63 jours de suite) ; 8 le sont du 2026-10-19 au 2026-10-24, et ce sont exactement les 3 jours sur 70 où `bodacc:fix-naf` a fini avant le scrape (04:39, 04:37 et 04:40 UTC, scrape à 05:00 UTC). Or `bodacc:fix-naf` (passe D) appelle la même API par le même connecteur, une requête toutes les 300 ms, « limite 200 req/min » : il prend à lui seul toute la limite qu'il s'écrit. Cause supposée (corrélation de 3 jours sur 3, refus HTTP non journalisés, erreur 4) : le scrape et la résolution différée tournent pendant la passe D, et leurs requêtes sont refusées en silence. Effet : des 82 annonces JAL créées depuis la copie, 1 a un SIREN sous 100 et 46 n'ont aucun SIREN, contre 23 et 51 des 211 d'avant ; la part des SIREN lus dans le texte baisse aussi (35 sur 82 contre 137 sur 211), cause inconnue. (b) 1308 des 1854 annonces Transentreprise actives (956 + 352) ne sont pas revenues dans le flux depuis 30 jours : actives sans contrôle, ce que la fiche ne dit pas (elle ne cite que la fenêtre du nettoyage). Preuves : `grep -P '^AN8\t' $P | awk -F'\t' '{ n++; if ($10 > 0) print $2, "fin_fix_naf=" $3, "fin_scrape=" $5, "sous_100=" $10; else z++ } END { print "jours:", n, "jours a 0 sous 100:", z }'` → `2026-10-19 fin_fix_naf=04:39:00 fin_scrape=05:04:57 sous_100=5 · 2026-10-23 fin_fix_naf=04:37:43 fin_scrape=05:04:43 sous_100=1 · 2026-10-24 fin_fix_naf=04:40:16 fin_scrape=05:04:57 sous_100=2 · jours: 70 jours a 0 sous 100: 67` ; `grep -P '^AN8\t' $P | awk -F'\t' '$3 != "NULL" && $3 < "05:00:00" { print $2, $3 } $3 == "NULL" { nul = nul " " $2 } END { print "fin absente :" nul }'` → `2026-10-19 04:39:00 · 2026-10-23 04:37:43 · 2026-10-24 04:40:16 · fin absente : 2026-09-21 2026-10-04 2026-10-06 2026-10-09 2026-10-16` ; `git grep -n -E "AnnuaireEntreprisesConnector|recherche-entreprises" -- app` → `FixBodaccNafCommand.php:221: $connector = new AnnuaireEntreprisesConnector(); … SirenResolverService.php:25: $this->connector = new AnnuaireEntreprisesConnector();` ; `grep -n usleep app/Console/Commands/FixBodaccNafCommand.php` → `270: usleep(300_000); // 300ms — respecte la limite 200 req/min` ; `grep -P '^AN5\t' $P | cut -f2-9,18` → `jal avant 211 211 160 137 23 51 153 · jal apres 82 82 36 35 1 46 8 · transentreprise avant 1257 976 5 0 5 972 956 · transentreprise apres 878 878 1 0 1 877 352` (colonnes : source, période, lignes, actives, avec SIREN, confiance 100, sous 100, actives sans SIREN, actives non revues depuis 30 jours). Rattachement : R71, avec R76 de `ma_news` (même résolveur) ; c'est pour l'Annuaire la règle que `CLAUDE.md` écrit pour l'API SIRENE (débit limité par IP, toutes commandes confondues). Fonction cassée pour l'utilisateur (annonces JAL et Greffe sans vendeur ni bonus de score depuis deux mois) : candidate à une issue immédiate. Correction proposée, ajoutée à (3) : « En prod, le résolveur n'a écrit aucun SIREN du 2026-08-17 au 2026-10-18 (63 jours), puis 8, les seuls jours où `bodacc:fix-naf`, qui appelle la même API à sa limite, avait fini avant le scrape (cause supposée) : 46 des 82 annonces JAL créées depuis le 2026-08-17 n'ont pas de SIREN, contre 51 des 211 d'avant ; 1308 des 1854 annonces Transentreprise actives ont quitté le flux depuis plus de 30 jours. »

6. **Lue par : incomplet.** Manquent `vendeur:rebuild-potentiels` (`RebuildVendeurPotentielsCommand.php:192-197`), qui fait `has_active_listing` et `has_official_listing` de `vendeur_potentiels` (filtre « Annonces officielles », pastille de la liste des vendeurs, colonne `has_listing` du tableau de la carte, agrégat « avec annonce » de l'Analyse, preuves R10) ; la fiche Entreprises actives (`CompanyRepository.php:794`, `getPlatformPresence()`, R11) ; le bloc « Annonce de cession officielle » de la fiche vendeur (`VendeurRepository.php:692`, R8) ; le filtre Fraîcheur de la carte d'accueil (`VendeurRepository.php:1396`, cache `carte.freshness_vendeur.v2`, R12) ; la case « Annonces officielles » (`VendeurController.php:55`, R7). La commande citée exclut `app/Console` et ne peut pas trouver la reconstruction. Preuves : `git grep -c -e "from('listings')" -e "table('listings')" -e listings -- app/Repository app/Services app/Http resources/js` → 16 fichiers, aucun de `app/Console` ; `git grep -n -E "DB::table\('listings'\)|FROM listings" -- app | cut -c1-90` → `RebuildVendeurPotentielsCommand.php:195: FROM listings · CompanyRepository.php:794 · VendeurRepository.php:692 · VendeurRepository.php:1396 · VendeurController.php:55` (extrait).

7. **Fiabilité (1), « 5 SIREN Transentreprise cherchés sur le libellé du secteur ».** Juste : les 6 annonces Transentreprise à SIREN ont toutes été cherchées sur le secteur (`ListingRepository.php:86-88`) ; pour 5 d'entre elles, la raison sociale SIRENE du SIREN trouvé est le secteur. Preuve : `grep -P '^AN10\ttransentreprise' $P` → `AN10 transentreprise 70 5 4 5 5 3 0 5 · AN10 transentreprise 90 1 1 1 0 0 0 1` (colonnes : confiance, annonces, actives, dans SIRENE, nom SIRENE égal au secteur, égal au titre, dans `companies`, résolues plus d'une heure après).

8. **Fiabilité (6), deux faits supposés présentés comme sûrs.** (a) « Ventes déjà faites » : les preuves le disent supposé (Q8 (12), « exemples des commentaires du code, annonces non relues »). Supposition forte, mais à écrire comme telle, ou à appuyer : le prix est lu dans « moyennant le prix de » ou « prix de … € » (`JalScraperService.php:340-342`, `GreffeScraperService.php:428-431`). (b) « dissolutions amiables JAL mêlées aux cessions » : possible par le code (deux listes sous `source = 'jal'`, type lu mais non gardé, `JalScraperService.php:28-30` et `:275`), mais la part est inconnue (preuves Q8 (9)) et les indices la disent faible ou nulle : la liste n'a pu être lue à aucun des 5 passages du journal de prod ni des 7 de dev, un échec saute toute la liste (`JalScraperService.php:74-77`), et le premier passage, le 2026-05-26 (copie de la prod en dev), n'a créé que 100 annonces JAL, une seule page de liste (`$hasNext = false`, l. 101). La parenthèse « (5 lectures de leur liste en échec dans le journal) » plaide donc contre le fait qu'elle accompagne. Preuves : `sed -n '72,78p' app/Services/JalScraperService.php` → `if ($html === null) { Log::warning("JalScraperService: impossible de fetcher {$type} page {$page}"); $stats['errors']++; break; }` ; `echo "SELECT DATE(created_at) jour, COUNT(*) creees FROM listings WHERE source = 'jal' GROUP BY jour ORDER BY creees DESC LIMIT 2;" | $DB` → `2026-05-26 100 · 2026-10-04 54` ; `echo "SELECT COUNT(*), SUM(url LIKE '%dissolution%') FROM listings WHERE source = 'jal';" | $DB` → `293 0`.

9. **Preuves seules, « Mesures de production du 2026-10-25 » (AN1b) : « table créée le 2026-06-08 07:30:07 UTC ».** Juste : c'est la date de la dernière reconstruction de la table, pas de sa création : la prod a des annonces depuis le 2026-05-26 21:28:34 UTC, et le premier géocodage date du 2026-06-08 07:34:26 UTC, 4 minutes après (supposé : la migration du géocodage, `a250976`, trois `ADD COLUMN … AFTER`, a reconstruit la table au déploiement). Preuves : `sed -n 11p $P` → `AN1b listings 2026-06-08 07:30:07 2654 2540 2.05 6` ; `grep -P '^listings\t' $R | grep -o -E '"(created_at|geocoded_at)":\["[^"]*"'` → `"geocoded_at":["2026-06-08 07:34:26" · "created_at":["2026-05-26 21:28:34"`.

10. **Preuves seules, Q8 (1) et Q9 : « aucun n'est dans `companies` » (dev) et « le lien `/entreprise/{siren}` […] crée la ligne `companies` de ce SIREN absent ».** Juste en prod : 45 des 51 SIREN d'acquéreurs d'annonces actives sont dans `companies`, et 5 y portent les colonnes `listing_*` copiées de l'annonce ; la section de prod omet ces deux colonnes, et la conséquence ne vaut que pour 6 SIREN au plus. Preuve : `grep -P -B1 '^AN9b\t' $P` → `mesure sirens_acquereurs_actifs avec_score_vendeur bonus_20 bonus_10 vendeur_annonce_officielle companies_marquees dans_companies · AN9b 51 4 4 0 3 5 45`.

11. **Preuves seules, Q8 (11) et Q9 : « les cinq premiers départements de l'Analyse et la pastille « Dép. » de la page Annonces affichent `2a`/`2b` ».** Juste (dev) : latent pour l'Analyse ; la Corse brute compte 17 annonces actives (3 en `2a`, 14 en `2b`) quand le cinquième département en compte 44 ; seule la pastille « Dép. » de la page Annonces l'affiche, pour ces 17 annonces, toutes sans commune (`Annonces.tsx:555`). La Fiabilité (5) de la fiche, « Corse affichée `2a`/`2b` », est à préciser de même (« sur la page Annonces »). Preuve : `echo "SELECT departement, COUNT(*) AS count FROM listings WHERE is_active = 1 AND departement IS NOT NULL AND departement != '' GROUP BY departement ORDER BY count DESC LIMIT 7; SELECT source, LOWER(departement) dept, COUNT(*), SUM(commune IS NULL OR commune = '') FROM listings WHERE is_active = 1 AND LOWER(departement) IN ('2a', '2b') GROUP BY source, dept;" | $DB` → `75 102 · 06 48 · 33 46 · 59 44 · 17 44 · 69 42 · 73 41` et `transentreprise 2a 3 3 · transentreprise 2b 14 14`. Prod non mesurée : mesure AN17 ci-dessous.

12. **(forme) Écrite par : 08:00, 08:30 et 09:00 sans fuseau**, seul 07:00 dit « Paris ». Preuve : `sed -n '331,336p' audit-base.md | grep -o -E "[0-9]{2}:[0-9]{2}( [A-Za-z]+)?"` → `07:00 Paris · 08:00 · 08:30 · 09:00`.

13. **(forme, preuves seules) « figée en prod depuis le 2026-09-03 » (l. 346, 424, 701, 767) : date sans fuseau.** La table en service date du 2026-09-03 à 22:45:00 UTC, soit le 2026-09-04 à 00:45 Paris (fiche `vendeur_potentiels`, Fiabilité (1)). Preuve : `grep -n -E "2026-09-03" database/audit/preuves/listings.md | cut -c1-60` → `346: … figée en prod depuis le 2026-09-03 · 424: … 2026-09-03) · 701: figée en prod depuis le 2026-09-03. · 767: … figée en prod au 2026-09-03 (R10).`


### Doutes

1. Partage des 627 exceptions du résolveur entre annonces et presse (erreur 4) : seul le journal de prod le dit, par l'heure (`ma:watch-rss` à 06:30 Paris, scrape à 07:00, résolution différée à 08:00). Question à l'utilisateur (règle 9), lecture seule : `grep "SirenResolverService: échec résolution" storage/logs/laravel.log | cut -c2-14 | sort | uniq -c`.
2. Cause de la panne du résolveur (erreur 5) : la corrélation avec la passe D de `bodacc:fix-naf` vaut 3 jours sur 3, mais les refus HTTP ne laissent aucune trace, et les 5 jours sans fin de `bodacc:fix-naf` (2026-09-21, 10-04, 10-06, 10-09, 10-16) n'ont aucun SIREN sous 100 non plus, sans qu'on sache si une passe tournait encore (verrou de 360 min, `bootstrap/app.php:210`). Autre lecture possible : une API lente ou refusée ces jours-là pour tous les appelants, la durée de `bodacc:fix-naf` (fin entre 05:41 et 16:24 UTC, pour une passe D prévue de 25 min, `bootstrap/app.php:200`) en étant le symptôme. Dans les deux cas, la cause passe par l'API de l'Annuaire, partagée.

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### listings$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Couverture : 1954).
2. Corrigée dans la fiche (Fiabilité (3) : requête sans `ORDER BY`, en prod par l'index `(is_active, date_publication)`).
3. Corrigée dans la fiche (Fiabilité (3) : « jamais retentées par elle », re-résolution au scrape).
4. Corrigée dans la fiche (Fiabilité (3) : les 627 échecs du résolveur retirés, le message venant aussi de la presse).
5. Corrigée dans la fiche (Fiabilité (4) : arrêt des SIREN en prod, même panne que la presse, R86 ; mesure AN8b).
6. Corrigée dans la fiche (Lue par : reconstruction des vendeurs, fiche Entreprises actives).
7. Corrigée dans la fiche (Fiabilité (1) : les 6 cherchées sur le secteur, 5 au nom égal au secteur).
8. Corrigée dans la fiche (Fiabilité (7) : ventes faites et dissolutions écrites « supposé »).
9. Corrigée dans ces preuves : le fait juste est celui que donne l'erreur ci-dessus, qui prime sur la phrase citée : 2026-06-08 07:30:07 UTC est la date de la dernière reconstruction de la table, pas de sa création.
10. Corrigée dans ces preuves : le fait juste est celui que donne l'erreur ci-dessus, qui prime sur la phrase citée : 45 des 51 SIREN d'acquéreurs actifs sont dans `companies` (repris dans la fiche, Fiabilité (1)).
11. Corrigée dans la fiche (Fiabilité (6) : 18 annonces de Corse brute en prod, latent pour l'Analyse ; mesure AN17).
12. Corrigée dans la fiche (Écrite par : fuseau de chaque heure).
13. Corrigée dans ces preuves : le fait juste est celui que donne l'erreur ci-dessus, qui prime sur la phrase citée : la table `vendeur_potentiels` en service date du 2026-09-03 à 22:45:00 UTC, soit le 2026-09-04 à 00:45 Paris.

## Écarts A/B tranchés par la fusion (2026-10-25)

- Écart A/B tranché : A, 25 colonnes / B, 24 → 24, en dev comme en prod (Q1),
  `echo "SELECT table_name, COUNT(*) colonnes, … FROM information_schema.columns …" | $DB` et `awk … $R`, `listings 24`.
- Écart A/B tranché : A, le SIREN Transentreprise est re-résolu chaque jour, même déjà trouvé / B,
  en Q3 de même, mais en Q5 « une valeur calculée n'est jamais recalculée : SIREN » → A : la
  re-résolution vaut pour Transentreprise ; seuls les SIREN JAL et Greffe ne sont jamais recalculés
  (Q3 W3, Q5), `sed -n '85,110p' app/Services/RssWatcherService.php` et la requête des 8 SIREN, tous
  écrits plus d'un jour après la création.
- Écart A/B tranché : A, seul un 404 retire / B, une redirection suivie d'un 404 ne retire pas →
  les deux ; B reprouvé par le code (Q3 W4), `sed -n '88,125p' app/Console/Commands/CleanupListingsCommand.php`,
  `'follow_location' => true … $headers[0]`.
- Écart A/B tranché : A, rien / B, repli du géocodage sur le premier résultat d'un autre
  département → retenu (Q3 W5), `sed -n '125,175p' app/Services/BanGeocoderService.php`, `$fallback ??= $coords;`.
- Écart A/B tranché : A, géocodage du 2026-10-25 absent en dev parce que le planificateur a sauté la
  minute de 07:30 UTC / B, cause inconnue → A (Q5), `docker compose logs scheduler --since 2026-10-25T07:20:00Z …`,
  pas de `07:30`.
- Écart A/B tranché : A, les 4 échecs du scrape de juin viennent de l'ancien code de sortie / B,
  cause inconnue → mécanisme de A, erreurs inconnues (Q6), `git show e6893f9 …`, `- return $totals['errors'] > 0 ? Command::FAILURE …`.
- Écart A/B tranché : A, case « annonce » / B, case « Annonces officielles » → B (Q4 R7),
  `sed -n '384,390p' resources/js/pages/ModuleVendeur/Vendeurs.tsx`, `Annonces officielles`.
- Écart A/B tranché : A, aucun export ne lit la table / B, l'export CSV de la carte la lit → B (Q4
  R1), `grep -n -E "function layerRows|…|annoncesTable|…" app/Http/Controllers/CarteController.php`,
  `660: 'annonces' => $this->annoncesTable($o),` et `routes/web.php:22`.
- Écart A/B tranché : A, en prod seule `carte.freshness` portait une donnée de la table / B, aucune
  clé `vendeur.*` → les deux, plus `admin.status.aggregates` (comptes), omise par A (Q5), `cat $X`,
  `laravel-cache-admin.status 1 1123 0`.
- Écart A/B tranché : A, rien / B, 13 annonces géocodées à plus de 250 km de la préfecture de leur
  département (préfectures de métropole) → 15 par la fusion, dont 13 en métropole et 2 annonces JAL
  d'outre-mer, que la liste de B ne couvrait pas ; référence : position moyenne des entreprises
  géocodées du département (Q8 (7)), mesure AN12, `jal 1 2 0 2 2 9184`.
- Écart A/B tranché : A, rien / B, SIREN de l'acquéreur pris pour le cédant (74 sur 457) → retenu,
  reprouvé par une requête allégée, mêmes chiffres en 6 s au lieu de 1 min 51 s (Q8 (1)), AN9a, AN9b.
- Écart A/B tranché : A, SIREN Transentreprise douteux, « supposé faux positifs » / B, 6 des 7 à 70
  ont un nom SIRENE égal au secteur → B, reprouvé (Q8 (2)), AN10, `transentreprise 70 7 5 6 6 3 0 7`.
- Écart A/B tranché : A, rien / B, 10 JAL à confiance 100 résolus après la création → retenu,
  reprouvé, plus 1 Greffe (Q8 (3)), AN10, `jal 100 … 10 · greffe 100 … 1`.
- Écart A/B tranché : A, rien / B, 6 JAL à modification BODACC de dissolution, et une colonne
  « radiation » à 5 et 13 → 6 retenu, reprouvé ; la colonne « radiation », non citée par B, ne se
  reproduit pas avec la même fenêtre (2 et 6) et n'est pas gardée (Q8 (9)), `jal 233 6 · greffe 216 5`.
- Écart A/B tranché : A, rien / B, 1039 annonces Transentreprise actives hors du flux « depuis 30
  jours » → retenu, précisé : non vues à aucun des 7 passages de dev depuis le 2026-10-04 (la dev
  n'a pas tourné du 2026-08-24 au 2026-10-03) (Q8 (5)), `1321 108 1039 1039 953 …`.
- Écart A/B tranché : A, JAL 8 motifs « départ » douteux / B, JAL 8 et Transentreprise 63 → B,
  reprouvé (Q8 (4)), AN6.
- Écart A/B tranché : A, `ca_*` jamais écrits pour JAL ni Greffe / B, `ca_max` du JAL nul → JAL :
  `ca_min` cherché mais jamais trouvé en dev, `ca_max` toujours nul ; Greffe : les deux nuls (Q3,
  Q8 (14)), `grep -n -E "…caMin:|caMax:…" app/Services/JalScraperService.php app/Services/GreffeScraperService.php`.
- Écart A/B tranché : A, rien / B, 143 dates égales au jour de création → retenu, reprouvé (Q8 (11)),
  `greffe 0 53 · jal 0 69 · transentreprise 0 21`.
- Écart A/B tranché : A, Corse brute dans les cinq départements de l'Analyse / B, de même, et dans
  la pastille « Dép. » de la page Annonces → B, reprouvé (Q8 (11)), `Annonces.tsx:555`.
- Écart A/B tranché : A, 16 SIREN à plusieurs annonces actives, chaque fois de la même source / B,
  16 sans la source → A, reprouvé (Q8 (10)), `16 0 34`.
- Écart A/B tranché : A, prix à 1 €, âge des annonces Greffe, colonnes vides par source, liste
  `dissolution-amiable` illisible en dev / B, rien → retenus, reprouvés (Q8 (5), (9), (12), (13),
  (14)), AN5, AN11 et les requêtes citées.
- Écart A/B tranché : A, rien / B, détail de la page Annonces (« SIREN identifié », bouton « Voir la
  fiche vendeur ») et position des points (entreprise, sinon commune, sinon préfecture) → retenus,
  reprouvés (Q4 R1, R3).
