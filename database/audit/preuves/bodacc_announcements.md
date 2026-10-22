# bodacc_announcements

Preuves de l'étape 3 (fusion des relevés A et B) de `database/audit/METHODE.md`, commandes relancées le
2026-10-20 entre 12:50 et 13:45 UTC, au commit `b19208b`, depuis la racine du dépôt.

- `DEV` : `docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`, en `SELECT` seulement, sur la base de dev. `TINKER` : `docker compose exec -T app php artisan tinker --execute '…'`, en mémoire, sans écriture.
- Base de chaque mesure : **dev** (base de développement, que ses propres crons continuent d'écrire), **prod** (`database/audit/mesures-prod-2026-10-20.txt`, prise vers 08:10 UTC, et `database/audit/complement-bodacc-prod.txt`), ou **code** (dépôt).
- Sans `--default-character-set=utf8mb4`, le client MySQL de dev est en latin1 et un littéral accentué ne trouve aucune ligne (dev) :
  `echo "SELECT @@character_set_client; SELECT SUM(content LIKE '% | Procédures collectives | %') FROM bodacc_announcements WHERE id < 5000;" | <DEV sans l'option>` puis avec l'option
  ```
  latin1   0
  utf8mb4  826
  ```

## Q1 — Schéma

- Colonnes, types, défauts, index et clé étrangère (dev). Aucun index unique hors la clé primaire, ni sur `external_id`, ni sur `(company_id, external_id)` ; pas de `deleted_at`.
  `echo "SHOW CREATE TABLE bodacc_announcements\G" | DEV`
  ```
  `external_id` varchar(255) DEFAULT NULL,
  `title` varchar(1000) DEFAULT NULL,
  `announcement_type` varchar(255) DEFAULT NULL,
  `journal` varchar(255) DEFAULT NULL,
  `is_collective_procedure` tinyint(1) NOT NULL DEFAULT '0',
  `category` enum('liquidation','judicial_recovery','safeguard','other') DEFAULT NULL,
  `content` text,   (utf8mb4_unicode_ci)
  `date` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `bodacc_announcements_company_id_foreign` (`company_id`),
  KEY `bodacc_announcements_external_id_index` (`external_id`),
  KEY `bodacc_announcements_date_index` (`date`),
  CONSTRAINT … FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
  ```
- Quatre migrations ont créé ou changé la table (code). Les deux derniers commits de la migration d'index ne changent que des commentaires.
  `git log --follow --format='%h %ad %s' --date=iso -- <migration>` ; `git show 7d3426f -- <migration d'index> | grep -E '^[-+]' | grep -v -E '^[-+]\s*(\*|//|/\*)'` (idem `5d996dc`)
  ```
  2025_11_30_164018_bodacc_announcements                      dc61a2e 2025-11-30 (création, title varchar(255))
  2025_12_04_210625_add_announcement_type_…                   1682026 2025-12-04 (announcement_type, journal, is_collective_procedure, category)
  2026_03_25_000000_fix_utf8mb4_text_columns                  3d4b81f 2026-03-25, 2b8626d 2026-04-01
  2026_06_01_000004_add_date_index_to_bodacc_announcements    59849e3 2026-06-01, 1d3e47e, 7d3426f, 5d996dc
  (7d3426f et 5d996dc : aucune ligne hors commentaire)
  ```
- La migration du 2026-03-25 passe `content` en TEXT utf8mb4 et `title` en VARCHAR(1000) par `ALTER TABLE … MODIFY` ; aucune migration n'écrit de ligne dans la table (code).
  `git grep -n -E "MODIFY|bodacc_announcements" -- database/migrations/2026_03_25_000000_fix_utf8mb4_text_columns.php` ; `git grep -n -i -E 'DB::(table|statement|update|insert)' -- database/migrations | grep bodacc_ann`
  ```
  28: DB::statement("ALTER TABLE `bodacc_announcements`   29: MODIFY COLUMN `content` TEXT
  32: DB::statement("ALTER TABLE `bodacc_announcements`   33: MODIFY COLUMN `title` VARCHAR(1000)
  (aucun DB::table ni INSERT/UPDATE sur la table)
  ```
- Le commentaire de la migration d'index cite une colonne `bodacc_raw`, absente de la table (code).
  `git grep -n bodacc_raw -- database/migrations/2026_06_01_000004_add_date_index_to_bodacc_announcements.php`
  ```
  13: * `content`/`bodacc_raw` comprises) + temporary + filesort à CHAQUE requête (~780 ms).
  ```
- 77 fichiers de migration, 77 lignes `migrations` en dev et en prod ; les huit migrations des trois tables sont passées en dev aux lots 1, 2, 4, 4, 6, 20, 21, 27 (code, dev, prod).
  `ls database/migrations | wc -l` ; `echo "SELECT COUNT(*) FROM migrations; SELECT migration, batch FROM migrations WHERE …" | DEV` ; `grep '^migrations' database/audit/mesures-prod-2026-10-20.txt`
  ```
  77
  77
  2025_11_30_164018_bodacc_announcements 1 · …_add_announcement_type_… 2 · …create_difficulty_reasons… 4 · …create_procedure_timeline… 4 · …update_procedure_timeline_event_types 6 · …fix_utf8mb4… 20 · …add_soft_deletes… 21 · …add_date_index… 27
  migrations {"lignes":77,…}
  ```
- En prod, la table a les mêmes colonnes, dans le même ordre (prod). Types et index de prod identiques à ceux de dev (supposé : `information_schema` de prod non lu ; même nombre de migrations).
  `grep '^bodacc_announcements' database/audit/mesures-prod-2026-10-20.txt`
  ```
  "colonnes":{"id","company_id","external_id","title","announcement_type","journal","is_collective_procedure","category","content","date","created_at","updated_at"}
  ```

## Q2 — Modèle

- `App\Models\BodaccAnnouncement` : pas de `$table` (nom par convention, juste), `$fillable` des 9 colonnes de données, `$casts` `date` et `is_collective_procedure`. Ni relation, ni scope, ni `SoftDeletes`, ni `HasFactory`, ni `booted()` ; aucune factory (code).
  `cat -n app/Models/BodaccAnnouncement.php` ; `ls database/factories`
  ```
  9  protected $fillable = ['company_id','external_id','title','content','date','announcement_type','journal','is_collective_procedure','category'];
  21 protected $casts = ['date' => 'date', 'is_collective_procedure' => 'boolean'];
  BodaccScanFactory.php CompanyFactory.php CompanyOfficerFactory.php CompanyValuationFactory.php FinancialDataFactory.php OpportunityScoreFactory.php UserFactory.php
  ```
- Relation inverse `Company::bodaccAnnouncements()` en `hasMany`, sans filtre ; `Company::booted()` cascade la suppression sur la timeline et les raisons, pas sur les annonces (code).
  `sed -n '14,34p;137,140p' app/Models/Company.php`
  ```
  18 // Ne pas cascader : financialData, officers, bodaccAnnouncements (garder pour audit)
  21 $company->difficultyReasons()->withTrashed()->forceDelete();   25 $company->difficultyReasons()->delete();
  137 public function bodaccAnnouncements() { return $this->hasMany(BodaccAnnouncement::class); }
  ```
- Eloquent n'est pas strict et aucun observer de modèle n'existe : un attribut hors `$fillable` est écarté, un attribut absent se lit `null`, sans erreur (code).
  `git grep -n -E 'shouldBeStrict|preventSilentlyDiscardingAttributes|preventAccessingMissingAttributes|Model::unguard' -- app bootstrap config` ; `git grep -n -E 'observe\(|ObservedBy|Event::listen|dispatchesEvents' -- app bootstrap`
  ```
  (aucun résultat)
  app/Providers/AppServiceProvider.php:32: Event::listen($event, \App\Listeners\RecordCronRun::class);   (journal des crons, pas un observer)
  ```
- Le code actuel n'écrit que `liquidation`, `judicial_recovery` ou `safeguard` : la catégorie `other` est calculée mais l'annonce est alors sautée. Les quatre valeurs sont dans l'ENUM (code).
  `sed -n '160,176p' app/Services/Company/CompanyQualifier.php` ; `sed -n '634,637p' app/Repository/CompanyRepository.php`
  ```
  160 $result = ['is_collective_procedure' => false, 'category' => 'other'];
  165-173 liquidation / judicial_recovery / safeguard → is_collective_procedure = true
  635 if (!$announcementQualification['is_collective_procedure']) {   636 continue;
  ```
- Un `date` à `'N/A'` (valeur du DTO quand `dateparution` manque) lève une exception Carbon dès `fill()`, avant MySQL ; la synchronisation du SIREN s'arrête (code). Écart A/B tranché : B juste, A attribuait l'échec au mode strict MySQL.
  `sed -n '39p' app/DTO/Bodacc/BodaccAnnouncementDto.php` ; `TINKER 'try { (new App\Models\BodaccAnnouncement)->fill(["date" => "N/A"]); } catch (\Throwable $e) { echo get_class($e); }'`
  ```
  39 date: $fields['dateparution'] ?? 'N/A',
  Carbon\Exceptions\InvalidFormatException : Could not parse 'N/A'
  ```
- `date` est renseignée sur toutes les lignes, en prod comme en dev : le cas `'N/A'` n'a laissé aucune ligne (prod, dev). Qu'il ne se soit jamais produit est supposé (une exception n'écrit rien).
  `grep '^bodacc_announcements' database/audit/mesures-prod-2026-10-20.txt` ; `echo "SELECT COUNT(*), SUM(date IS NULL) FROM bodacc_announcements;" | DEV`
  ```
  prod : "lignes":342953 … "date":342953
  dev  : 332321  0
  ```
- Longueurs maximales (dev) : `content` 13248 octets pour une limite TEXT de 65535, `title` 12, `journal` 8, `external_id` 32 sur toutes les lignes (md5). Une annonce de plus de 65535 octets ferait échouer l'écriture en mode strict (supposé : aucune ligne n'en approche).
  `echo "SELECT MAX(LENGTH(content)), MAX(LENGTH(title)), MAX(LENGTH(journal)), MIN(LENGTH(external_id)), MAX(LENGTH(external_id)), SUM(external_id IS NULL) FROM bodacc_announcements;" | DEV`
  ```
  13248  12  8  32  32  0
  ```
- `title` et `announcement_type` reçoivent la même valeur, `typeavis` ; en dev elles sont égales sur 332290 lignes, différentes sur 0, et `announcement_type` est NULL sur 31 lignes dont le `title` vaut `annonce` (code, dev).
  `sed -n '645p;648p' app/Repository/CompanyRepository.php` ; `echo "SELECT SUM(title = announcement_type), SUM(title <> announcement_type), SUM(announcement_type IS NULL), SUM(title IS NULL) FROM bodacc_announcements; SELECT title, announcement_type IS NULL, COUNT(*) FROM bodacc_announcements GROUP BY 1, 2;" | DEV`
  ```
  645 'title' => $annonce->type,   648 'announcement_type' => $annonce->type,
  332290  0  31  0
  annonce 0 330589 · rectificatif 0 1263 · annulation 0 438 · annonce 1 31
  ```
- `ProcedureTimelineService::buildEventDescription()` lit `$annonce->numero_annonce`, attribut qui n'est pas une colonne : la lecture rend toujours `null` (code).
  `sed -n '189,191p' app/Services/ProcedureTimelineService.php`
  ```
  189 if ($annonce->numero_annonce) {   190 $description .= " (Annonce {$annonce->numero_annonce})";
  ```

## Q3 — Écrivains

- **W1, `CompanyRepository::upsertFromDto()`** : l'annonce non qualifiée de procédure collective est sautée ; sinon `updateOrCreate` par la relation, sur la clé `external_id = md5(type . date . content)`, avec `title`, `content`, `date`, `announcement_type`, `journal`, `is_collective_procedure` (toujours vrai) et `category` (code).
  `sed -n '625,653p' app/Repository/CompanyRepository.php`
  ```
  627 $announcementQualification = $this->qualifier->qualifyAnnouncement($annonce->type, $annonce->content, $annonce->typeLib, $annonce->familleLib);
  640 $externalId = md5($annonce->type . $annonce->date . $annonce->content);
  642 $company->bodaccAnnouncements()->updateOrCreate(['external_id' => $externalId], [ 'title' => $annonce->type, 'content' => …, 'date' => …, 'announcement_type' => $annonce->type, 'journal' => $annonce->journal, 'is_collective_procedure' => …, 'category' => … ]);
  ```
- `content` assemble quatre champs de l'API, `typeavis_lib | familleavis_lib | jugement | listepersonnes` ; `journal` reçoit `parution`, `type` vaut `'Inconnu'` à défaut (code).
  `sed -n '22,45p' app/DTO/Bodacc/BodaccAnnouncementDto.php`
  ```
  24-35 typeavis_lib, familleavis_lib, jugement, listepersonnes   40 content: implode(' | ', $content)
  38 type: $fields['typeavis'] ?? 'Inconnu',   41 journal: $fields['parution'] ?? null,
  ```
- L'API fournit aussi `id`, `numeroannonce`, `tribunal`, `acte`, `listeprecedentproprietaire`, que le DTO ne garde pas (réponse de l'API enregistrée par l'agent B le 2026-10-20 ; non relancée, l'appel réseau étant exclu de la fusion).
  `jq -r '.records[0].fields | keys | join(", ")' <scratchpad>/api/sample.json`
  ```
  acte, commercant, cp, dateparution, …, familleavis_lib, id, …, listepersonnes, listeprecedentproprietaire, numeroannonce, …, parution, …, registre, tribunal, typeavis, typeavis_lib, url_complete, ville
  ```
- La qualification cherche des sous-chaînes (`liquidation`, `redressement`, `continuation`, `sauvegarde`…) dans tout le texte mis en minuscules, JSON `listepersonnes` compris ; `analyzeJsonContent()` est sans effet, le contenu n'étant pas un JSON entier (code).
  `sed -n '14,29p;147,158p;182,190p' app/Services/Company/CompanyQualifier.php` ; `TINKER 'echo json_encode(json_decode("Avis initial | Procédures collectives | {\"a\":1}", true));'`
  ```
  15 'liquidation judiciaire', 16 'liquidation', 21 'redressement judiciaire', 22 'redressement', 23 'continuation', 27 'sauvegarde'
  154 $fullText = implode(' ', [$type, $typeLib, $familleLib, $content]);   185 if (str_contains($text, $keyword)) {
  null
  ```
- Source : `BodaccService::fetch()` envoie `q=registre:{siren}`, 50 lignes, sans tri, et ne teste pas `successful()` ; le connecteur garde les réponses 86400 s, sauf celles en échec (code).
  `sed -n '16,31p' app/Services/Bodacc/BodaccService.php` ; `sed -n '12,33p' app/Http/Integrations/Bodacc/GetBodaccAnnouncements.php` ; `sed -n '23,26p' app/Http/Integrations/Bodacc/BodaccConnector.php` ; `sed -n '32,36p' vendor/saloonphp/cache-plugin/src/Http/Middleware/CacheRecorderMiddleware.php`
  ```
  19 $search = "registre:{$siren}";   26 $response = $this->connector->send($request);   28 $data = $response->json();
  15 protected int $rows = 50,   27-32 dataset, q, rows, start   (aucun paramètre de tri)
  25 return 86400;
  34 if ($response->failed()) { return; }
  ```
- **Rattachement** : l'entreprise est celle du SIREN rendu par l'INSEE ; `InseeService::fetch()` ne teste pas `successful()` et `InseeDto::fromApi()` rend `siren ''` et `name 'N/A'` sur une réponse d'erreur. Le test `IdentiteInseeTest` fige ce comportement sur un 404 (code).
  `grep -n 'siren:' app/DTO/Company/CompanyDto.php` ; `sed -n '16,25p' app/Services/Insee/InseeService.php` ; `sed -n '44,45p' app/DTO/Insee/InseeDto.php` ; `TINKER '$d = App\DTO\Insee\InseeDto::fromApi(["fault" => ["code" => 900804]]); echo json_encode([$d->siren, $d->name]);'` ; `sed -n '76,84p' tests/Feature/IdentiteInseeTest.php`
  ```
  31 siren: $insee->siren,
  20 $response = $this->connector->send($request);   22 $data = $response->json();
  44 siren: $u['siren'] ?? '',   45 name: … ?? 'N/A',
  ["","N\/A"]
  78 MockResponse::make(['message' => 'Not Found'], 404)   82 // Défaut corrigé par D5 (#192).   83 assertDatabaseHas('companies', ['siren' => ''])   84 assertDatabaseMissing('companies', ['siren' => '552100554'])
  ```
- **Déclencheur 1, `bodacc:scan`** : tous les jours à 11:00 Europe/Paris, `withoutOverlapping()`, `--days=7` par défaut ; phase 1, cinq mots-clés en texte libre sur `dateparution >= J-7`, pages de 100, jusqu'à 10000 par mot-clé, SIREN rangés dans `bodacc_sync_queue` ; phase 2, `chunkById(50)` sur les SIREN `pending`, 500 ms entre deux synchronisations (code).
  `sed -n '219,225p' bootstrap/app.php` ; `docker compose exec -T app php artisan schedule:list | grep 'bodacc:scan '` ; `sed -n '16,22p;79,83p;147p' app/Services/Bodacc/BodaccScanner.php` ; `sed -n '16,17p;93p;127p' app/Console/Commands/ScanBodaccCommand.php`
  ```
  219 $schedule->command('bodacc:scan') ->dailyAt('11:00') ->timezone('Europe/Paris') ->withoutOverlapping()
  0 11 * * * php artisan bodacc:scan
  17 'liquidation', 18 'redressement', 19 'sauvegarde', 20 'procédure collective', 21 'jugement'
  79 $searchQuery = "({$keyword}) AND dateparution >= {$startDate}";   83 $rows = 100;   147 config('services.bodacc.max_records_per_scan', 10000)
  17 {--days=7 …}   93 $chunkQuery->chunkById(50, …)   127 usleep(500000); // 500ms — rate limit SIRENE
  ```
- **Déclencheurs 2 à 6**, tous par `CompanySynchronizer::sync()` et tous dans le groupe `auth` : `GET /entreprise/{siren}` quand aucune entreprise ne porte ce SIREN ; `POST /companies/search` et `POST /companies/{siren}/sync` (aucun appel front) ; `POST /api/lookup/add` (widget de `/tableau-de-bord`) ; `POST /api/module-vendeur/vendeurs/{siren}/enrich/annuaire|infogreffe` quand l'entreprise est absente (code).
  `sed -n '87,89p;131,135p;150,153p' app/Http/Controllers/Company/CompanyController.php` ; `sed -n '106,115p' app/Http/Controllers/Company/CompanyLookupController.php` ; `sed -n '84,86p;119,121p' app/Http/Controllers/ModuleVendeur/VendeurEnrichmentController.php` ; `git grep -n -E "companies/search|lookup/add|/sync" -- resources/js` ; `sed -n '14p;32p;66,71p' routes/web.php`
  ```
  87 if (! $company) {   89 $company = app(CompanySynchronizer::class)->sync($siren);
  133 dispatch(new SyncCompanyJob($siren));   153 $company = $synchronizer->sync($siren);
  106 $company = Company::create([... 'source' => 'manual' ...]);   115 SyncCompanyJob::dispatch($siren);
  84 $company = Company::where('siren', $siren)->whereNull('deleted_at')->first();   86 $company = $sync->sync($siren);
  resources/js/components/dashboard/CompanySearchWidget.tsx:183: const res = await fetch('/api/lookup/add', {
  14 Route::middleware('auth')->group(function () {   32 Route::get('/tableau-de-bord', …)   66-71 require insee, bodacc, company, module_cessions, module_vendeur, …
  ```
- **W2, suppression** : seule la cascade de clé étrangère supprime des annonces, au `forceDelete()` de `companies:purge --days=90` (le 1er du mois à 03:30) ; la suppression douce (`untrack`) les laisse. En prod, aucune entreprise n'est supprimée, même en douceur (code, prod).
  `sed -n '510,514p' bootstrap/app.php` ; `sed -n '26,43p' app/Console/Commands/PurgeDeletedCompaniesCommand.php` ; `grep -o '"deleted_at":[0-9]*' <(grep '^companies' database/audit/mesures-prod-2026-10-20.txt)`
  ```
  510 $schedule->command('companies:purge --days=90') ->monthlyOn(1, '03:30')
  28 $query = Company::onlyTrashed()->where('deleted_at', '<', $threshold);   42 $company->forceDelete();
  "deleted_at":0
  ```
- Aucun autre écrivain : ni seeder, ni factory, ni `DB::table('bodacc_announcements')`, ni SQL brut (code).
  `git grep -n -i -E 'bodacc|procedure|difficulty|timeline' -- database/seeders database/factories` ; `git grep -n -E "bodacc_announcements|BodaccAnnouncement" -- app`
  ```
  (seeders et factories : seulement BodaccScanFactory et CompanyFactory, qui n'écrivent pas la table)
  app : modèle, Company.php:139, AnalyticsRepository.php:291, VendeurRepository.php:678, 1673 (lectures), AdminStatusService.php:318, 323, 335, 443 (libellés) ; le reste : commentaires et classes BodaccAnnouncementDto, GetBodaccAnnouncements
  ```
- Écrivain disparu : `ScanBodaccProceduresJob`, supprimé le 2026-10-08, passait par `CompanySynchronizer::sync()` et n'était lancé par rien (code).
  `git log --format='%h %ad %s' --date=iso --diff-filter=D -- app/Jobs/ScanBodaccProceduresJob.php` ; `git grep -n ScanBodaccProceduresJob 8382b40^ -- app routes bootstrap` ; `git grep -n 'synchronizer->sync' 8382b40^ -- app/Jobs/ScanBodaccProceduresJob.php`
  ```
  8382b40 2026-10-08 11:48:19 +0200 refactor(bodacc): supprimer l'ancien scan en mémoire, son job et ses quatre méthodes
  8382b40^:app/Jobs/ScanBodaccProceduresJob.php:11:class ScanBodaccProceduresJob implements ShouldQueue   (seule occurrence)
  48: $synchronizer->sync($siren);
  ```

## Q4 — Lecteurs

- **R1, fiche entreprise** : `CompanyController::show` charge les annonces `is_collective_procedure = 1`, triées par date décroissante ; prop Inertia `company.bodacc_announcements` → `AnnouncementsList` → `BodaccAnnouncementDisplay`, qui lisent `id, title, date, is_collective_procedure, category, content` ; badge « Procédure » quand `is_collective_procedure` (code).
  `sed -n '78,82p' app/Http/Controllers/Company/CompanyController.php` ; `sed -n '444p' resources/js/pages/EntrepriseDetails.tsx` ; `sed -n '75,78p' resources/js/components/entreprise-details/AnnouncementsList.tsx`
  ```
  80 'bodaccAnnouncements' => fn($q) => $q->where('is_collective_procedure', true)->orderBy('date', 'desc'),
  444 <AnnouncementsList annonces={company.bodacc_announcements || []} />
  75 {annonce.is_collective_procedure && (   78 Procédure
  ```
- **R2** : même chargement dans `CompanyController::search` et dans le `fresh()` de `upsertFromDto` ; sortie JSON, aucun appel front (code).
  `sed -n '156p' app/Http/Controllers/Company/CompanyController.php` ; `sed -n '660p' app/Repository/CompanyRepository.php`
  ```
  156 $company->load(['bodaccAnnouncements' => fn($q) => $q->where('is_collective_procedure', true)->orderBy('date', 'desc')]);
  660 return $company->fresh(['bodaccAnnouncements' => fn($q) => $q->where('is_collective_procedure', true)->orderBy('date', 'desc')]);
  ```
- **R3, enrichissement de la fiche** : `content` non NULL le plus récent, toutes catégories, d'où sont tirés un tribunal et un numéro RG recopiés sur chaque événement de la timeline ; route `GET /api/companies/{company}/enrichment`, `throttle:30,1`, appelée par un `fetch` sans en-tête `Accept` (code). Écart A/B tranché : B juste (`whereNotNull('content')`).
  `sed -n '30,33p;46,47p;57,59p' app/Http/Controllers/Company/CompanyEnrichmentController.php` ; `sed -n '22,24p' routes/company.php` ; `sed -n '160p' resources/js/pages/EntrepriseDetails.tsx`
  ```
  30 $bodaccText = $company->bodaccAnnouncements()->whereNotNull('content')->orderBy('date', 'desc')->value('content') ?? '';
  46 $courtName = … extractCourtName($bodaccText)   57 'court_name' => $courtName,   58 'case_number' => $caseNumber,
  23 ->middleware('throttle:30,1')
  160 fetch(`/api/companies/${company.id}/enrichment`)
  ```
- **R4, graphe Analytics** : `COUNT(*)` par mois de `date` sur 6, 12 ou 24 mois, toutes lignes, sans jointure ni filtre de catégorie ; cache `analytics.timeline.v1.{N}` de 5400 s, réchauffé toutes les 30 min ; composant `TimelineChart`, titre « Évolution des Annonces BODACC », sous-titre « Procédures collectives détectées par mois » (code). Écart A/B tranché : chaque relevé citait l'un des deux libellés.
  `sed -n '288,304p' app/Repository/AnalyticsRepository.php` ; `grep -n -E 'ANALYTICS_TTL|function analyticsTimeline' app/Support/CacheKeys.php` ; `sed -n '349,350p' bootstrap/app.php` ; `sed -n '63p;66p' resources/js/components/analytics/TimelineChart.tsx`
  ```
  290 Cache::remember(CacheKeys::analyticsTimeline($months), CacheKeys::ANALYTICS_TTL, …   292 ->where('date', '>=', Carbon::now()->subMonths($months))
  32 return 'analytics.timeline.v1.'.$months;   251 const ANALYTICS_TTL = 5400;
  349 $schedule->command('analytics:warm') ->everyThirtyMinutes()
  63 Évolution des Annonces BODACC   66 Procédures collectives détectées par mois — {months} derniers mois
  ```
- **R5, jeu « plan de cession »** : `content LIKE '%plan de cession%'`, jointures gauches `companies` (non supprimées) et `vendeur_scores` ; cache `vendeur.annonces_base.v2` de 1800 s qu'aucune commande ne réchauffe (code). Écart A/B tranché : jointure gauche (B).
  `sed -n '1668,1695p' app/Repository/VendeurRepository.php` ; `grep -n -E 'VENDEUR_ANNONCES_BASE|VENDEUR_PLAN_CESSION|TTL_SHORT' app/Support/CacheKeys.php` ; `git grep -n -E "getPlanCession|getAnnonces|VENDEUR_ANNONCES_BASE|VENDEUR_PLAN_CESSION|buildAnnoncesBaseSet" -- app/Console bootstrap`
  ```
  1670 Cache::remember(CacheKeys::VENDEUR_ANNONCES_BASE, CacheKeys::TTL_SHORT, …   1674 ->leftJoin('companies AS c', … ->whereNull('c.deleted_at'))   1678 ->leftJoinSub(… vendeur_scores …)   1683 ->where('ba.content', 'LIKE', '%plan de cession%')
  132 VENDEUR_PLAN_CESSION_SIRENS = 'vendeur.plan_cession_sirens.v1'   134 VENDEUR_PLAN_CESSION_BY_DEPT = 'vendeur.plan_cession_by_dept.v2'   136 VENDEUR_ANNONCES_BASE = 'vendeur.annonces_base.v2'   245 TTL_SHORT = 1800
  (aucun résultat)
  ```
- **R6** : `getAnnonces()` et `getAnnoncesDepartements()` lisent R5 pour `/module-vendeur/annonces?source=bodacc`, props `annonces` et `departements` ; la carte d'annonce pose un lien vendeur dès que `siren !== null` ; la route vendeur exige 9 chiffres (code).
  `sed -n '176,177p;189,190p' app/Http/Controllers/ModuleVendeur/VendeurController.php` ; `sed -n '439p;491p' resources/js/pages/ModuleVendeur/Annonces.tsx` ; `sed -n '11,12p' routes/module_vendeur.php`
  ```
  176 'annonces' => $source === 'bodacc' ? $this->repository->getAnnonces($filters, $perPage)   189 'departements' => … getAnnoncesDepartements()
  439 const hasVendeur = row.siren !== null;   491 href={`/module-vendeur/vendeurs/${row.siren}`}
  11 Route::get('/module-vendeur/vendeurs/{siren}', …)   12 ->where('siren', '\d{9}')
  ```
- **R7, badge `has_plan_cession`** : `getPlanCessionSirens()` (SIREN distincts de R5, vide et NULL écartés par `filter()`, cache 1800 s) alimente la fiche, la liste et l'export des Opportunités (filtre `plan_cession_only` et drapeau par ligne), le tableau de la carte et son export (code).
  `sed -n '1250,1256p' app/Repository/VendeurRepository.php` ; `git grep -n -E "getPlanCessionSirens\(\)" -- app/Http` ; `sed -n '420,421p;530,533p' app/Repository/CompanyRepository.php` ; `git grep -n has_plan_cession -- resources/js/pages/EntrepriseDetails.tsx resources/js/components/entreprises/CompanyTable.tsx resources/js/pages/Carte.tsx resources/js/components/carte/HomeMap.tsx`
  ```
  1253 ->filter()
  CarteController.php:870, CompanyController.php:115, OpportunitiesController.php:53, OpportunitiesController.php:134
  420 if (filter_var($filters['plan_cession_only'] ?? false, …))   421 $query->whereIn('companies.siren', …)   533 $company->has_plan_cession = isset($planSet[$company->siren]);
  EntrepriseDetails.tsx:274, CompanyTable.tsx:199, Carte.tsx:1788, HomeMap.tsx:307
  ```
- **R8** : `getPlanCessionByDept()` dédoublonne R5 par SIREN non vide, cache 1800 s → prop `planCessionByDept` de `/` → popup département (code).
  `sed -n '1273,1276p' app/Repository/VendeurRepository.php` ; `sed -n '236p' app/Http/Controllers/CarteController.php` ; `git grep -n planCessionByDept -- resources/js/components/carte/HomeMap.tsx`
  ```
  1274 ->filter(fn ($r) => ! empty($r['departement']) && ! empty($r['siren']))   1275 ->unique('siren')
  236 'planCessionByDept' => $this->vendeurRepository->getPlanCessionByDept(),
  HomeMap.tsx:219, 901, 909
  ```
- **R9** : `checkHasPlanCession()` fait un `EXISTS … LIKE '%plan de cession%'` sur l'entreprise, sans cache → prop `vendeur.has_plan_cession` de la fiche vendeur (code).
  `sed -n '678,681p' app/Repository/VendeurRepository.php` ; `grep -n 'checkHasPlanCession(' app/Repository/VendeurRepository.php` ; `git grep -n has_plan_cession -- resources/js/pages/ModuleVendeur/VendeurDetail.tsx`
  ```
  678 return DB::table('bodacc_announcements')->where('company_id', (int) $companyId)->where('content', 'LIKE', '%plan de cession%')->exists();
  508, 664 'has_plan_cession' => $this->checkHasPlanCession(…)
  VendeurDetail.tsx:104, 566
  ```
- **R10 à R12** : la timeline lit toutes les annonces de l'entreprise, `other` compris ; les raisons lisent `content` et `title` des lignes dont `content` n'est pas NULL ; les deux crons ne choisissent que les entreprises qui ont au moins une annonce et un SIREN non vide (code).
  `sed -n '93,104p' app/Services/ProcedureTimelineService.php` ; `sed -n '142,145p' app/Services/LegifranceService.php` ; `sed -n '37,40p' app/Console/Commands/EnrichFromBoampCommand.php` (même code dans `EnrichFromLegifranceCommand.php`)
  ```
  93 $query = $company->bodaccAnnouncements()->orderBy('date');   100 $category = $annonce->category ?? '';
  142 $announcements = $company->bodaccAnnouncements()->whereNotNull('content')->select(['content', 'title'])->get();
  38 ->whereHas('bodaccAnnouncements')   39 ->whereNotNull('siren')   40 ->where('siren', '!=', '');
  ```
- Colonnes sans lecteur : `journal` (seulement DTO, modèle, écrivain), `announcement_type` (seulement un type TS), `external_id` (seulement l'écrivain). Types TS jamais produits : `bodacc_announcements_count` et `announcements.{total, collective_procedures}` (code).
  `git grep -n -w journal -- app resources/js` ; `git grep -n announcement_type -- resources/js` ; `git grep -n -E "bodacc_announcements_count|collective_procedures|withCount\(.bodacc" -- app resources/js`
  ```
  BodaccAnnouncementDto.php:11, 41 · BodaccAnnouncement.php:16 · CompanyRepository.php:649
  resources/js/types/index.ts:39: announcement_type?: string | null;
  resources/js/types/index.ts:99, 195   (rien dans app)
  ```
- Aucun score, aucune valorisation ni aucun export CSV ne lit la table directement : les exports ne la lisent que par le filtre `plan_cession_only` (R7) (code).
  `git grep -n -E "bodaccAnnouncements|bodacc_announcements|BodaccAnnouncement" -- app/Services/Scoring app/Services/Valuation app/Http/Controllers/OpportunitiesController.php app/Http/Controllers/CarteController.php; echo "rc=$?"`
  ```
  rc=1   (aucun résultat)
  ```

## Q5 — Fraîcheur

- Seul `bodacc:scan` écrit sur horaire ; lisent ensuite `enrich:boamp` (13:00), `enrich:legifrance` (14:00), `analytics:warm` (toutes les 30 min), puis, par les deux tables filles, `scoring:calculate` (00:00) et `valuation:calculate` (01:00), tous en Europe/Paris (code).
  `docker compose exec -T app php artisan schedule:list | grep -E 'bodacc:scan |enrich:|analytics:warm|scoring:calculate|valuation:calculate'`
  ```
  0 0 * * * scoring:calculate · 0 1 * * * valuation:calculate --only-targets --force · 0 11 * * * bodacc:scan · */30 * * * * analytics:warm · 0 13 * * * enrich:boamp · 0 14 * * * enrich:legifrance
  ```
- `enrich:boamp` est passé de 15:00 à 13:00 le 2026-03-17 (eccf77e) (code).
  `git log --format='COMMIT %h %ad' --date=iso -p -S"enrich:boamp" -- bootstrap/app.php | grep -E "^COMMIT|dailyAt\('1[35]:00'\)"`
  ```
  COMMIT eccf77e 2026-03-17 23:25:01 +0100   - ->dailyAt('15:00')   + ->dailyAt('13:00')
  COMMIT 8ac73ac 2025-12-10 16:31:48 +0100   + ->dailyAt('15:00')
  ```
- **Scan tronqué** : `upsert($toInsert, […], [])` revient à un `insert()` ; un SIREN déjà en file pour le scan, ou présent deux fois dans la même page (aucun dédoublonnage de `$toInsert`), viole l'index unique, et le `catch` abandonne le mot-clé (code).
  `sed -n '3975,3976p' vendor/laravel/framework/src/Illuminate/Database/Query/Builder.php` ; `sed -n '110,133p;159,165p' app/Services/Bodacc/BodaccScanner.php` ; `echo "SHOW CREATE TABLE bodacc_sync_queue\G" | DEV | grep UNIQUE`
  ```
  3975 } elseif ($update === []) {   3976 return (int) $this->insert($values);
  110 $toInsert = [];  111-123 un élément par record, sans test de doublon   129 DB::table('bodacc_sync_queue')->upsert($toInsert, ['scan_history_id', 'siren'], [])
  159 } catch (\Throwable $e) {   160 Log::error('Erreur lors du scanAndQueue BODACC', …
  UNIQUE KEY `bodacc_sync_queue_scan_history_id_siren_unique` (`scan_history_id`,`siren`)
  ```
- Trace dans le journal de dev (commencé le 2026-08-24) : 45 abandons, tous en erreur 1062 sur cet index, sur 11 jours du 2026-09-28 au 2026-10-20 ; le 2026-10-20, `liquidation` s'arrête à `start=100` (6128 résultats), `redressement`, `procédure collective` et `jugement` à `start=0`, seul `sauvegarde` va au bout (120 résultats) : 217 SIREN, le scan 219 (dev).
  `head -c 30 storage/logs/laravel.log` ; `grep 'Erreur lors du scanAndQueue' storage/logs/laravel.log | grep -c 'Duplicate entry'` ; `… | grep -o "for key [^ ]*" | sort | uniq -c` ; `… | cut -c2-11 | sort | uniq -c` ; `grep 'BODACC scanAndQueue pagination' storage/logs/laravel.log | grep '^\[2026-10-20'`
  ```
  [2026-08-24 10:02:46] testing.
  45
  45 for key 'bodacc_sync_queue.bodacc_sync_queue_scan_history_id_siren_unique'
  4 2026-09-28 · 4 09-29 · 4 10-04 · 4 10-06 · 4 10-07 · 4 10-08 · 5 10-09 · 4 10-10 · 4 10-12 · 4 10-13 · 4 10-20
  liquidation start=0 fetched=100 total=6128 inserted=100 · sauvegarde start=0 fetched=100 total=120 inserted=98 · sauvegarde start=100 fetched=20 inserted=19
  2026-10-20 liquidation start=100 · redressement start=0 · procédure collective start=0 · jugement start=0   (1062)
  ```
- Ce code date du 2026-04-07 (6d7ffba). En dev, la moyenne de SIREN détectés par scan passe de 5619 (2026-03) à 2158 (2026-04), puis 432, 467, 497 et 411 de 2026-05 à 2026-08 (code, dev). Que ces lignes antérieures au 2026-08-17 viennent de la prod est supposé (copie de prod, voir Q7) ; que la prod soit tronquée de même est supposé (même code, journaux de prod non lus).
  `git log --format='%h %ad %s' --date=short -- app/Console/Commands/ScanBodaccCommand.php | grep 6d7ffba` ; `echo "SELECT DATE_FORMAT(started_at,'%Y-%m') mois, COUNT(*), ROUND(AVG(sirens_detected)), SUM(companies_synced) FROM scan_histories GROUP BY mois;" | DEV`
  ```
  6d7ffba 2026-04-07 refacto: methode de scan du bodacc revu de la mémoir pour une meilleur gestion
  2026-03 24 5619 97115 · 2026-04 30 2158 64744 · 2026-05 30 432 12912 · 2026-06 30 467 14022 · 2026-07 31 497 15420 · 2026-08 23 411 9457 · 2026-10 9 415 3736
  ```
- Ce que publie le BODACC sur la semaine du 2026-10-13 : `liquidation` 6128, `redressement` 1165, `sauvegarde` 120, `jugement` 5375 (réponses enregistrées par l'agent B ; non relancées). Le chiffre de A pour `procédure collective`, 6062, n'a pas de réponse conservée (supposé : non vérifiable sans appel réseau).
  `for f in liquidation redressement sauvegarde jugement; do grep -o '"nhits": *[0-9]*' <scratchpad>/api/nhits_$f.json; done` ; `grep -o '"q": *"[^"]*"' <scratchpad>/api/nhits_liquidation.json`
  ```
  6128  1165  120  5375
  "q": "(liquidation) AND dateparution >= 2026-10-13"
  ```
- **Plafond de 50 annonces par SIREN, sans tri** : la requête demande 50 lignes sans ordre ; sur l'échantillon enregistré par A, l'API annonce 51 résultats, en rend 50 dans un ordre de dates quelconque (code ; réponse non relancée). En dev, hors entreprise 7, 8 entreprises ont exactement 50 annonces et une en a 52 (dev).
  `jq -r '.nhits, (.records|length), ([.records[].fields.dateparution][0:6]|join(" "))' <scratchpad>/api-bodacc/r414572248.json` ; `echo "SELECT CASE WHEN n < 50 THEN '<50' WHEN n = 50 THEN '50' ELSE '>50' END t, COUNT(*), MAX(n) FROM (SELECT company_id, COUNT(*) n FROM bodacc_announcements WHERE company_id <> 7 GROUP BY company_id) x GROUP BY t;" | DEV`
  ```
  51  50  2009-10-21 2019-08-02 2019-01-03 2024-11-21 2022-10-04 2024-06-14
  <50 51306 49 · 50 8 50 · >50 1 52
  ```
- **Une ligne n'est presque jamais réécrite** : `external_id` inclut le contenu, une annonce identique ne change rien, une annonce modifiée crée une autre ligne ; en dev, une seule ligne sur 332321 a `updated_at > created_at` (id 1, réécrite le 2025-12-04 21:13:04), et le dernier `updated_at` des `other` est le 2026-03-08 11:21:10 (code, dev). Écart A/B : aucun, A décrit le mécanisme, B le mesure.
  `echo "SELECT category, SUM(updated_at > created_at), COUNT(*), MAX(updated_at) FROM bodacc_announcements GROUP BY category; SELECT id, company_id, created_at, updated_at FROM bodacc_announcements WHERE updated_at > created_at;" | DEV`
  ```
  other 1 221179 2026-03-08 11:21:10 · NULL 0 31 · liquidation 0 59109 · safeguard 0 5153 · judicial_recovery 0 46849
  1  1  2025-11-30 20:46:02  2025-12-04 21:13:04
  ```
- Une nouvelle annonce d'une entreprise connue n'entre que si son SIREN revient dans la fenêtre de 7 jours d'un scan, ou par une synchronisation à la demande ; `GET /entreprise/{siren}` ne synchronise qu'un SIREN absent (code). Aucune passe `--force` ou de reprise n'existe pour la table (code).
  `sed -n '87,89p' app/Http/Controllers/Company/CompanyController.php` ; `sed -n '16,19p' app/Console/Commands/ScanBodaccCommand.php`
  ```
  87 if (! $company) {   89 … ->sync($siren);
  {--days=7} {--deep} {--limit=}   (aucune option de reprise)
  ```
- Caches : réponses BODACC et INSEE de Saloon, 86400 s ; Analytics 5400 s, réchauffé ; les trois caches « plan de cession » de 1800 s ne sont réchauffés par aucune commande, et `deploy.sh` vide le cache puis ne lance que les `*:warm` (code).
  `grep -n -A2 'function cacheExpiryInSeconds' app/Http/Integrations/Insee/InseeConnector.php` ; `git grep -l 'class Warm' app/Console/Commands` ; Read `deploy.sh` l.143 et 180
  ```
  26 return 86400;
  WarmAdminStatusCommand, WarmAnalyseSectorielleCommand, WarmAnalyticsCommand, WarmCarteCommand, WarmDashboardCommand, WarmMarcheCommand
  143 php artisan optimize:clear   180 WARMS=$(… grep -E ':warm(-|$)')
  ```
- Le calcul à froid du jeu « plan de cession » lit toute la table : 2,13 s en dev (2,61 s chez B, environ 2,6 s chez A avec `docker exec`) (dev).
  `echo "EXPLAIN SELECT COUNT(*) FROM bodacc_announcements ba LEFT JOIN companies c ON c.id = ba.company_id AND c.deleted_at IS NULL WHERE ba.content LIKE '%plan de cession%'; SET profiling=1; <même SELECT>; SHOW PROFILES;" | DEV`
  ```
  ba  ALL  NULL  320981 rows  Using where
  506
  1  2.13400325
  ```

## Q6 — Historique

- **2025-11-30, dc61a2e** : la première version prenait `external_id` dans `$a['id']` (code). Qu'elle n'ait rien écrit est supposé (lecture en tableau d'un objet DTO ; toutes les lignes ont un `external_id` de 32 caractères, Q2).
  `git show dc61a2e:app/Repository/CompanyRepository.php | grep -n "external_id"`
  ```
  31: ['external_id' => $a['id'] ?? null],
  ```
- **2025-11-30, cc037a5 et 0fc3a1d (21:47 +0100)** : `external_id = md5(type.date.content)`, `content = fields['texte']` et `journal = fields['journal']`, deux champs que le jeu de données n'a pas (code). Trace : 31 lignes de l'entreprise id 2, créées le 2025-11-30 entre 21:05:17 et 21:05:18, sans `category`, `announcement_type`, `journal` ni `content`, jamais resynchronisées (dev).
  `git show 0fc3a1d:app/DTO/Bodacc/BodaccAnnouncementDto.php | grep -n -E "texte|journal"` ; `echo "SELECT a.category, a.title, a.announcement_type, a.company_id, c.last_synced_at, COUNT(*), MIN(a.id), MAX(a.id), MIN(a.created_at), MAX(a.created_at) FROM bodacc_announcements a JOIN companies c ON c.id = a.company_id WHERE a.content IS NULL OR a.category IS NULL GROUP BY 1,2,3,4,5;" | DEV`
  ```
  22: content: $fields['texte'] ?? null,   23: journal: $fields['journal'] ?? null,
  NULL   annonce NULL    2 NULL                31  2  32  2025-11-30 21:05:17  2025-11-30 21:05:18
  other  annonce annonce 1 2025-12-04 21:13:04  1  1   1  2025-11-30 20:46:02  2025-11-30 20:46:02
  other  annonce annonce 3 2025-12-05 17:11:42  3 33  35  2025-12-04 21:14:35  2025-12-04 21:14:35
  ```
- **2025-12-04, 1682026 (21:30:40 UTC)** : qualification (`category`, `is_collective_procedure`), contenu en quatre segments, `journal = parution`, et **toutes** les familles d'avis stockées, `other` compris (code). Trace : l'id 1 requalifié `other` à 21:13:04 et les ids 33 à 35 créés `other` à 21:14:35, tous sans `content` ; l'entreprise 3 a reçu à 21:18:31 trois copies avec `content`, sous d'autres `external_id` ; l'entreprise au SIREN vide est créée à 21:18:48 (dev). Tous ces horodatages précèdent le commit : le code exécuté n'était pas encore celui du commit (supposé).
  `git log -1 --format='%h %ad' --date=iso 1682026` ; `echo "SELECT a.company_id, SUM(a.content IS NULL), SUM(a.content IS NOT NULL), MIN(a.created_at), MAX(a.created_at) FROM bodacc_announcements a WHERE a.company_id IN (1, 3) GROUP BY a.company_id; SELECT id, created_at FROM companies WHERE siren = '';" | DEV`
  ```
  1682026 2025-12-04 22:30:40 +0100
  1  1  0  2025-11-30 20:46:02  2025-11-30 20:46:02
  3  3  3  2025-12-04 21:14:35  2025-12-04 21:18:31
  7  2025-12-04 21:18:48
  ```
- **2025-12-06, cf0a1d7** : ajout de `analyzeJsonContent()` à la qualification, sans effet (Q3) (code).
  `git show cf0a1d7 -- app/Services/Company/CompanyQualifier.php | grep -E '^\+.*analyzeJsonContent'`
  ```
  + $jsonAnalysis = $this->analyzeJsonContent($announcement->content);   + private function analyzeJsonContent(?string $content): string
  ```
- **2025-12-07** : 294 groupes en double sur `(company_id, external_id)`, 588 lignes, toutes créées entre 10:34:50 et 10:40:54, 293 groupes à la même seconde, 24 chez l'entreprise 7. Les scans 20 et 21 démarrent tous deux à 10:40:49, avec les mêmes comptes et sans `completed_at` ; le code de ce jour-là créait la ligne `scan_histories` avant de scanner (dev, code). Écart A/B tranché : la plupart des doublons précèdent le démarrage des scans 20 et 21, le lien que fait A avec ces deux scans n'est pas établi ; la cause reste supposée (synchronisations concurrentes, sans index unique pour les arrêter).
  `echo "SELECT COUNT(*), SUM(n), SUM(company_id = 7), MIN(mn), MAX(mx), SUM(mn = mx) FROM (SELECT company_id, external_id, COUNT(*) n, MIN(created_at) mn, MAX(created_at) mx FROM bodacc_announcements GROUP BY 1, 2 HAVING n > 1) t; SELECT DATE_FORMAT(mn,'%H:%i'), COUNT(*) FROM (…) t GROUP BY 1; SELECT id, started_at, completed_at, sirens_detected, companies_synced FROM scan_histories WHERE id IN (20, 21);" | DEV` ; `git show 2421f44:app/Console/Commands/ScanBodaccCommand.php | grep -n -E "ScanHistory::create|'started_at'|scanRecentProcedures"`
  ```
  294  588  24  2025-12-07 10:34:50  2025-12-07 10:40:54  293
  10:34 24 · 10:35 30 · 10:36 18 · 10:37 9 · 10:38 83 · 10:39 59 · 10:40 71
  20  2025-12-07 10:40:49  NULL  6681  3311
  21  2025-12-07 10:40:49  NULL  6681  3311
  49: $scanHistory = ScanHistory::create([   57: 'started_at' => now(),   (avant 63: $sirens = $scanner->scanRecentProcedures($days);)
  ```
- **Stock `other`** : 221179 lignes, `is_collective_procedure = 0`, créées du 2025-11-30 au 2026-03-08 11:21:10 ; familles d'avis (2e segment de `content`) en dev ci-dessous (dev).
  `echo "SELECT category, SUBSTRING_INDEX(SUBSTRING_INDEX(content, ' | ', 2), ' | ', -1) famille, COUNT(*) FROM bodacc_announcements GROUP BY 1, 2 ORDER BY 1, 3 DESC;" | DEV`
  ```
  other : Dépôts des comptes 132758 · Modifications diverses 40276 · Créations 15740 · Radiations 11769 · Procédures collectives 9509 · Ventes et cessions 7859 · Immatriculations 3183 · Procédures de conciliation 70 · Procédures de rétablissement professionnel 11 · NULL 4
  liquidation : Procédures collectives 52901 · Modifications diverses 3414 · Radiations 1866 · Dépôts des comptes 922 · Immatriculations 2 · Créations 2 · Ventes et cessions 2
  judicial_recovery : Procédures collectives 46820 · Modifications diverses 25 · Radiations 4
  safeguard : Procédures collectives 4523 · Modifications diverses 298 · Dépôts des comptes 273 · Radiations 34 · Créations 20 · Immatriculations 3 · Ventes et cessions 2
  NULL : NULL 31
  ```
- **Mars 2026** : aucun scan du 9 au 12 mars ; les scans du 13 au 18 mars détectent des SIREN mais n'en synchronisent aucun ; la synchronisation reprend le 19 mars, après eccf77e (« correction des bug des scan auto », 2026-03-17 23:25 +0100). Aucune annonce n'est donc créée du 9 au 18 mars (dev, code). Écart A/B tranché : le « poste de dev éteint » de B ne peut couvrir que le 9 au 12 mars ; le lien de la reprise avec eccf77e est supposé.
  `echo "SELECT id, started_at, sirens_detected, companies_synced FROM scan_histories WHERE started_at BETWEEN '2026-03-05' AND '2026-03-22'; SELECT DATE(created_at), COUNT(*) FROM bodacc_announcements WHERE created_at BETWEEN '2026-03-01' AND '2026-03-25 23:59:59' GROUP BY 1;" | DEV`
  ```
  46 2026-03-08 11:21:15 4876 4876 · 47 03-13 7134 0 · 48 03-14 5435 0 · 49 03-15 6549 0 · 50 03-16 5654 0 · 51 03-18 5771 0 · 52 03-19 6428 6420
  2026-03-08 6952 · 2026-03-19 7964   (aucun jour entre les deux)
  ```
- **2026-03-17, 991fffb** : seules les procédures collectives sont gardées (`continue`) ; les mots-clés n'ont pas changé depuis 1682026. Les commits suivants sur le qualificateur touchent `qualifyFromBodacc()` ou le `catch` de `analyzeJsonContent()` (code). Écart A/B tranché : B omettait b4be543, 663fb60 et 9cd6d3b, sans effet sur les mots-clés.
  `git log --format='%h %ad %s' --date=iso -S"if (!\$announcementQualification['is_collective_procedure'])" -- app/Repository/CompanyRepository.php` ; `git log -p --format='COMMIT %h' -- app/Services/Company/CompanyQualifier.php | grep -E "^COMMIT|^[-+]\s*'(liquidation|redressement|continuation|sauvegarde|clôture|procédure)"` ; `for c in b4be543 663fb60 9cd6d3b; do git show $c -- app/Services/Company/CompanyQualifier.php | grep '^@@'; done`
  ```
  991fffb 2026-03-17 19:55:11 +0100 trie des annonces du bodacc
  COMMIT 9cd6d3b · 663fb60 · b4be543 · cf52bc7 (+ 'liquidation' => 3, dans PRIORITY) · cf0a1d7 · 1682026 (+ les 8 mots-clés)
  b4be543 @@ … analyzeJsonContent   663fb60 @@ … qualifyFromBodacc   9cd6d3b @@ … qualifyFromBodacc
  ```
- **SIREN vide** : `?? ''` est dans `InseeDto` depuis sa création (cc037a5, 2025-11-30) ; l'entreprise au SIREN vide (id 7) est créée le 2025-12-04 21:18:48 (code, dev). Écart A/B : B date le code, A la première trace ; les deux dates tiennent.
  `git log --format='%h %ad' --date=iso -S"?? ''" -- app/DTO/Insee/InseeDto.php`
  ```
  cc037a5 2025-11-30 15:33:45 +0100
  ```
- **Créations par mois** (dev) : `other` jusqu'en mars 2026, puis procédures seules ; l'entreprise 7 reçoit de 36 à 53 % des lignes créées de mai à octobre 2026.
  `echo "SELECT DATE_FORMAT(created_at,'%Y-%m') mois, COUNT(*), SUM(category='other'), SUM(is_collective_procedure), SUM(category IS NULL), SUM(company_id = 7), ROUND(100*SUM(company_id = 7)/COUNT(*)) FROM bodacc_announcements GROUP BY mois;" | DEV`
  ```
  2025-11 32 1 0 31 0 0 · 2025-12 190826 160250 30576 0 79080 41 · 2026-01 142 81 61 0 142 100 · 2026-03 94894 60847 34047 0 20 0
  2026-04 12080 0 12080 0 1765 15 · 2026-05 6513 0 6513 0 3055 47 · 2026-06 7692 0 7692 0 3822 50 · 2026-07 8598 0 8598 0 4188 49
  2026-08 6119 0 6119 0 3232 53 · 2026-09 1659 0 1659 0 601 36 · 2026-10 3766 0 3766 0 1796 48
  ```

## Q7 — Mesures de prod

- 342953 lignes, 224,86 Mo ; `title`, `date`, `company_id`, `external_id` renseignés partout ; `announcement_type` et `category` 342922 (31 manquants) ; `journal` et `content` 342918 (35 manquants) ; `date` du 2008-01-02 au 2026-10-18 ; `created_at` du 2025-11-30 20:46:02 au 2026-10-19 09:30:20 ; `updated_at` à partir du 2025-11-30 21:05:17 (prod).
  `grep '^bodacc_announcements' database/audit/mesures-prod-2026-10-20.txt`
  ```
  {"lignes":342953,"taille_mo":224.86,"colonnes":{…"announcement_type":342922,"journal":342918,…"category":342922,"content":342918,"date":342953,…},"dates":{"date":["2008-01-02","2026-10-18"],"created_at":["2025-11-30 20:46:02","2026-10-19 09:30:20"],"updated_at":["2025-11-30 21:05:17","2026-10-19 09:30:20"]}}
  ```
- Catégories (complément, 343052 lignes) : `other` 221179 (64,5 %), `liquidation` 64059, `judicial_recovery` 51887, `safeguard` 5896, sans catégorie 31 ; aucune annonce sans entreprise ; 7049 annonces ont dans `bodacc_scan` une ligne hors cession de même SIREN et même date (`other` 5206, `liquidation` 1749, `safeguard` 80, `judicial_recovery` 14), 1291 de plus ne recouvrent qu'une cession ; côté `bodacc_scan`, 8056 lignes sur 1497024 ; `bodacc_scan` ne contient que `cession_fonds`, `modification` et `radiation` (prod).
  `cat database/audit/complement-bodacc-prod.txt`
  ```
  sans_categorie 31 0 0 0 · judicial_recovery 51887 0 14 0 · liquidation 64059 0 1749 1 · other 221179 0 5206 1288 · safeguard 5896 0 80 2 · total 343052 0 7049 1291
  cession_fonds 215530 1258 · modification 641433 3405 · radiation 640061 3393 · total 1497024 8056
  ```
- Le complément compte 99 lignes de plus que la mesure de base : il a été pris après le début du scan de prod de 09:00 UTC et avant son versement à 09:06:51 UTC (prod, code). L'heure exacte est supposée (non notée ; A dit « après », B « pendant » le scan). **Corrigé par la prod du soir** : il a été pris après la dernière écriture du scan, à 09:03:38 UTC : le soir, la table compte toujours 343052 lignes et aucune n'est plus récente (PM1, PM3 de la dernière section) ; « pendant » (B) est infirmé.
  `git log --format='%h %ad %s' --date=iso -- database/audit/mesures-prod-2026-10-20.txt database/audit/complement-bodacc-prod.txt`
  ```
  b961465 2026-10-20 11:06:51 +0200 docs(audit): relever le complément BODACC de la production
  a7d840b 2026-10-20 10:16:43 +0200 docs(audit): relever les mesures de la base de production
  ```
- Une entreprise de prod a un SIREN vide ou NULL : `siren` renseigné sur 411142 lignes pour 411143 ; aucune n'est supprimée (prod). Que ce soit l'entreprise au SIREN vide de dev est supposé (même code) ; le nombre de ses annonces n'est pas mesuré.
  `grep '^companies' database/audit/mesures-prod-2026-10-20.txt | grep -o -E '"lignes":[0-9]+|"siren":[0-9]+|"deleted_at":[0-9]+'`
  ```
  "lignes":411143  "siren":411142  "deleted_at":0
  ```
- La dev est une copie de la prod, enrichie depuis par ses propres crons (supposé : aucune trace de restauration). Indices : même `created_at` minimal des trois tables, même `sirene_entreprises.imported_at`, mêmes comptes `other` (221179) et sans catégorie (31) (dev, prod).
  `echo "SELECT MIN(created_at) FROM bodacc_announcements UNION ALL SELECT MIN(created_at) FROM procedure_timeline UNION ALL SELECT MIN(created_at) FROM difficulty_reasons; SELECT MIN(imported_at), MAX(imported_at) FROM sirene_entreprises;" | DEV` ; `grep -E '^(procedure_timeline|difficulty_reasons|sirene_entreprises)' database/audit/mesures-prod-2026-10-20.txt | grep -o -E '"(created_at|imported_at)":\["[^"]*"'`
  ```
  dev  : 2025-11-30 20:46:02 · 2025-12-07 19:21:17 · 2025-12-07 18:25:22 · imported_at 2026-08-17 14:08:05 / 2026-08-17 14:08:05
  prod : "created_at":["2025-12-07 19:21:17" · "created_at":["2025-12-07 18:25:22" · "imported_at":["2026-08-17 14:08:05"
  ```
- Volume de dev à la mesure : 332321 lignes, dont 325026 créées avant le 2026-08-17 14:08:05 ; dernière création le 2026-10-20 09:05:40 (dev).
  `echo "SELECT COUNT(*), SUM(created_at < '2026-08-17 14:08:05'), MAX(created_at) FROM bodacc_announcements;" | DEV`
  ```
  332321  325026  2026-10-20 09:05:40
  ```
- Ne sont pas mesurés en prod : les annonces de l'entreprise au SIREN vide, les doublons, les familles d'avis, les créations par mois, le jeu « plan de cession » (supposé : seulement connus en dev ; requêtes proposées à la fusion).

## Q8 — Fiabilité

- **221179 lignes `other` (64,5 % en prod)**, hors procédure collective ; cause : l'écrivain du 2025-12-04 au 2026-03-17 stockait toutes les familles (1682026, puis 991fffb), et rien ne les relit ni ne les purge (Q5, Q6) (prod, code). Elles sont exclues de la fiche (R1) mais lues par R4, R5, R10, R11.
  `grep -E '^(other|total)' database/audit/complement-bodacc-prod.txt`
  ```
  other  221179  0  5206  1288
  total  343052  0  7049  1291
  ```
- **31 lignes sans catégorie ni contenu, 4 lignes `other` sans contenu** (prod : 31 et 35 manquants) ; cause : premières versions du DTO et exécution intermédiaire du 2025-12-04 (Q6). Les entreprises 1 et 2 n'ont que ces lignes : `enrich:legifrance` les reprend à chaque passage en `partial` (dev).
  `echo "SELECT company_id, DATE(created_at), status, LEFT(error_message, 36) FROM enrichment_logs WHERE source_type = 'legifrance' AND company_id IN (1, 2) AND created_at >= '2026-10-10';" | DEV`
  ```
  1 et 2 : partial « Aucune annonce BODACC en base pour … » les 2026-10-10, 12, 13, 16, 19 et 20
  ```
- **Entreprise au SIREN vide (id 7)** : `siren ''`, nom `N/A`, non cible, dernière synchronisation le 2026-10-20 09:05:31 ; 97701 annonces (29,4 % des 332321), dont 30783 collectives et 94014 créées avant le 2026-08-17 (28,9 % des 325026) ; 134 des 311 annonces créées le 2026-10-20 depuis 09:00 UTC (dev). Cause : réponse INSEE en erreur non testée (Q3).
  `echo "SELECT id, siren = '', name = 'N/A', source, is_target, created_at, last_synced_at FROM companies WHERE siren = '' OR siren IS NULL; SELECT COUNT(*), SUM(is_collective_procedure), SUM(created_at < '2026-08-17 14:08:05') FROM bodacc_announcements WHERE company_id = 7; SELECT COUNT(*), SUM(company_id = 7) FROM bodacc_announcements WHERE created_at >= '2026-10-20 09:00:00';" | DEV`
  ```
  7  1  1  bodacc  0  2025-12-04 21:18:48  2026-10-20 09:05:31
  97701  30783  94014
  311  134
  ```
- Parmi ses lignes, 63865 (41589 + 22276) ont un `external_id` présent aussi chez une autre entreprise, soit 63841 identifiants distincts (41569 + 22272) ; 33836 n'existent que chez elle, dont 8507 procédures collectives (dev). Écart A/B tranché : 63865 lignes (B), 63841 identifiants (A).
  `echo "SELECT EXISTS (SELECT 1 FROM bodacc_announcements o WHERE o.external_id = a7.external_id AND o.company_id <> 7) ailleurs, a7.is_collective_procedure, COUNT(*), COUNT(DISTINCT a7.external_id) FROM bodacc_announcements a7 WHERE a7.company_id = 7 GROUP BY 1, 2;" | DEV`
  ```
  0 0 25329 25329 · 0 1 8507 8507 · 1 0 41589 41569 · 1 1 22276 22272
  ```
- Ces 8507 procédures citent 4412 SIREN absents de `companies` (7945 annonces), 223 SIREN déjà cibles et 163 présents non cibles ; 57 n'ont pas de SIREN lisible ; 2342 des 4412 sont dans `sirene_entreprises` (dev).
  `DEV < q_c7_siren.sql` : `SELECT CASE … END etat, COUNT(*), COUNT(DISTINCT x.siren_annonce) FROM (SELECT REPLACE(JSON_UNQUOTE(JSON_EXTRACT(SUBSTRING_INDEX(a.content, ' | ', -1), '$.personne.numeroImmatriculation.numeroIdentification')), ' ', '') siren_annonce FROM bodacc_announcements a WHERE a.company_id = 7 AND a.is_collective_procedure = 1 AND JSON_VALID(SUBSTRING_INDEX(a.content, ' | ', -1)) AND NOT EXISTS (SELECT 1 FROM bodacc_announcements b WHERE b.external_id = a.external_id AND b.company_id <> 7)) x LEFT JOIN companies c ON c.siren = x.siren_annonce AND c.deleted_at IS NULL GROUP BY etat;` puis la même avec `LEFT JOIN sirene_entreprises s ON s.siren = x.siren_annonce WHERE c.id IS NULL`
  ```
  entreprise_absente 7945 4412 · entreprise_presente_cible 248 223 · entreprise_presente_non_cible 257 163 · siren_illisible 57 0
  dans_stock_sirene 0 → 2070 · 1 → 2342
  ```
- Chez les autres entreprises, le SIREN de l'entreprise figure dans le contenu de toutes les procédures collectives sauf 4 (dev).
  `DEV < q4.sql` (verdict `siren_entreprise_present` / `absent` selon `LOCATE(c.siren, REPLACE(a.content, ' ', ''))`, par entreprise 7 ou non et par `is_collective_procedure`)
  ```
  0 siren_entreprise_present 1 80264 · 0 siren_entreprise_absent 1 4 · 0 pas_de_siren_dans_contenu 1 60
  1 siren_entreprise_absent 0 66862 · 1 siren_entreprise_absent 1 30759 · 1 pas_de_siren_dans_contenu 0 56 · 1 pas_de_siren_dans_contenu 1 24
  ```
- L'erreur INSEE la plus fréquente serait un refus de débit 429 (supposé : le scan synchronise un SIREN toutes les 500 ms, alors que `bootstrap/app.php` a mesuré 239 rejets 429 sur 300 SIREN à ce rythme et cite une limite de 30 requêtes par minute ; aucune trace ne départage 429, 403 et 404).
  `sed -n '152p;270p' bootstrap/app.php`
  ```
  152 // delay 4500ms = 2 appels INSEE/SIREN sous la limite 30 req/min. ~3,75h.
  270 //      delay=500  → 300 SIREN : 239 rejets 429, 92 succès (1 926/h, 69 % de gaspillage)
  ```
- **Collectives hors famille « Procédures collectives »** : 6867 des 111111 lignes collectives (6,2 %) ; `liquidation` 6208 (Modifications diverses 3414, Radiations 1866, Dépôts des comptes 922, autres 6), `judicial_recovery` 29, `safeguard` 630 ; leur 3e segment est `{"personne"…}`, sans JSON de jugement ; parmi les 3414 modifications classées `liquidation`, 119 contiennent « liquidation amiable » et 124 « amiable » (dev). Cause : mots-clés cherchés en sous-chaîne dans tout le texte (Q3). Écart A/B tranché : le 124 de A compte « amiable », la phrase exacte en donne 119.
  `echo "SELECT category, SUBSTRING_INDEX(SUBSTRING_INDEX(content, ' | ', 2), ' | ', -1) = 'Procédures collectives' pc, SUM(SUBSTRING_INDEX(SUBSTRING_INDEX(content,' | ',3),' | ',-1) LIKE '{\"personne\"%'), COUNT(*) FROM bodacc_announcements WHERE is_collective_procedure = 1 GROUP BY 1, 2; SELECT SUM(content LIKE '%liquidation amiable%'), SUM(content LIKE '%amiable%'), COUNT(*) FROM bodacc_announcements WHERE category = 'liquidation' AND content LIKE '% | Modifications diverses | %';" | DEV`
  ```
  liquidation 0 6208 6208 · liquidation 1 0 52901 · judicial_recovery 0 29 29 · judicial_recovery 1 0 46820 · safeguard 0 630 630 · safeguard 1 0 4523
  119  124  3414
  ```
- Exemples cités par B : les ids 332121, 332127 et 332128 (`liquidation`, Dépôts des comptes ou Modifications diverses) contiennent « en liquidation », l'id 328574 (`safeguard`, Dépôts des comptes) contient « sauvegarde nettoyage » (dev, sans sortir le texte).
  `echo "SELECT id, category, SUBSTRING_INDEX(SUBSTRING_INDEX(content, ' | ', 2), ' | ', -1), LOWER(content) LIKE '%en liquidation%', LOWER(content) LIKE '%sauvegarde nettoyage%' FROM bodacc_announcements WHERE id IN (332121, 332127, 332128, 328574);" | DEV`
  ```
  328574 safeguard Dépôts des comptes 0 1 · 332121 liquidation Dépôts des comptes 1 0 · 332127 liquidation Modifications diverses 1 0 · 332128 liquidation Modifications diverses 1 0
  ```
- Indice en prod : 1843 annonces collectives ont une modification ou une radiation de même SIREN et de même date dans `bodacc_scan` (1749 + 80 + 14) (prod). Que ce soit la même annonce est supposé (comparaison par SIREN et date seulement).
  `cat database/audit/complement-bodacc-prod.txt` (mesure 3a, colonne `en_double`)
  ```
  liquidation 64059 0 1749 · safeguard 5896 0 80 · judicial_recovery 51887 0 14
  ```
- **Procédures collectives sans mot-clé, plus stockées depuis le 2026-03-17** : avant cette date, 9509 annonces de la famille « Procédures collectives » étaient rangées en `other` ; l'annonce 263872, de famille « Procédures collectives », dont la nature contient « plan de cession », est requalifiée `other` par le code actuel, donc sautée (dev, code). Le nombre d'annonces non stockées depuis n'est pas mesurable en base (supposé : elles n'y sont pas).
  `TINKER '$a = App\Models\BodaccAnnouncement::find(263872); $p = explode(" | ", $a->content); echo json_encode(app(App\Services\Company\CompanyQualifier::class)->qualifyAnnouncement($a->announcement_type, $a->content, $p[0], $p[1]));'`
  ```
  {"is_collective_procedure":false,"category":"other"}   (famille : Procédures collectives ; nature contenant « plan de cession » : oui)
  ```
- **Couverture du scan** : moyenne des SIREN détectés par scan passée de 5619 (mars 2026) à 432 (mai 2026) (Q5) ; du 1er au 18 octobre 2026, la table a reçu, en famille « Procédures collectives », 965 annonces rattachées à une entreprise réelle et 910 à l'entreprise 7, quand le BODACC en a publié 13020 (dev ; chiffre BODACC lu dans la réponse enregistrée par B, non relancée). Le planificateur de dev ne tourne pas tous les jours (Q5) : ce n'est pas une mesure de prod.
  `echo "SELECT SUM(company_id <> 7), SUM(company_id = 7) FROM bodacc_announcements WHERE is_collective_procedure = 1 AND content LIKE '% | Procédures collectives | %' AND date BETWEEN '2026-10-01' AND '2026-10-18';" | DEV` ; `jq -r '.nhits, .parameters.q, .parameters.refine.familleavis' <scratchpad>/api/nhits_pc_oct.json`
  ```
  965  910
  13020  dateparution >= 2026-10-01 AND dateparution <= 2026-10-18  collective
  ```
- **Plafond de 50 annonces** : 9 entreprises l'atteignent en dev (Q5) ; son effet sur une procédure récente n'est pas mesuré (supposé).
- **294 groupes en double** sur `(company_id, external_id)` en dev (Q6) ; non mesuré en prod.
- **`title` répète `announcement_type`** sur toutes les lignes où les deux sont renseignés (Q2) (dev).
- **`external_id` partagé entre entreprises** : 63863 identifiants portés par au moins deux entreprises, dont 63841 avec l'entreprise 7 et 22 sans elle (dev). Écart A/B tranché : 63863 groupes multi-entreprises (A) ; le « 63868 groupes partagés » de B compte les identifiants à plus d'une ligne, doublons d'une même entreprise compris. Que les 22 soient des annonces citant plusieurs SIREN est supposé : 3 des 50 annonces de l'échantillon enregistré par A citent deux SIREN dans `registre`.
  `echo "SELECT COUNT(*), SUM(has7), SUM(has7 = 0) FROM (SELECT external_id, COUNT(DISTINCT company_id) nc, MAX(company_id = 7) has7 FROM bodacc_announcements GROUP BY external_id HAVING nc > 1) t; SELECT SUM(has7), SUM(has7 = 0) FROM (SELECT external_id, COUNT(*) n, MAX(company_id = 7) has7 FROM bodacc_announcements GROUP BY external_id HAVING n > 1) t;" | DEV` ; `jq -r '[.records[].fields.registre | split(",") | map(gsub(" ";"")) | unique | length] | group_by(.) | map("\(.[0]) SIREN: \(length)") | join("; ")' <scratchpad>/api-bodacc/r414572248.json`
  ```
  63863  63841  22
  63841  27
  1 SIREN: 47; 2 SIREN: 3
  ```
- **`external_id` dépend du texte JSON** : l'ordre des clés de `jugement` diffère entre l'annonce 382 (2010) et l'annonce 708 (2024) ; un changement de format de l'API créerait un nouvel identifiant pour une même annonce (dev). Que cela ait déjà produit des doublons n'est pas mesuré (supposé).
  `echo "SELECT id, YEAR(date), LOCATE('\"type\"', s), LOCATE('\"famille\"', s), LOCATE('\"nature\"', s), LOCATE('\"date\"', s) FROM (SELECT id, date, SUBSTRING_INDEX(SUBSTRING_INDEX(content,' | ',3),' | ',-1) s FROM bodacc_announcements WHERE id IN (382, 708)) t;" | DEV`
  ```
  382  2010  296   2  30  72
  708  2024    2  21  49  93
  ```
- **`journal` contient le numéro de parution**, 8 caractères sur 332286 lignes, NULL sur 35 ; aucun code ne le lit (Q4) (dev).
  `echo "SELECT LENGTH(journal), COUNT(*) FROM bodacc_announcements GROUP BY 1; SELECT journal, COUNT(*) FROM bodacc_announcements GROUP BY 1 ORDER BY 2 DESC LIMIT 1;" | DEV`
  ```
  NULL 35 · 8 332286
  20250230  3325
  ```
- **Ni l'identifiant de l'annonce, ni son numéro, ni son tribunal ne sont stockés** (Q3) (code).

## Q9 — Conséquences

- **Fiche entreprise, « Annonces BODACC »** : chaque annonce s'intitule `annonce`, `rectificatif` ou `annulation` (Q2) ; pour une procédure collective, dont le contenu a quatre segments, la regex gloutonne `/\{[\s\S]*\}/` prend les deux JSON d'un bloc, `JSON.parse` échoue et seul « Avis initial | Procédures collectives | » s'affiche (code, test sur un contenu réel de dev). 104244 lignes collectives de dev ont ce format (52901 + 46820 + 4523). Le rendu dans un navigateur n'a pas été vu (supposé).
  `sed -n '238,240p;362,364p;396p' resources/js/components/BodaccAnnouncementDisplay.tsx` ; `echo "SELECT content FROM bodacc_announcements WHERE category='liquidation' AND content LIKE '% | Procédures collectives | %' ORDER BY id DESC LIMIT 1;" | <DEV avec -N -B --raw> | docker compose exec -T node node -e '<même regex, JSON.parse, replace>'` ; `echo "SELECT category, SUM(LENGTH(content) - LENGTH(REPLACE(content, ' | ', '')) = 9 AND JSON_VALID(SUBSTRING_INDEX(SUBSTRING_INDEX(content,' | ',3),' | ',-1)) AND JSON_VALID(SUBSTRING_INDEX(content,' | ',-1))) FROM bodacc_announcements WHERE is_collective_procedure = 1 GROUP BY 1;" | DEV`
  ```
  238 const jsonMatch = content.match(/\{[\s\S]*\}/);   240 JSON.parse(jsonMatch[0])   396 content.replace(/\{[\s\S]*\}/, '').trim()
  segments: 4 · parse KO · segment 3 seul : parse OK · affiché: "Avis initial | Procédures collectives |"
  liquidation 52901 · judicial_recovery 46820 · safeguard 4523
  ```
- Le badge « Procédure » s'affiche sur les 6867 collectives de dev qui ne sont pas de la famille « Procédures collectives » (Q8 ; badge en Q4 R1) (dev, code).
- Une entreprise qui a plus de 50 annonces publiées peut en manquer à l'écran (Q5) (supposé : aucune mesure de l'annonce omise).
- **Visite d'un SIREN absent dont l'INSEE échoue** : la synchronisation crée ou met à jour la ligne au SIREN vide sans créer l'entreprise demandée (test), et `show()` affiche l'entreprise que rend la synchronisation, soit l'entreprise 7, nom `N/A`, avec ses 30783 annonces collectives (code, dev). Le chargement réel de la page n'a pas été fait (supposé : il écrirait en base).
  `sed -n '87,93p;118,121p' app/Http/Controllers/Company/CompanyController.php`
  ```
  89 $company = app(CompanySynchronizer::class)->sync($siren);   90 $company->load(['bodaccAnnouncements' => …]);   118 return Inertia::render('EntrepriseDetails', ['company' => $company, …
  ```
- **Cibles absentes** : les 4412 SIREN dont les procédures ne sont rangées que chez l'entreprise 7 n'ont pas de ligne `companies` (Q8) ; aucune page qui lit `companies` (carte, Opportunités, scores, valorisations) ne peut les montrer (dev, code).
- **Graphe Analytics** : il compte toutes les lignes ; sur 24 mois de dev, `other` fait de 29 % (2026-01) à 64 % (2025-11) des lignes de chaque mois jusqu'en 2026-02, 14 % en 2026-03, puis 0 ; l'entreprise 7 fait de 1 % (2026-03) à 54 % (2026-08) ; 2025-12 compte 22582 lignes et 2026-03 15707, contre 2730 à 4558 par mois de 2024-11 à 2025-10 et 1198 en 2026-09 (dev).
  `echo "SELECT DATE_FORMAT(date, '%Y-%m') mois, COUNT(*), ROUND(100*SUM(category='other')/COUNT(*)), ROUND(100*SUM(company_id = 7)/COUNT(*)) FROM bodacc_announcements WHERE date >= NOW() - INTERVAL 24 MONTH GROUP BY mois;" | DEV`
  ```
  2024-11 3246 51 30 · 2025-01 2747 50 28 · 2025-08 2730 59 30 · 2025-10 4558 50 28 · 2025-11 9366 64 41 · 2025-12 22582 43 38
  2026-01 1774 29 12 · 2026-02 6761 43 3 · 2026-03 15707 14 1 · 2026-04 7673 0 22 · 2026-08 2501 0 54 · 2026-09 1198 0 39 · 2026-10 2325 0 47
  ```
- **Module Vendeur, « Annonces officielles »** : 137 des 506 lignes de dev viennent de l'entreprise 7 (`siren ''`, nom `N/A`) ; leur lien vendeur pointe vers `/module-vendeur/vendeurs/`, que la route à 9 chiffres refuse (code ; 404 à l'écran supposé, non chargé) ; 506 lignes pour 422 `external_id` (dev).
  `echo "SELECT COUNT(*), COUNT(DISTINCT ba.external_id), COUNT(DISTINCT c.siren), SUM(c.siren = ''), SUM(ba.category = 'other'), SUM(ba.date < CURDATE() - INTERVAL 2 YEAR), SUM(ba.date < CURDATE() - INTERVAL 5 YEAR) FROM bodacc_announcements ba LEFT JOIN companies c ON c.id = ba.company_id AND c.deleted_at IS NULL WHERE ba.content LIKE '%plan de cession%';" | DEV`
  ```
  506  422  351  137  414  211  75
  ```
- **Badge « Plan de cession ouvert »** (fiche, carte, Opportunités et leur export, fiche vendeur) : 414 des 506 lignes du jeu sont des `other` figés, 211 datent de plus de 2 ans, 75 de plus de 5 ans ; depuis avril 2026, le jeu ne gagne que 2 à 17 lignes par mois, toutes `liquidation` ou `judicial_recovery` ; le SIREN vide est écarté du badge (R7) (dev). Écart A/B tranché : 414 `other` (B), pas 413.
  `echo "SELECT category, COUNT(*) FROM bodacc_announcements WHERE content LIKE '%plan de cession%' GROUP BY 1; SELECT DATE_FORMAT(created_at,'%Y-%m'), category, COUNT(*) FROM bodacc_announcements WHERE content LIKE '%plan de cession%' AND created_at >= '2026-03-01' GROUP BY 1, 2;" | DEV`
  ```
  other 414 · liquidation 71 · judicial_recovery 21
  2026-04 liquidation 11, judicial_recovery 6 · 2026-05 liquidation 2 · 2026-06 2 + 3 · 2026-07 judicial_recovery 3 · 2026-08 4 + 2 · 2026-09 liquidation 3 · 2026-10 judicial_recovery 2
  ```
- **Temps de réponse** : à chaque expiration des caches « plan de cession » (1800 s) et après chaque déploiement, la première requête HTTP qui les lit (`/`, `/entreprise/{siren}`, `/opportunites`, `/api/opportunites`, `/module-vendeur/annonces`) paie la lecture complète de la table, 2,1 à 2,6 s en dev (Q5) (dev, code).
- Indirectement, par `procedure_timeline` et `difficulty_reasons` : timeline, raisons de difficulté, score Reprise et valorisation (voir leurs fichiers de preuves).

## Q10 — Ce que casse la purge des lignes `other`

Relevé du 2026-10-20 vers 20:00 UTC, sur la dev en `SELECT` seulement (`DEV`), au commit `19a0fee` ; le code n'a pas changé depuis `b19208b` (`git diff --stat b19208b HEAD` ne touche que `database/audit`). État de la dev : 332321 annonces, 101732 événements, 45019 raisons, 44780 cibles, comme aux sections précédentes. Les 221179 lignes `other` de dev sont celles de la prod (PM3, section suivante) ; un compte qui mêle d'autres lignes ne vaut que pour la dev. « S » désigne la purge restreinte : les `other` hors famille « Procédures collectives », plus les 31 lignes sans catégorie.

- Une ligne purgée ne revient pas : depuis `991fffb`, l'écrivain saute toute annonce qu'il ne classe pas en procédure collective ; aucune clé étrangère ne pointe vers la table ; aucune sauvegarde de la prod n'existe, la procédure de sauvegarde (#125) étant fermée sans suite (code, GitHub).
  `sed -n '634,637p' app/Repository/CompanyRepository.php` ; `git grep -n -E "on\('bodacc_announcements'\)|constrained\('bodacc_announcements'\)" -- database/migrations; echo "rc=$?"` ; `gh issue view 125 --json state,stateReason --jq '.state + " " + .stateReason'`
  ```
  635 if (!$announcementQualification['is_collective_procedure']) {   636 continue;
  rc=1
  CLOSED NOT_PLANNED
  ```
- Les 9509 `other` de la famille « Procédures collectives » sont des actes de procédure, dont 396 jugements arrêtant un plan de cession ; le JSON du jugement est valide sur toutes (dev).
  ```sql
  SELECT LEFT(JSON_UNQUOTE(JSON_EXTRACT(SUBSTRING_INDEX(SUBSTRING_INDEX(content, ' | ', 3), ' | ', -1), '$.nature')), 60) nature, COUNT(*)
  FROM bodacc_announcements WHERE category = 'other' AND content LIKE '% | Procédures collectives | %'
    AND JSON_VALID(SUBSTRING_INDEX(SUBSTRING_INDEX(content, ' | ', 3), ' | ', -1)) GROUP BY nature ORDER BY 2 DESC LIMIT 12;
  SELECT COUNT(*), SUM(JSON_VALID(SUBSTRING_INDEX(SUBSTRING_INDEX(content, ' | ', 3), ' | ', -1))) FROM bodacc_announcements
  WHERE category = 'other' AND content LIKE '% | Procédures collectives | %';
  ```
  ```
  Dépôt de l'état des créances 6583 · Jugement d'interdiction de gérer 605 · Jugement de faillite personnelle 453 · Autre jugement et ordonnance 400
  Jugement arrêtant un plan de cession 396 · Dépôt de l'état des créances et du projet de répartition 373 · Dépôt du projet de répartition 259
  Dépôt de l'état de collocation 125 · Dépôt de l'état des créances Loi de 1985 71 · Jugement modifiant la date de cessation des paiements 39 · …
  9509  9509
  ```
- Poids du texte : les `other` hors « Procédures collectives » portent 99,02 Mo de `content`, celles de cette famille 8,06 Mo, le reste de la table 113,06 Mo (dev).
  `echo "SELECT CASE WHEN category = 'other' AND content LIKE '% | Procédures collectives | %' THEN 'other_famille_pc' WHEN category = 'other' THEN 'other_hors_pc' ELSE 'reste' END g, COUNT(*), ROUND(SUM(LENGTH(content)) / 1048576, 2) FROM bodacc_announcements GROUP BY g;" | DEV`
  ```
  other_famille_pc 9509 8.06 · other_hors_pc 211670 99.02 · reste 111142 113.06
  ```
- Entreprises selon leurs annonces : 6534 n'ont que des `other`, aucune cible, dont 190 ont une chronologie et 22 des raisons ; 14907 ont des procédures et des `other` (14906 cibles et l'entreprise au SIREN vide) (dev).
  ```sql
  SELECT CASE WHEN x.n_coll > 0 AND x.n_other > 0 THEN 'collectives_et_other' WHEN x.n_coll > 0 THEN 'collectives_seules'
              WHEN x.n_other > 0 AND x.n_null = 0 THEN 'other_seules' WHEN x.n_other > 0 THEN 'other_et_sans_categorie' ELSE 'sans_categorie_seules' END composition,
         COUNT(*), SUM(c.is_target = 1), SUM(c.siren = '' OR c.siren IS NULL), SUM(x.n_other),
         SUM(EXISTS (SELECT 1 FROM procedure_timeline p WHERE p.company_id = x.company_id AND p.deleted_at IS NULL)),
         SUM(EXISTS (SELECT 1 FROM difficulty_reasons d WHERE d.company_id = x.company_id AND d.deleted_at IS NULL)),
         SUM(EXISTS (SELECT 1 FROM opportunity_scores s WHERE s.company_id = x.company_id)),
         SUM(EXISTS (SELECT 1 FROM company_valuations v WHERE v.company_id = x.company_id))
  FROM (SELECT company_id, SUM(is_collective_procedure = 1) n_coll, SUM(category = 'other') n_other, SUM(category IS NULL) n_null
        FROM bodacc_announcements GROUP BY company_id) x JOIN companies c ON c.id = x.company_id GROUP BY composition;
  ```
  ```
  composition            entreprises cibles siren_vide lignes_other timeline raisons score valorisation
  collectives_et_other   14907       14906  1          171606       14905    14902   14906 8442
  collectives_seules     29874       29874  0          0            29833    26009   28854 16532
  other_seules           6534        0      0          49573        190      22      0     2288
  sans_categorie_seules  1           0      0          NULL         0        0       0     1
  ```
- **Purge complète, lecteurs** (dev) : le jeu « plan de cession » perd 414 de ses 506 lignes, dont 413 de la famille « Procédures collectives », et 277 des 350 SIREN qui portent le badge le perdent (276 cibles) ; le graphe Analytics perd 0 ligne sur 6 mois, 22249 sur 86654 (25,7 %) sur 12 mois, 41446 sur 127596 (32,5 %) sur 24 mois, les `other` étant datées du 2008-01-02 au 2026-03-08 ; chez 2992 des 44928 entreprises à chronologie, le tribunal et le RG de la fiche viennent d'une `other`, l'annonce à contenu la plus récente (2802 ont aussi une procédure).
  ```sql
  SELECT ba.category, SUBSTRING_INDEX(SUBSTRING_INDEX(ba.content, ' | ', 2), ' | ', -1) famille, COUNT(*), SUM(c.siren = '')
  FROM bodacc_announcements ba LEFT JOIN companies c ON c.id = ba.company_id AND c.deleted_at IS NULL WHERE ba.content LIKE '%plan de cession%' GROUP BY 1, 2;
  SELECT COUNT(*), SUM(n_non_other = 0), SUM(n_non_other = 0 AND cible = 1)
  FROM (SELECT c.siren, MAX(c.is_target) cible, SUM(ba.category IS NULL OR ba.category <> 'other') n_non_other FROM bodacc_announcements ba
        JOIN companies c ON c.id = ba.company_id AND c.deleted_at IS NULL WHERE ba.content LIKE '%plan de cession%' AND c.siren <> '' GROUP BY c.siren) t;
  SELECT w.mois, COUNT(a.id), SUM(a.category = 'other'), SUM(a.company_id = 7) FROM (SELECT 6 mois UNION ALL SELECT 12 UNION ALL SELECT 24) w
  JOIN bodacc_announcements a ON a.date >= NOW() - INTERVAL w.mois MONTH GROUP BY w.mois;
  SELECT MIN(date), MAX(date) FROM bodacc_announcements WHERE category = 'other';
  SELECT COUNT(*), SUM(x.cat = 'other'), SUM(x.cat = 'other' AND x.n_coll > 0)
  FROM (SELECT p.company_id, (SELECT a.category FROM bodacc_announcements a WHERE a.company_id = p.company_id AND a.content IS NOT NULL ORDER BY a.date DESC, a.id DESC LIMIT 1) cat,
               (SELECT COUNT(*) FROM bodacc_announcements a WHERE a.company_id = p.company_id AND a.is_collective_procedure = 1) n_coll
        FROM (SELECT DISTINCT company_id FROM procedure_timeline WHERE deleted_at IS NULL) p) x;
  ```
  ```
  liquidation Procédures collectives 71 (11 SIREN vide) · judicial_recovery Procédures collectives 21 (7) · other Procédures collectives 413 (119) · other Modifications diverses 1 (0)
  350  277  276
  6 mois 22528 0 10860 · 12 mois 86654 22249 25452 · 24 mois 127596 41446 36984
  2008-01-02  2026-03-08
  44928  2992  2802
  ```
- **Purge restreinte S, lecteurs** (dev) : le jeu « plan de cession » perd 1 ligne ; le graphe perd 0, 17789 (20,5 %) et 34891 (27,3 %) lignes sur 6, 12 et 24 mois ; le tribunal et le RG changent de source pour 737 entreprises ; 6489 entreprises, aucune cible, n'auraient plus d'annonce et sortiraient de la sélection des deux enrichisseurs (`whereHas('bodaccAnnouncements')`) : 170 ont une chronologie, 2 des raisons, 2269 une valorisation ancienne.
  ```sql
  -- S : (category = 'other' AND (content IS NULL OR content NOT LIKE '% | Procédures collectives | %')) OR category IS NULL
  SELECT w.mois, COUNT(a.id), SUM(<a dans S>) FROM (SELECT 6 mois UNION ALL SELECT 12 UNION ALL SELECT 24) w JOIN bodacc_announcements a ON a.date >= NOW() - INTERVAL w.mois MONTH GROUP BY w.mois;
  SELECT COUNT(*), SUM(c.is_target = 1), SUM(EXISTS (… procedure_timeline …)), SUM(EXISTS (… difficulty_reasons …)), SUM(EXISTS (… company_valuations …))
  FROM (SELECT company_id, SUM(NOT <dans S>) restantes FROM bodacc_announcements GROUP BY company_id) x JOIN companies c ON c.id = x.company_id WHERE x.restantes = 0;
  -- tribunal et RG : même requête que plus haut, en comptant l'annonce la plus récente si elle est dans S ; plan de cession : SUM(<dans S>) sur le LIKE
  ```
  ```
  6 mois 22528 0 · 12 mois 86654 17789 · 24 mois 127596 34891
  6489  0  170  2  2269
  44928  737
  1
  ```
- **Purge complète, `procedure_timeline`** (dev) : 2370 des 101732 événements (839 entreprises) n'ont à leur date que des annonces `other`, tous créés avant la copie : 693 ouvertures, 1600 plans, 70 clôtures, 7 autres, aucun jugement ; 1861 viennent seulement d'annonces hors « Procédures collectives », 509 de cette famille ; chez 161 cibles, toutes notées, le dernier événement, que retient le critère « Fraîcheur », est de ceux-là.
  ```sql
  SELECT t.source, COUNT(*), COUNT(DISTINCT t.company_id), SUM(t.created_at >= '2026-08-17 14:08:05'), SUM(t.event_type LIKE '%judgment'),
         SUM(t.event_type = 'plan_adoption'), SUM(t.event_type = 'procedure_closure'), SUM(t.event_type = 'procedure_opening')
  FROM (SELECT pt.company_id, pt.event_type, pt.created_at,
          CASE WHEN EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = pt.company_id AND a.date = pt.event_date AND a.is_collective_procedure = 1) THEN '1_collective_ce_jour'
               WHEN EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = pt.company_id AND a.date = pt.event_date AND a.category = 'other') THEN '2_other_seul_ce_jour'
               ELSE '3_autre' END source
        FROM procedure_timeline pt WHERE pt.deleted_at IS NULL) t GROUP BY t.source;
  -- famille des annonces other de la date (« pc_seulement », « pc_et_autres », « hors_pc »), par type ; dernier événement des cibles (même CASE sur MAX(event_date))
  ```
  ```
  1_collective_ce_jour 99362 44738 4326 78245 10835 10266 16
  2_other_seul_ce_jour 2370  839   0    0     1600  70    693
  hors_pc : ouverture 519, clôture 40, conversion 3, plan 1296, fin de plan 3 · pc_seulement : ouverture 174, clôture 30, plan 301, fin de plan 1 · pc_et_autres : plan 3
  cibles : dernier événement d'une collective 44577 · d'une other seule 161 (161 notées) · sans chronologie 42
  ```
- **Purge restreinte S, `procedure_timeline`** (dev) : 1861 événements de 509 entreprises n'auraient plus d'annonce à leur date (519 ouvertures, 1296 plans, 40 clôtures, 6 autres) ; 170 entreprises, aucune cible, n'auraient plus d'événement s'ils sont supprimés ; chez 9 cibles, le dernier événement est de ceux-là.
  ```sql
  SELECT COUNT(*), COUNT(DISTINCT t.company_id), SUM(t.event_type = 'procedure_opening'), SUM(t.event_type = 'plan_adoption'), SUM(t.event_type = 'procedure_closure')
  FROM (SELECT pt.company_id, pt.event_type FROM procedure_timeline pt WHERE pt.deleted_at IS NULL
          AND NOT EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = pt.company_id AND a.date = pt.event_date AND NOT <a dans S>)) t;
  -- entreprises dont tous les événements sont dans ce cas ; cibles dont le dernier événement l'est
  ```
  ```
  1861  509  519  1296  40   (autres 6)
  170 entreprises, 0 cible
  9
  ```
- **`difficulty_reasons`** (dev) : l'extrait de la génération par catégorie recopie le type d'avis et la famille de l'annonce source (« Sauvegarde | Avis initial | Modifications diverses | ») ; 22 raisons (19 de cette génération, 3 de la génération par mots-clés) appartiennent à des entreprises sans procédure ; par la famille de l'extrait, 23 `insolvency` à 0,80 (famille « Procédures collectives ») et 6 `debt_burden` à 0,75 (« Modifications diverses ») n'ont qu'une `other` pour source possible ; 3 raisons par mots-clés ne se trouvent que dans des `other` ; avec S, 6 raisons, dont 4 chez des cibles, perdraient toute source.
  ```sql
  SELECT reason, confidence, LEFT(source_excerpt, 75) FROM difficulty_reasons WHERE source_type = 'bodacc' AND id IN (SELECT MIN(id) FROM difficulty_reasons WHERE source_type = 'bodacc' GROUP BY reason, confidence);
  SELECT d.source_type, COUNT(*), SUM(c.is_target = 1) FROM difficulty_reasons d JOIN companies c ON c.id = d.company_id
  WHERE d.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = d.company_id AND a.is_collective_procedure = 1) GROUP BY 1;
  -- génération par catégorie : famille = TRIM(TRAILING ' |' FROM SUBSTRING_INDEX(SUBSTRING_INDEX(source_excerpt, ' | ', 3), ' | ', -1)) ; annonce candidate = même entreprise,
  -- même famille, règle de la raison (catégorie liquidation, judicial_recovery ou safeguard ; « sauvegarde », « cessation » ou montant en euros dans le texte)
  -- génération par mots-clés : mots-clés de la raison (LegifranceService::DIFFICULTY_KEYWORDS) cherchés dans les annonces collectives, puis dans les other
  ```
  ```
  Liquidation judiciaire | Avis initial | Modifications diverses | · Sauvegarde | Avis initial | Modifications diverses | · Dette: 200000 euros | Avis initial | …
  bodacc 19 0 · bodacc_local 3 0
  bodacc : insolvency 0.80 89 → collective possible 66, other seule 23 (6 cibles) · debt_burden 0.75 6 → other seule 6 (4 cibles) · insolvency 0.95, liquidity_crisis 0.90, debt_burden 0.85 → collective possible 13678, 6401, 654
  bodacc_local : insolvency 0.95 23831 et 0.75 335 → toutes dans une collective · debt_burden 0.75 14 → 13 + 1 other seule · debt_burden 0.95 11 → 9 + 2 other seule
  avec S : bodacc 6 (4 cibles) · bodacc_local 0
  ```
- Scores, valorisations, caches et crons (code) : ni `enrich:boamp` ni `enrich:legifrance` ne suppriment ou ne recalculent une ligne (Q5 de leurs fichiers), donc la purge laisse événements et raisons en place ; le score ne relit chronologie et raisons qu'à un calcul forcé, que rien ne planifie ; la valorisation relit les raisons chaque nuit ; caches : `analytics.timeline.v1.{6,12,24}` (5400 s, réchauffés toutes les 30 min par `analytics:warm`), `vendeur.annonces_base.v2`, `vendeur.plan_cession_sirens.v1`, `vendeur.plan_cession_by_dept.v2` (1800 s, sans réchauffage) ; crons qui écrivent ou lisent la table : `bodacc:scan` (11:00), `enrich:boamp` (13:00), `enrich:legifrance` (14:00), `analytics:warm` (toutes les 30 min).
  `sed -n '54,57p' app/Console/Commands/CalculateOpportunityScoresCommand.php` ; `sed -n '112p' bootstrap/app.php` ; `grep -n -E "ANALYTICS_TTL =|TTL_SHORT =|VENDEUR_ANNONCES_BASE =|VENDEUR_PLAN_CESSION_(SIRENS|BY_DEPT) =" app/Support/CacheKeys.php` ; `grep -n -E "command\('(bodacc:scan|enrich:boamp|enrich:legifrance|analytics:warm)'\)" bootstrap/app.php`
  ```
  55 if (!$this->option('force')) {   56 $query->doesntHave('opportunityScore');
  112 $schedule->command('valuation:calculate --only-targets --force --no-interaction')
  132 VENDEUR_PLAN_CESSION_SIRENS · 134 VENDEUR_PLAN_CESSION_BY_DEPT · 136 VENDEUR_ANNONCES_BASE · 245 TTL_SHORT = 1800 · 251 ANALYTICS_TTL = 5400
  219 bodacc:scan · 349 analytics:warm · 403 enrich:boamp · 414 enrich:legifrance
  ```

## Mesures de production du 2026-10-20 (soir)

Prod : `database/audit/complement-annonces-prod.txt`, sortie de `database/audit/complement-annonces.sql`, prise le 2026-10-20 entre 20:25 et 21:41 (heure de Paris) et versée par `19a0fee` ; dev : la même requête le soir même, `<scratchpad>/complement-annonces-dev.txt`. La dev a été restaurée depuis la prod le 2026-08-17 à 15:00 UTC (consigne de l'utilisateur) ; la borne `2026-08-17 14:08:05` des requêtes revient au même, aucune ligne des trois tables n'ayant été créée entre 14:08:05 et 15:00 UTC (dev). Les mentions « non mesuré en prod » des sections précédentes datent du matin : les mesures ci-dessous les remplacent.
  `echo "SELECT (SELECT COUNT(*) FROM bodacc_announcements WHERE created_at BETWEEN '2026-08-17 14:08:05' AND '2026-08-17 15:00:00'), (SELECT COUNT(*) FROM procedure_timeline WHERE created_at BETWEEN '2026-08-17 14:08:05' AND '2026-08-17 15:00:00'), (SELECT COUNT(*) FROM difficulty_reasons WHERE created_at BETWEEN '2026-08-17 14:08:05' AND '2026-08-17 15:00:00'), (SELECT MAX(created_at) FROM bodacc_announcements WHERE created_at < '2026-08-17 15:00:00'), (SELECT MIN(created_at) FROM bodacc_announcements WHERE created_at >= '2026-08-17 15:00:00');" | DEV`
  ```
  0  0  0  2026-08-16 09:01:15  2026-08-18 09:00:13
  ```

- **PM1, entreprise au SIREN vide** : prod `id 7 · créée le 2025-12-04 21:18:48 · synchronisée le 2026-10-20 09:03:38 · 102033 annonces · 35115 collectives · 8019 créées depuis le 2026-08-17` ; dev `97701 · 30783 · 3687`, synchronisée à 09:05:31. Confirmé et aggravé : c'est bien l'id 7 en prod (supposé en Q7), qui porte 29,7 % des 343052 lignes et 28,8 % des 121842 procédures ; 102033 − 8019 = 94014, le compte de dev d'avant la copie (Q8).
  `grep -h '^PM1' database/audit/complement-annonces-prod.txt <scratchpad>/complement-annonces-dev.txt`
  ```
  prod  PM1  7  2025-12-04 21:18:48  2026-10-20 09:03:38  102033  35115  8019  2025-12-04 21:18:48  2026-10-20 09:03:38
  dev   PM1  7  2025-12-04 21:18:48  2026-10-20 09:05:31  97701   30783  3687  2025-12-04 21:18:48  2026-10-20 09:05:15
  ```
- **PM2, doublons** : prod et dev identiques, `294 groupes · 588 lignes · 294 en trop · 293 à la même seconde · du 2025-12-07 10:34:50 au 10:40:54`. Confirmé en prod. En dev, 88 de ces groupes sont des procédures (80 `liquidation`, 8 `judicial_recovery`), affichées deux fois sur la fiche, et 206 des `other` ; 24 sont chez l'entreprise 7.
  `grep -h '^PM2' …` ; `echo "SELECT a.category, COUNT(*), SUM(a.company_id = 7) FROM (SELECT company_id, external_id, MIN(category) category FROM bodacc_announcements GROUP BY company_id, external_id HAVING COUNT(*) > 1) a GROUP BY a.category;" | DEV`
  ```
  prod et dev  PM2  294  588  294  293  2025-12-07 10:34:50  2025-12-07 10:40:54
  dev          liquidation 80 (3) · other 206 (20) · judicial_recovery 8 (1)
  ```
- **PM3, catégories et familles d'avis** : confirmé. Les `other` sont identiques en prod et en dev : 221179 lignes, 4 sans contenu, 9509 de la famille « Procédures collectives », 132758 dépôts des comptes, 40276 modifications, 15740 créations, 11769 radiations, 7859 ventes et cessions, 3183 immatriculations, 81 conciliations ou rétablissements, créées du 2025-11-30 20:46:02 au 2026-03-08 11:21:10 (au plus tard le 2026-03-08, et non avant) ; les 31 lignes sans catégorie aussi. Procédures hors famille « Procédures collectives » : prod 7404 des 121842 (6,1 %), soit `liquidation` 6608, `judicial_recovery` 36, `safeguard` 760 ; dev 6867 des 111111 (6,2 %). Procédures de la famille « Procédures collectives », au format à deux JSON que la fiche n'affiche pas (Q9) : prod 114438 (57451 + 51851 + 5136), dev 104244.
  `grep -h '^PM3' database/audit/complement-annonces-prod.txt <scratchpad>/complement-annonces-dev.txt`
  ```
  prod  liquidation 1 64059 0 57451 960 3657 1985 2 2 2 0 · judicial_recovery 1 51887 0 51851 0 31 5 0 0 0 0 · safeguard 1 5896 0 5136 328 362 40 23 4 3 0
  prod  other 0 221179 4 9509 132758 40276 11769 15740 7859 3183 81 2025-11-30 20:46:02 2026-03-08 11:21:10 · sans_categorie 0 31 31
  dev   liquidation 1 59109 0 52901 922 3414 1866 2 2 2 0 · judicial_recovery 1 46849 0 46820 0 25 4 0 0 0 0 · safeguard 1 5153 0 4523 273 298 34 20 2 3 0
  dev   other : identique à la prod · sans_categorie : identique
  ```
- **PM4, créations par mois** : identiques jusqu'en 2026-07 ; ensuite, prod 2026-08 `6998 (3521 chez l'entreprise 7)`, 2026-09 `10161 (4240)`, 2026-10 `5116 (2200)` ; dev `6119 (3232)`, `1659 (601)`, `3766 (1796)`. Confirmé : en prod, l'entreprise 7 reçoit 47, 50, 49, 50, 42 et 43 % des lignes créées de mai à octobre 2026 (dev : 36 à 53 %, Q6).
  `grep -h '^PM4' database/audit/complement-annonces-prod.txt`
  ```
  2026-04 12080 · 1765 · 2026-05 6513 · 3055 · 2026-06 7692 · 3822 · 2026-07 8598 · 4188 · 2026-08 6998 · 3521 · 2026-09 10161 · 4240 · 2026-10 5116 · 2200
  ```
- **PM5, jeu « plan de cession »** : prod `514 lignes · 426 external_id · 358 SIREN, le SIREN vide compris · 0 entreprise retirée · 138 chez l'entreprise 7 · 414 other · 212 de plus de 2 ans · 75 de plus de 5 ans · 46 créées depuis le 2026-04-01` ; dev `506 · 422 · 351 · 0 · 137 · 414 · 211 · 75 · 38`. Confirmé : les 414 `other` sont les mêmes ; la prod a 8 procédures de plus.
  `grep -h '^PM5' database/audit/complement-annonces-prod.txt <scratchpad>/complement-annonces-dev.txt`
  ```
  prod  PM5  514  426  358  0  138  414  212  75  46
  dev   PM5  506  422  351  0  137  414  211  75  38
  ```
- **PM9, scans par mois** : identiques jusqu'en 2026-07 ; prod 2026-08 `31 scans · 339 SIREN en moyenne · 10520 synchronisations`, 2026-09 `30 · 578 · 17337`, 2026-10 `20 · 766 · 15299` ; dev `23 · 411 · 9457`, `2 · 893 · 1786`, `9 · 415 · 3736`. Confirmé en prod : la chute qui suit le 2026-04-07 (5619 SIREN par scan en mars, 2158 en avril, 432 en mai) dure. La file de prod (M8 de `database/audit/complement-scan-prod.txt`) mesure la troncature de Q5, jusqu'ici supposée en prod : sur les 64 scans depuis la copie, 49 n'ont gardé les SIREN que d'un mot-clé et 15 de deux, jamais plus, et le scan du 2026-10-20 en a gardé 217 (`liquidation` 100, `sauvegarde` 117), comme celui de dev.
  `grep -h '^PM9' database/audit/complement-annonces-prod.txt` ; `awk -F'\t' '$1 ~ /^[0-9]+$/ && $2 ~ /^2026-/ && NF == 11 { n = 0; for (i = 7; i <= 11; i++) if ($i + 0 > 0) n++; c[n]++ } END { for (k in c) print k, c[k] }' database/audit/complement-scan-prod.txt` ; `awk -F'\t' '$1 == "266"' database/audit/complement-scan-prod.txt`
  ```
  prod  2026-03 24 5619 · 2026-04 30 2158 · 2026-05 30 432 · 2026-06 30 467 · 2026-07 31 497 · 2026-08 31 339 · 2026-09 30 578 · 2026-10 20 766
  1 49 · 2 15
  266  2026-10-20  217  0  1  217  100  0  117  0  0
  ```
- **Fin du scan du jour** : la dernière annonce de prod est créée le 2026-10-20 à 09:03:38 UTC (PM1, PM3) et le total du soir, 343052, est celui du complément de 11:05 (heure de Paris) : le complément a été pris après la dernière écriture du scan, pas pendant (Q7, corrigé).
- **AJ1, procédures rangées seulement chez l'entreprise au SIREN vide** : prod `absente 7966 annonces, 4412 SIREN · présente cible 359, 331 · présente non cible 605, 367 · illisible 58` ; dev `7945, 4412 · 248, 223 · 257, 163 · 57`. Confirmé et aggravé : 8988 procédures en prod (8507 en dev), dont 964 manquent à la fiche de 698 entreprises existantes (331 cibles). Doute : le même nombre de SIREN absents des deux côtés, alors que 847 des 4412 de dev sont apparus après la copie ; coïncidence non expliquée, vérifiable en prod en datant ces SIREN.
  `grep -h '^AJ1' database/audit/complement-annonces-prod.txt <scratchpad>/complement-annonces-dev.txt` ; même sous-requête qu'AJ1 sur dev, groupée par SIREN absent avec `SUM(created_at < '2026-08-17 14:08:05')`
  ```
  prod  entreprise_absente 7966 4412 · entreprise_presente_cible 359 331 · entreprise_presente_non_cible 605 367 · siren_illisible 58 0
  dev   entreprise_absente 7945 4412 · entreprise_presente_cible 248 223 · entreprise_presente_non_cible 257 163 · siren_illisible 57 0
  dev   SIREN absents déjà là avant la copie 3565 · apparus après 847 (543 dans sirene_entreprises)
  ```
- **AJ3** (entreprises reprises par les deux enrichisseurs) : voir `procedure_timeline.md` et `difficulty_reasons.md`.

## Recoupement des doublons et de la purge (relecture, 2026-10-20)

Dev, lecture seule : les 294 groupes en double (même `company_id`, même `external_id`) par
catégorie, et combien sont de la famille d'avis « Procédures collectives ».
```
SELECT g.category, COUNT(*), SUM(g.pc) FROM (SELECT company_id, external_id, MIN(category) category,
  MAX(SUBSTRING_INDEX(SUBSTRING_INDEX(content,' | ',2),' | ',-1) LIKE 'Proc_dures collectives') pc
  FROM bodacc_announcements GROUP BY 1,2 HAVING COUNT(*)>1) g GROUP BY 1;
liquidation 80 80 · other 206 17 · judicial_recovery 8 8
```
Des 206 groupes `other`, 189 sont hors famille « Procédures collectives » (déjà dans la purge
restreinte) et 17 de cette famille (à requalifier avant). Non mesuré en prod ; les lignes `other`
et les doublons sont identiques en prod et en dev (PM2, PM3).
