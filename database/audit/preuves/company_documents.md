# company_documents

Preuves fusionnées des relevés A et B (#289, étape 3 de `database/audit/METHODE.md`), 2026-10-22.
`$DB` = `docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, MySQL 8.4.11 ; `SELECT`, `SHOW` et `EXPLAIN` seulement, chaque lot précédé de
`SET SESSION TRANSACTION READ ONLY;`), relancée à la fusion le 2026-10-22 entre 15:44 et 17:45 UTC.
Prod = `database/audit/mesures-prod-2026-10-20.txt` (versionné le 2026-10-20 à 10:16 Paris).
Heures de la base en UTC (`config/app.php:68`). La base de dev est une copie de la prod restaurée
le 2026-08-17 (`bodacc_scan_jobs.md`, Q7).
Table vide en dev comme en prod : les faits portent sur le schéma, le code et l'historique.

## Q1 — Schéma

- Colonnes et index (dev) : `company_id` obligatoire, clé étrangère vers `companies (id)` en
  `ON DELETE CASCADE` (suppression des documents avec l'entreprise) ; `document_type` ENUM (liste
  fermée de valeurs) obligatoire et sans défaut : `financial_statement`, `judgment`, `notice`,
  `act`, `other` ; `title` obligatoire ; `description`, `document_date`, `url`, `file_path`,
  `source` facultatifs ; `created_at`, `updated_at`. Index `company_id`, `document_type`,
  `document_date`. A et B concordent. Schéma de prod non lu (supposé identique : la table de dev
  vient de la restauration du 2026-08-17).
  `echo "SHOW CREATE TABLE company_documents\G" | $DB`
  ```
  `company_id` bigint unsigned NOT NULL,
  `document_type` enum('financial_statement','judgment','notice','act','other') … NOT NULL,
  `title` varchar(255) … NOT NULL,
  `description` text …,
  `document_date` date DEFAULT NULL,
  `url` text …,
  `file_path` varchar(255) … DEFAULT NULL,
  `source` varchar(255) … DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  KEY `company_documents_company_id_index` (`company_id`),
  KEY `company_documents_document_type_index` (`document_type`),
  KEY `company_documents_document_date_index` (`document_date`),
  CONSTRAINT `company_documents_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  ```
- Une seule migration, jamais modifiée, inscrite au lot 4 en dev ; aucune autre migration ne nomme
  la table, et aucune n'a été supprimée ni renommée. Ses commentaires disent l'intention : bilan,
  jugement, avis BOAMP, acte RCS ; `source` parmi Pappers, Infogreffe, Légifrance, BOAMP.
  `git log --follow --format='%h %ad %s' --date=short -- database/migrations/2025_12_07_120004_create_company_documents_table.php` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration LIKE '%company_documents%';" | $DB` ;
  `git grep -l company_documents -- database/migrations` ;
  `git log --all --diff-filter=DR --name-status --format='%h %ad' --date=short -- database/migrations` ;
  `grep -n -E '//' database/migrations/2025_12_07_120004_create_company_documents_table.php | sed -n '2,5p;12p'`
  ```
  4f5c592 2025-12-07 migration et services
  2025_12_07_120004_create_company_documents_table	4
  database/migrations/2025_12_07_120004_create_company_documents_table.php
  b1314a5 2026-09-22
  D	database/migrations/CLAUDE.md
  20:                'financial_statement', // Bilan comptable
  21:                'judgment',           // Jugement de tribunal
  22:                'notice',             // Avis BOAMP
  23:                'act',                // Acte RCS
  37:            $table->string('source')->nullable(); // pappers, infogreffe, legifrance, boamp
  ```
- Compteur `AUTO_INCREMENT` à 1 en dev, lu après un `COUNT(*)` qui ouvre la table (sans lui, le
  compteur vaut `NULL` tant que la table n'a pas été ouverte depuis le démarrage du serveur :
  `rcs_changes_2025.md`, dernière section) : aucune ligne insérée en dev depuis la recréation de la
  table par la restauration du 2026-08-17. A et B concordent.
  TV1 et TV2 de « Mesures de prod manquantes », sur dev (2026-10-22 15:54 UTC)
  ```
  TV1	0	0
  TV2	company_documents	2026-08-17 15:07:38	1
  ```

## Q2 — Modèle

- `app/Models/CompanyDocument.php` : pas de `$table` (Eloquent déduit `company_documents`) ;
  `$fillable` = les 8 colonnes de données ; `$casts` : `document_date` en `date` ; horodatage
  Eloquent actif, comme le schéma (`created_at`, `updated_at`) ; relation `company()` ; ni scope,
  ni `booted()`, ni `SoftDeletes` ; `HasFactory` sans fabrique. Aucun écart de nom avec le schéma.
  Aucun code n'écrit `document_type` : aucune valeur hors ENUM possible. Modèle inchangé depuis sa
  création.
  `grep -n -E "fillable|casts|timestamps|function|SoftDeletes|booted|HasFactory;|protected \\\$table" app/Models/CompanyDocument.php` ;
  `sed -n '13,26p' app/Models/CompanyDocument.php | tr -s ' ' | paste -sd' '` ;
  `ls database/factories | grep -i -c document` ;
  `git log --follow --format='%h %ad' --date=short -- app/Models/CompanyDocument.php`
  ```
  5:use Illuminate\Database\Eloquent\Factories\HasFactory;
  11:    use HasFactory;
  13:    protected $fillable = [
  24:    protected $casts = [
  31:    public function company(): BelongsTo
   protected $fillable = [  'company_id',  'document_type',  'title',  'description',  'document_date',  'url',  'file_path',  'source',  ];   protected $casts = [  'document_date' => 'date',  ];
  0
  4f5c592 2025-12-07
  ```
- Relation inverse `Company::documents()` (HasMany). `Company::booted()` ne touche pas aux
  documents : au retrait d'une entreprise ils restent ; à sa suppression définitive, seule la clé
  étrangère les supprimerait. Fait de A, vérifié.
  `sed -n '16,22p;116,119p' app/Models/Company.php`
  ```
  static::deleting(function (Company $company) {
      // Ne pas cascader : financialData, officers, bodaccAnnouncements (garder pour audit)
      if ($company->isForceDeleting()) {
          $company->difficultyReasons()->withTrashed()->forceDelete();
          $company->procedureTimeline()->withTrashed()->forceDelete();
  public function documents()
  {
      return $this->hasMany(CompanyDocument::class);
  }
  ```

## Q3 — Écrivains

- Aucun écrivain aujourd'hui : ni création, ni mise à jour, ni suppression dans `app`, `routes`,
  `resources/js`, `bootstrap`, `config`, `database` (seeders, fabriques) ou `tests`. Hors du modèle,
  de la migration et de la relation, seuls nomment la table un lecteur (Q4) et un type TypeScript.
  `git grep -n -i -e 'company_documents' -e 'CompanyDocument' -e '->documents()' -e "'documents'" -- app routes resources/js bootstrap config database tests ':!database/audit'`
  ```
  app/Http/Controllers/Company/CompanyEnrichmentController.php:92:        $documents = $company->documents()
  app/Http/Controllers/Company/CompanyEnrichmentController.php:147:            'documents'          => $documents,
  app/Models/Company.php:118:        return $this->hasMany(CompanyDocument::class);
  app/Models/CompanyDocument.php:9:class CompanyDocument extends Model
  database/migrations/2025_12_07_120004_create_company_documents_table.php:14:        Schema::create('company_documents', function (Blueprint $table) {
  database/migrations/2025_12_07_120004_create_company_documents_table.php:53:        Schema::dropIfExists('company_documents');
  resources/js/pages/EntrepriseDetails.tsx:64:interface CompanyDocument {
  resources/js/pages/EntrepriseDetails.tsx:131:    documents: CompanyDocument[];
  ```
- Aucun accès indirect : ni propriété `->documents`, ni `with`, `load`, `has` ou `whereHas` sur la
  relation, ni parcours générique des tables (`information_schema`, `SHOW TABLES`).
  `git grep -n -E -e "->documents\b" -e "with\(\[?[^)]*'documents" -e "load\([^)]*'documents" -e "withCount\([^)]*documents" -e "has\('documents'\)" -e "whereHas\('documents'" -- app routes resources/js bootstrap config database tests ':!database/audit'` ;
  `git grep -n -i -E 'information_schema|SHOW TABLES|SHOW TABLE STATUS|getTables\(|getAllTables|getTableListing|Schema::getTable' -- app routes bootstrap config database/seeders database/factories resources/js; echo "rc=$?"`
  ```
  app/Http/Controllers/Company/CompanyEnrichmentController.php:92:        $documents = $company->documents()
  rc=1
  ```
- Seule suppression possible : la cascade de la clé étrangère, à la suppression définitive d'une
  entreprise par `companies:purge` (le 1er du mois, 03:30 Paris). Sans effet : la table est vide, et
  aucune entreprise n'est retirée en prod (relevé du 2026-10-20) ni en dev.
  `grep -E '^companies\s' database/audit/mesures-prod-2026-10-20.txt | grep -o -E '"deleted_at":[0-9]+'` ;
  `echo "SELECT SUM(deleted_at IS NOT NULL) FROM companies;" | $DB`
  ```
  "deleted_at":0
  0
  ```
- Aucun écrivain dans tout l'historique du code. Les seuls fichiers non documentaires qui ont
  nommé la table ou son modèle sont la migration, le modèle, `Company.php`, deux imports sans appel
  (`BoampService`, `LegifranceService`, Q6), le type TypeScript et la sortie d'audit de prod. Les
  seules écritures jamais rédigées sont dans le document de plan `.claude/DATA_ENRICHMENT_PLAN.md`
  (`$company->documents()->createMany(...)`, dans un enrichissement Pappers prévu), ajouté le
  2025-12-07 (`587bdcc`) et retiré avec son dossier le 2026-02-27 (`0f7bc54`) ; le
  `PappersService` réel n'a jamais extrait de documents. Fait de B (plan) et de A (imports),
  vérifiés.
  `for c in $(git log --all --format=%h -S'CompanyDocument'); do git show --format= "$c" | awk -v c="$c" '/^diff --git/{f=$4} /^[-+].*CompanyDocument/{print c" "f}' | sort -u; done | grep -v -E '\.md$'` ;
  `for c in $(git log --all --format=%h -S'company_documents'); do git show --format= "$c" | awk -v c="$c" '/^diff --git/{f=$4} index($0, "company_documents") && /^[-+]/{print c" "f}' | sort -u; done | grep -v -E '\.md$'` ;
  `for c in 4f5c592 587bdcc 0f7bc54 adf92ce de0ea84; do git show --format= "$c" | awk -v c="$c" '/^diff --git/{f=$4} /^[-+].*(CompanyDocument::|documents\(\)->(create|updateOrCreate|firstOrCreate|insert|save|createMany))/{print c" "f": "substr($0,1,70)}'; done` (les cinq commits que trouve `git log --all -G'CompanyDocument::|documents\(\)->(create|updateOrCreate|firstOrCreate|insert|save|createMany)'`) ;
  `git show "587bdcc:.claude/DATA_ENRICHMENT_PLAN.md" | sed -n '653p;663p'` ;
  `for c in $(git log --all --format=%h -S'extractDocuments'); do git show --format= "$c" | awk -v c="$c" '/^diff --git/{f=$4} /^[-+].*extractDocuments/{print c" "f}' | sort -u; done`
  ```
  b4be543 b/resources/js/pages/EntrepriseDetails.tsx
  de0ea84 b/app/Services/BoampService.php
  de0ea84 b/app/Services/LegifranceService.php
  d833f78 b/app/Services/BoampService.php
  d833f78 b/app/Services/LegifranceService.php
  4f5c592 b/app/Models/Company.php
  4f5c592 b/app/Models/CompanyDocument.php
  a7d840b b/database/audit/mesures-prod-2026-10-20.txt
  4f5c592 b/database/migrations/2025_12_07_120004_create_company_documents_table.php
  4f5c592 b/app/Models/Company.php: +        return $this->hasMany(CompanyDocument::class);
  587bdcc b/.claude/DATA_ENRICHMENT_PLAN.md: +        $company->documents()->createMany($data['documents']);
  587bdcc b/.claude/DATA_ENRICHMENT_PLAN.md: +    return $this->hasMany(CompanyDocument::class);
  0f7bc54 b/.claude/DATA_ENRICHMENT_PLAN.md: -        $company->documents()->createMany($data['documents']);
  0f7bc54 b/.claude/DATA_ENRICHMENT_PLAN.md: -    return $this->hasMany(CompanyDocument::class);
  adf92ce b/TICKETS.md: +aucun `CompanyDocument::create()` n'existe dans le code. `LegifranceS
  adf92ce b/TICKETS.md: +1. Vérifie avec grep dans tout app/ qu'aucun CompanyDocument::create(
  de0ea84 b/TICKETS.md: -aucun `CompanyDocument::create()` n'existe dans le code. `LegifranceS
  de0ea84 b/TICKETS.md: -1. Vérifie avec grep dans tout app/ qu'aucun CompanyDocument::create(
      private function enrichFromPappers(Company $company): void {
          $company->documents()->createMany($data['documents']);
  0f7bc54 b/.claude/DATA_ENRICHMENT_PLAN.md
  587bdcc b/.claude/DATA_ENRICHMENT_PLAN.md
  ```

## Q4 — Lecteurs

- L1 — `CompanyEnrichmentController::show()` lit les 10 derniers documents de l'entreprise par
  `document_date` (`CompanyEnrichmentController.php:92-104`) et les renvoie sous la clé
  `documents` (`:147`), sans `file_path`. Route `GET /api/companies/{company}/enrichment`
  (`routes/company.php:22-24`, `throttle:30,1`, dans le groupe `auth` de `routes/web.php:14,68`),
  appelée par `fetch` à l'ouverture de la fiche entreprise `/entreprise/{siren}`
  (`EntrepriseDetails.tsx:160`). Aucun cache. A et B concordent ; route et limite de débit : faits
  de A, vérifiés.
  `sed -n '92,104p;147p' app/Http/Controllers/Company/CompanyEnrichmentController.php` ;
  `sed -n '22,24p' routes/company.php` ; `sed -n '14p;68p' routes/web.php` ;
  `sed -n 160p resources/js/pages/EntrepriseDetails.tsx` ;
  `grep -c 'Cache::' app/Http/Controllers/Company/CompanyEnrichmentController.php`
  ```
  $documents = $company->documents()
      ->orderBy('document_date', 'desc')
      ->limit(10)
      ->get()
      ->map(fn($doc) => [ 'id' => $doc->id, 'document_type' => $doc->document_type, 'title' => $doc->title,
          'description' => $doc->description, 'document_date' => $doc->document_date, 'url' => $doc->url, 'source' => $doc->source, ]);
  'documents'          => $documents,
  Route::get('/api/companies/{company}/enrichment', [CompanyEnrichmentController::class, 'show'])
      ->middleware('throttle:30,1')
  Route::middleware('auth')->group(function () {
      require __DIR__.'/company.php';
          fetch(`/api/companies/${company.id}/enrichment`)
  0
  ```
- La fiche n'affiche jamais les documents : `documents` n'est que typé (`EntrepriseDetails.tsx:64-66,131`) ;
  la page lit huit autres champs de la réponse, jamais `documents`.
  `git grep -n -E "documents" -- resources/js | cut -c1-80` ;
  `grep -n -o -E "enrichmentData(\?)?\.[a-z_]+" resources/js/pages/EntrepriseDetails.tsx | cut -d: -f2 | sort -u`
  ```
  resources/js/pages/EntrepriseDetails.tsx:131:    documents: CompanyDocument[];
  enrichmentData.contracts_stats
  enrichmentData.difficulty_reasons
  enrichmentData.financial_data
  enrichmentData.officers
  enrichmentData.procedure_timeline
  enrichmentData.public_contracts
  enrichmentData.valuation
  enrichmentData?.enrichment_stats
  ```
- Aucun export, score, valorisation, cache, cron ni page Admin ne la lit. `deploy.sh` ne la nomme
  pas (lu en entier). Il arrête tous les conteneurs (l. 73), relance `app` et `db` seuls (l. 96),
  migre (l. 132), puis rouvre le site et relance `scheduler` et `queue` (l. 168) : aucun ancien
  code ne tourne pendant une migration (ajouté le 2026-10-24, pour le chantier de la fiche).
  `git grep -n -i -E "company_documents|CompanyDocument|documents" -- app/Services/AdminStatusService.php app/Support/CacheKeys.php bootstrap/app.php app/Console; echo "rc=$?"`
  ```
  rc=1
  ```

## Q5 — Fraîcheur

- Aucun cron ne l'écrit ni ne la lit ; aucun cache ne contient ses données (Q3, Q4). L1
  l'interroge à chaque ouverture d'une fiche entreprise, par l'index `company_id`, pour une liste
  toujours vide.

## Q6 — Historique

- 2025-12-07 19:17 Paris : table, modèle et relation `Company::documents()` créés (`4f5c592`), le
  jour du plan qui prévoyait d'y ranger les documents Pappers (`587bdcc`, Q3).
- 2025-12-07 19:38 Paris : `d833f78` ajoute le lecteur L1, et un `use App\Models\CompanyDocument;`
  dans `BoampService` et `LegifranceService`, sans aucun appel. Les deux imports sont retirés le
  2026-03-10 (`de0ea84`).
  `git log -1 --format='%h %ad' --date=iso 4f5c592` ; `git log -1 --format='%h %ad' --date=iso d833f78` ;
  `for f in BoampService LegifranceService; do git show "de0ea84^:app/Services/$f.php" | grep -n -E 'CompanyDocument|documents\('; done` ;
  `git show --format= de0ea84 -- app/Services/BoampService.php app/Services/LegifranceService.php | grep -E '^[-+].*CompanyDocument'`
  ```
  4f5c592 2025-12-07 19:17:57 +0100
  d833f78 2025-12-07 19:38:41 +0100
  7:use App\Models\CompanyDocument;      (BoampService, seule mention)
  7:use App\Models\CompanyDocument;      (LegifranceService, seule mention)
  -use App\Models\CompanyDocument;
  -use App\Models\CompanyDocument;
  ```
- 2026-03-07 : ticket T22 « Supprimer la table `company_documents` (non implémentée) » écrit dans
  `TICKETS.md` (`adf92ce`) : « aucun `CompanyDocument::create()` n'existe dans le code », « La table
  est vide en production ». Il disparaît le 2026-03-10, quand `de0ea84` réécrit `TICKETS.md`, sans
  avoir été fait : migration et modèle existent toujours. A et B concordent ; date de disparition :
  fait de A, vérifié.
  `git show "adf92ce:TICKETS.md" | sed -n '/T22 — Supprimer/,/^\*\*Prompt/p' | head -6` ;
  `for c in adf92ce de0ea84; do git show --format= "$c" -- TICKETS.md | grep -n -E '^[-+]## .*T22 —'; done` ;
  `git show "de0ea84:TICKETS.md" | grep -c -E 'T22|company_documents'`
  ```
  ## MAJEUR — T22 — Supprimer la table `company_documents` (non implémentée)

  **Fichier :** `database/migrations/2025_12_07_120004_create_company_documents_table.php`
  **Problème :** La table `company_documents` est créée et la relation `Company::documents()` existe, mais
  aucun `CompanyDocument::create()` n'existe dans le code. `LegifranceService` et `BoampService` importent
  le modèle sans jamais l'utiliser. La table est vide en production. Elle était prévue pour stocker des URLs
  427:+## MAJEUR — T22 — Supprimer la table `company_documents` (non implémentée)
  105:-## MAJEUR — T22 — Supprimer la table `company_documents` (non implémentée)
  0
  ```
- 2026-03-17 : un ticket de `TICKET.md` demande de créer les interfaces TypeScript
  `CompanyDocument` et `CompanyValuation` d'après les colonnes réelles (`3d63a08`) ; c'est fait le
  2026-04-01 (`b4be543`), à la place de `documents: any[]`, et le ticket est retiré le même jour
  (`663fb60`). Typage seul : aucun rendu n'est ajouté. Origine du type : fait de la fusion.
  `for c in 3d63a08 663fb60; do git show --format= "$c" -- TICKET.md | grep -n -E '^[-+].*CompanyDocument'; done` ;
  `git show --format= b4be543 -- resources/js/pages/EntrepriseDetails.tsx | grep -E '^[-+].*(CompanyDocument|documents)'`
  ```
  157:+Crée les interfaces CompanyDocument et CompanyValuation en te basant sur les colonnes
  345:-Crée les interfaces CompanyDocument et CompanyValuation en te basant sur les colonnes
  +interface CompanyDocument {
  -    documents: any[];
  +    documents: CompanyDocument[];
  ```

## Q7 — Mesures de prod

- Prod, relevé du 2026-10-20 : 0 ligne, 0,06 Mo, toutes les colonnes à 0, dates nulles.
  `grep -E '^company_documents\s' database/audit/mesures-prod-2026-10-20.txt`
  ```
  company_documents	{"lignes":0,"taille_mo":0.06,"colonnes":{"id":0,"company_id":0,"document_type":0,"title":0,"description":0,"document_date":0,"url":0,"file_path":0,"source":0,"created_at":0,"updated_at":0},"dates":{"document_date":[null,null],"created_at":[null,null],"updated_at":[null,null]}}
  ```
- Dev, 2026-10-22 15:54 UTC : 0 ligne, compteur 1 (Q1).
- Compteur de prod non mesuré : TV2. (Corrigé par la prod : 0 ligne et compteur à 1 le 2026-10-24,
  dernière section.)

## Q8 — Fiabilité

- La table est vide parce qu'aucun écrivain n'a jamais existé dans le code (Q3, Q6) : prévue pour
  les documents Pappers (bilans, jugements, avis, actes), elle n'a jamais été remplie. Aucune donnée
  fausse possible, faute de donnée.
- Supposé (compteur de prod non lu ; aucun écrivain dans l'historique ; T22 la disait déjà vide en
  prod le 2026-03-07) : aucune ligne n'a jamais existé en prod ; seule une écriture à la main, sans
  trace, resterait possible. TV2 le dira. (Corrigé par la prod : compteur à 1 le 2026-10-24, TV2 :
  aucune ligne n'a été écrite en prod depuis la création de la table de prod, le 2026-03-12 ; seule
  une écriture suivie d'un `TRUNCATE` à la main ne laisserait pas de trace. Avant le 2026-03-12, le
  supposé demeure : aucun écrivain dans le code, et T22 la disait vide en prod le 2026-03-07.)

## Q9 — Conséquences

- Aucune visible : la clé `documents` de L1 est toujours vide, et la fiche entreprise ne l'affiche
  pas (Q4).
- Effet interne : une requête inutile à chaque ouverture de fiche entreprise (L1) ; un modèle, une
  relation, une migration et un type TypeScript sans usage ; un ticket de suppression écrit le
  2026-03-07, disparu le 2026-03-10 sans avoir été fait, quand `TICKETS.md` est remplacé par une
  liste sur un autre sujet (Q6 ; corrigé le 2026-10-24 d'après la relecture de
  `data_coverage_stats`, erreur 1 : « abandonné » interprétait).
- B listait ici ce que toucherait une suppression de la table : cela relève de Q10, qui viendra
  après ; chacun de ces points est prouvé en Q2, Q3 et Q4.

## Mesures de prod manquantes

Toutes regroupées le 2026-10-22 dans `database/audit/complement-entreprises.sql`, lancée en prod
en une fois (sortie : `database/audit/complement-entreprises-prod.txt`). (Corrigé par la prod : TV
a tourné en prod le 2026-10-24 : dernière section.)

- TV — Compteurs `AUTO_INCREMENT` des deux tables vides de la famille, `company_documents` et
  `data_coverage_stats` : un compteur à 1 dit qu'aucune ligne n'a jamais été écrite depuis la
  création de la table (sous MySQL 8, il survit au redémarrage et aux suppressions ; seul un
  `TRUNCATE` le remet à 1 : `rcs_changes_2025.md`, dernière section). Les `COUNT(*)` de TV1 ouvrent
  d'abord les tables. Proposée par A et par B. Sortie : comptes, date de création, compteurs.
  Testée sur dev le 2026-10-22 à 15:54 UTC ; coût : instantané (0,15 s sur dev, tables vides).
  ```sql
  SET SESSION TRANSACTION READ ONLY;
  SET SESSION information_schema_stats_expiry = 0;
  -- TV1 Lignes des deux tables vides ; ces COUNT(*) ouvrent aussi les tables, sans quoi le compteur
  -- de TV2 vaut NULL tant qu'elles n'ont pas été ouvertes depuis le démarrage du serveur.
  SELECT 'TV1' AS mesure, (SELECT COUNT(*) FROM company_documents) AS lignes_documents,
         (SELECT COUNT(*) FROM data_coverage_stats) AS lignes_couverture;
  -- TV2 Compteur AUTO_INCREMENT et date de création des deux tables.
  SELECT 'TV2' AS mesure, table_name, create_time, auto_increment
  FROM information_schema.tables
  WHERE table_schema = DATABASE() AND table_name IN ('company_documents', 'data_coverage_stats')
  ORDER BY table_name;
  ```
  Sortie de dev (2026-10-22 15:54 UTC) :
  ```
  mesure	lignes_documents	lignes_couverture
  TV1	0	0
  mesure	TABLE_NAME	CREATE_TIME	AUTO_INCREMENT
  TV2	company_documents	2026-08-17 15:07:38	1
  TV2	data_coverage_stats	2026-08-17 15:07:47	1
  ```

## Mesures de production du 2026-10-24

`database/audit/complement-entreprises.sql` (mesures TV1 et TV2), en lecture seule, lancée en prod
le 2026-10-24 de 11:52:55 à 11:54:47 Paris, soit de 09:52:55 à 09:54:47 UTC (heures données par
l'utilisateur) ; sortie `database/audit/complement-entreprises-prod.txt` (`$P2`), versionnée à
11:55:04 Paris (`4f14114`).
`grep -E '^TV[12]\s' $P2` ; `git log -1 --format='%h %ad' --date=iso 4f14114` ;
`git log -1 --format='%h %ad %s' --date=iso cc71b16`
```
TV1	0	0
TV2	company_documents	2026-03-12 22:40:44	1
TV2	data_coverage_stats	2026-03-12 22:40:35	1
4f14114 2026-10-24 11:55:04 +0200
cc71b16 2026-03-12 22:40:49 +0100 maj des fichiers docker pour déploiement en production
```

- TV1 : 0 ligne dans `company_documents` le 2026-10-24, comme au relevé du 2026-10-20 (Q7). Ce
  `COUNT(*)` ouvre aussi la table, ce qui rend le compteur de TV2 lisible.
- TV2 : compteur `AUTO_INCREMENT` à 1. Sous MySQL 8, ce compteur survit au redémarrage et aux
  suppressions ; seul un `TRUNCATE` le remet à 1 (`rcs_changes_2025.md`, dernière section). Aucune
  ligne n'a donc été insérée en prod depuis la création de la table, sauf écriture suivie d'un
  `TRUNCATE` à la main.
- La table de prod n'est pas celle du 2025-12-07 : elle date du 2026-03-12 à 22:40:44, heure du
  serveur de prod (fuseau de `information_schema` non établi : UTC, comme les journaux, ou Paris,
  l'heure tombant alors 5 s avant le commit `cc71b16` de 22:40:49 Paris). Supposé : la base de prod
  a été remise en place ce soir-là sous Docker, avec ses données, le journal de prod gardant des
  lignes du 2025-12-07 (`enrichment_logs.md`, Q7). Avant le 2026-03-12, aucune mesure n'est
  possible : T22 la disait vide en prod le 2026-03-07 (Q6), et aucun écrivain n'a jamais existé
  (Q3).

## Mesures de production du 2026-10-24 (relecture)

`database/audit/complement-entreprises-relecture.sql` (mesure IX2 pour cette table), en lecture
seule, lancée en prod le 2026-10-24 de 13:17:51 à 13:19:15 Paris, soit de 11:17:51 à 11:19:15 UTC
(heures données par l'utilisateur) ; sortie `database/audit/complement-entreprises-relecture-prod.txt`
(`$P3`), versionnée à 13:19:22 Paris (`11c9673`). Sortie de dev de la même requête, du 2026-10-24,
gardée hors dépôt (`$D3`).
`grep -E '^IX2\scompany_documents' $P3` ; `grep -E '^IX2\scompany_documents' $D3` ;
`git log -1 --format='%h %ad' --date=iso 11c9673`
```
IX2	company_documents	0	0.02	0.05	0.00	2026-03-12 22:40:44	0
IX2	company_documents	0	0.02	0.05	0.00	2026-08-17 15:07:38	0   (dev)
11c9673 2026-10-24 13:19:22 +0200
```

- IX2, table : 0 ligne estimée par InnoDB, 0,02 Mo de données et 0,05 Mo d'index (0,06 Mo au
  relevé du 2026-10-20, qui arrondit la somme), aucune place libre dans le fichier, aucune version
  de ligne laissée par un `ALTER … INSTANT` (ajout de colonne sans réécriture). Même date de
  création que TV2 (2026-03-12 à 22:40:44, heure du serveur de prod).
- Lecture : la suppression ne rend rien de mesurable ; aucun fait plus haut n'est changé.

## Q10 — Suppression de la table, du modèle `CompanyDocument`, de la relation `Company::documents()` et de sa lecture

Relecture neutre du 2026-10-24, au commit `15743f0`. `$DB` = base de dev, en
`SET SESSION TRANSACTION READ ONLY` (`SELECT`, `SHOW`, `EXPLAIN` seulement), heures en UTC.

- Le code qui nomme la table part dans la même livraison, ou la fiche casse : la lecture du
  contrôleur (l. 92 à 104) et sa clé (l. 147), la relation, le modèle, l'interface du front et son
  champ. Table supprimée sans le contrôleur : erreur SQL à chaque ouverture de fiche ; modèle retiré
  sans lui : méthode inconnue. Dans les deux cas, toute la réponse d'enrichissement de la fiche
  tombe en erreur (comptes, dirigeants, chronologie, raisons, valorisation, marchés publics), pas
  seulement les documents (déduit du code, non rejoué).
  `git grep -n -i -e 'company_documents' -e 'CompanyDocument' -e '->documents()' -e "'documents'" -- . ':!database/audit' ':!*.md'`
  ```
  app/Http/Controllers/Company/CompanyEnrichmentController.php:92:        $documents = $company->documents()
  app/Http/Controllers/Company/CompanyEnrichmentController.php:147:            'documents'          => $documents,
  app/Models/Company.php:118:        return $this->hasMany(CompanyDocument::class);
  app/Models/CompanyDocument.php:9:class CompanyDocument extends Model
  database/migrations/2025_12_07_120004_create_company_documents_table.php:14:        Schema::create('company_documents', function (Blueprint $table) {
  database/migrations/2025_12_07_120004_create_company_documents_table.php:53:        Schema::dropIfExists('company_documents');
  resources/js/pages/EntrepriseDetails.tsx:64:interface CompanyDocument {
  resources/js/pages/EntrepriseDetails.tsx:131:    documents: CompanyDocument[];
  ```
- La réponse perd la clé `documents` sans effet à l'écran : son seul appelant est la fiche, qui ne
  la lit jamais (preuves Q4) ; aucun test n'appelle cette API ni ce contrôleur ; aucun cache,
  cron, seeder ni fabrique ne nomme la table.
  `` git grep -n -e '/enrichment`' -e "/enrichment'" -- resources/js tests `` ; `git grep -n -E "CompanyEnrichmentController|api/companies/[^ ]*enrichment" -- tests; echo "rc=$?"`
  ```
  resources/js/pages/EntrepriseDetails.tsx:160:        fetch(`/api/companies/${company.id}/enrichment`)
  rc=1
  ```
- Clé étrangère `company_documents_company_id_foreign` vers `companies` : elle part avec la table ;
  aucune clé entrante. `DROP TABLE` prend un verrou exclusif sur la table, que MySQL 8 étend à la
  table mère d'une clé étrangère (supposé, documentation sur l'extension des verrous de métadonnées
  aux tables liées, non rejouable en lecture seule) : sans effet ici, `deploy.sh` migrant site
  fermé, `db` relancée. Table vide : suppression instantanée, aucune place à rendre (0.06 Mo).
  `echo "SELECT table_name, constraint_name, referenced_table_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND referenced_table_name IS NOT NULL AND (table_name IN ('data_coverage_stats','company_documents') OR referenced_table_name IN ('data_coverage_stats','company_documents'));" | $DB` (preuves Q1, `data_coverage_stats.md`) ;
  `grep -n -E 'outils down|force-recreate app db|migrate --force|no-deps --force-recreate' deploy.sh`
  ```
  company_documents	company_documents_company_id_foreign	companies
  73:docker compose -f docker-compose.prod.yml --env-file .env --profile outils down 2>/dev/null || true
  96:docker compose -f docker-compose.prod.yml --env-file .env up -d --force-recreate app db
  132:docker exec laravel-inertia-app-prod php artisan migrate --force
  168:docker compose -f docker-compose.prod.yml --env-file .env up -d --no-deps --force-recreate nginx scheduler queue
  ```
- Requêtes d'audit versionnées : TV1 de `complement-entreprises.sql` échouerait à une relance
  (table inconnue) et, le client `mysql` s'arrêtant à la première erreur sans `--force`, TV2 ne
  tournerait pas ; seule, TV2 rendrait une ligne de moins, sans erreur. `mesures-base.sql`,
  construite depuis `information_schema`, omettra seulement la table.
  `sed -n '417,423p' database/audit/complement-entreprises.sql` ; `docker compose exec -T db mysql --help | grep -E "^\s*-f, --force"`
  ```
  SELECT 'TV1' AS mesure, (SELECT COUNT(*) FROM company_documents) AS lignes_documents,
         (SELECT COUNT(*) FROM data_coverage_stats) AS lignes_couverture;
  SELECT 'TV2' AS mesure, table_name, create_time, auto_increment FROM information_schema.tables
  WHERE table_schema = DATABASE() AND table_name IN ('company_documents', 'data_coverage_stats') ORDER BY table_name;
    -f, --force         Continue even if we get an SQL error.
  ```
- Aucune sauvegarde de la prod (#125 fermée) : sans perte, la table étant vide en prod (TV1 : 0
  ligne ; TV2 : compteur à 1 le 2026-10-24).
- Exécution : la migration part au merge vers `main` (CI, `deploy.yml`, puis `deploy.sh`) ; avec
  `set -e`, une migration en échec laisse le site fermé, et `down` tue les tâches en cours :
  créneau du merge de 09:00 à 10:45 Paris, un jour de semaine autre que le lundi (détail :
  relecture de `companies`, Q10). Le `down()` de la nouvelle migration recrée la table d'après la
  migration du 2025-12-07, ou ne fait rien (choix).
  `sed -n '5,9p' .github/workflows/deploy.yml` ; `grep -n '^set -e' deploy.sh`
  ```
  on:   workflow_run:     workflows: [CI]     types: [completed]     branches: [main]
  3:set -e
  ```
- Contrôle : `docker compose exec -T node npm run types` après le retrait de l'interface et du champ
  (la fiche le dit) ; l'interface couvre les lignes 64 à 73, pas seulement la 64.

## Relecture neutre du 2026-10-24

Fiche `company_documents` d'`audit-base.md` (lignes 167 à 177) relue contre
`database/audit/preuves/company_documents.md`, `database/audit/complement-entreprises-prod.txt` (TV1,
TV2), `database/audit/mesures-prod-2026-10-20.txt` et le code au commit `15743f0`. Tous les faits sont
prouvés ; deux précisions sur le chantier.

1. **Chantier B1 : seule TV1 échouerait.**
   - Texte : « les mesures d'audit TV1 et TV2 de `database/audit/complement-entreprises.sql`, qui la nomment, échoueraient à une relance »
   - Faux, en partie : TV1 échouerait (table inconnue) et arrêterait le script avant TV2 ; TV2 seule lit `information_schema` et rendrait une ligne de moins, sans erreur.
   - Preuve : Q10 (`complement-entreprises.sql:417-423` ; `mysql --help` → `-f, --force  Continue even if we get an SQL error.`).
   - Correction : « la mesure TV1 de `database/audit/complement-entreprises.sql` échouerait à une relance (table inconnue) et arrêterait le script avant TV2 ».
   - → corrigé : fiche (Chantier B1, Touche).
2. **Chantier B1 : préalables à compléter.**
   - Texte : « `deploy.sh` arrête tout, migre, puis rouvre le site et relance les crons : aucun ancien code ne lit la table supprimée. »
   - Faux, par omission : la migration part au merge vers `main` ; `deploy.sh` tue les tâches en cours et, avec `set -e`, reste site fermé si la migration échoue ; une table et un modèle supprimés sans le contrôleur feraient tomber toute la réponse d'enrichissement de la fiche, pas seulement les documents.
   - Preuve : Q10 (`deploy.yml` l. 5-9 ; `deploy.sh` l. 3, 73, 132, 168 ; `CompanyEnrichmentController.php:92`, `:147`).
   - Correction : ajouter « table, modèle, relation, lecture et type dans un seul commit (sans quoi toute la réponse d'enrichissement de la fiche tombe en erreur) ; merger vers `main` entre 09:00 et 10:45 Paris, un jour de semaine autre que le lundi ».
   - → corrigé : fiche (Chantier B1, Préalables), avec le reste de Q10 (verrou étendu à `companies`, `down()` à choisir, contrôle des types).

Points vérifiés justes : volume (0 ligne, 0.06 Mo, relevé du 2026-10-20) ; aucun écrivain aujourd'hui ni dans l'historique (`git log --all -S`, preuves Q3 ; plan `.claude/DATA_ENRICHMENT_PLAN.md` retiré le 2026-02-27, `0f7bc54`) ; lecture des 10 derniers documents et clé `documents` (`CompanyEnrichmentController.php:92-104`, `:147`) ; seul appelant `EntrepriseDetails.tsx:160`, qui ne lit pas la clé ; aucun cache ; TV1 à 0 et compteur à 1 au 2026-10-24, table de prod du 2026-03-12 ; cascade de `companies:purge` seule voie de suppression ; lignes `Company.php:116-119`, `EntrepriseDetails.tsx:64` et `:131` ; renvoi #199 ; termes expliqués (cascade, compteur `AUTO_INCREMENT`) ; séparateurs de milliers.
