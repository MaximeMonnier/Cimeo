# public_contracts

Preuves fusionnées des relevés A et B (#291, étape 3 de `database/audit/METHODE.md`), 2026-10-25.
Sources : relevé A (mesures de dev de 10:38:49 à 14:01:14 UTC) et relevé B (de 10:41 à 13:58 UTC),
gardés hors dépôt ; fusion : chaque fait d'un seul relevé et chaque écart reprouvés par une commande
lancée de 15:27 à 18:48 UTC. `$DB` = `docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; chaque requête est passée par
`echo "SET SESSION TRANSACTION READ ONLY; SET SESSION max_execution_time = 300000; <requête>" | $DB 2>&1 | grep -v Warning`,
plus `SET SESSION information_schema_stats_expiry = 0;` devant une lecture du dictionnaire, et seule
`<requête>` est recopiée. `$S` = sortie de dev de la mesure regroupée SM1 à SM12 du groupe (fichier de
travail de la fusion, hors dépôt), lancée le 2026-10-25 de 15:53:15 à 15:54:10 UTC. Prod : `$R` =
`database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, 2026-10-20 à 08:16 UTC ; colonnes =
valeurs renseignées, non nulles et non vides pour un texte). Heures en UTC, sauf « Paris » (UTC+2
jusqu'au 2026-10-25 à 01:00 UTC, UTC+1 ensuite) ; le serveur de dev est en UTC. Un chiffre de dev est
marqué « dev » ; la dev vient de la restauration de la prod du 2026-08-17 vers 15:00 UTC
(`bodacc_scan_jobs.md`, Q7), et ses lignes du 2026-08-20 d'un import local (Q6). Aucun objet de
marché, aucun identifiant de marché ni aucun SIREN ne sort ici : comptes, dates et motifs seulement.
Règle 8 : `decp:import` n'écrit que le lundi ; de 15:27 à 18:48 UTC, seules `admin:warm-status` et
les `*:warm` ont tourné sur la dev, et aucune tâche n'a écrit `companies`, que joignent les mesures
de Q8 (5) et (7).
`echo "SELECT command, COUNT(*), MIN(ran_at), MAX(ran_at) FROM cron_runs WHERE ran_at >= '2026-10-25 14:00:00' GROUP BY command;" | $DB` (15:46 et 18:48)
```
admin:warm-status · dashboard:warm · analytics:warm · carte:warm   (et bodacc:reenrich-cession-naf à 15:10:56, avant)
```

## Q1 — Schéma

- 12 colonnes (dev) : `siren` `varchar(9)` obligatoire, sans clé étrangère vers `companies` ; `uid`
  `varchar(100)` nullable et unique ; `montant` `decimal(15,2)` ; `duree_mois` `smallint unsigned` ;
  `modification_id` `smallint unsigned` obligatoire, 0 par défaut ; horodatages nullables. Six index :
  clé primaire, unique `uid`, `(siren, date_fin_estimee, modification_id)`, `siren` (préfixe du
  précédent, donc redondant), `date_notification`, `date_fin_estimee`. Aucune clé étrangère : ni la
  purge ni le retrait d'une entreprise ne touchent ses marchés.
  `echo "SELECT table_name, COUNT(*), GROUP_CONCAT(CONCAT(column_name, ' ', column_type, IF(is_nullable = 'NO', ' NN', ''), IF(column_default IS NOT NULL, CONCAT(' =', column_default), '')) ORDER BY ordinal_position SEPARATOR ' | ') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name IN ('sirene_entreprises', 'sirene_sieges', 'sirene_unites_stage', 'public_contracts') GROUP BY table_name ORDER BY table_name;" | $DB` (ligne de la table) ;
  `sed -n '/^SM3b.public_contracts/p' $S` ;
  `echo "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() AND (table_name IN ('public_contracts','sirene_entreprises','sirene_sieges','sirene_unites_stage') OR referenced_table_name IN ('public_contracts','sirene_entreprises','sirene_sieges','sirene_unites_stage'));" | $DB`
  ```
  public_contracts	12	id bigint unsigned NN | siren varchar(9) NN | uid varchar(100) | montant decimal(15,2) | duree_mois smallint unsigned | date_notification date | date_fin_estimee date | objet text | acheteur_siret varchar(14) | modification_id smallint unsigned NN =0 | created_at timestamp | updated_at timestamp
  SM3b	public_contracts	pc_siren_fin_modif_idx(siren,date_fin_estimee,modification_id) PRIMARY!(id) public_contracts_date_fin_estimee_index(date_fin_estimee) public_contracts_date_notification_index(date_notification) public_contracts_siren_index(siren) public_contracts_uid_unique!(uid)
  0
  ```
- Compteur `AUTO_INCREMENT` 1722422 pour 487899 lignes et un plus grand id de 1722420 (dev) : les
  1234521 valeurs sans ligne sont consommées par l'écrivain (supposé : chaque ligne d'un
  `INSERT … ON DUPLICATE KEY UPDATE` prend un id, même quand elle met à jour, en mode
  `innodb_autoinc_lock_mode` = 2 ; Q8 (2)).
  `sed -n '/^SM1.public_contracts/p;/^SM2.public_contracts/p' $S` ; `echo "SELECT @@innodb_autoinc_lock_mode;" | $DB`
  ```
  SM1	public_contracts	1	1722420	487899
  SM2	public_contracts	2026-08-17 15:08:04	1722422	236.95	2026-08-20 09:13:04	486875
  2
  ```
- Une migration, `2026_05_21_000001` (`73883c2`, 2026-05-21), jamais modifiée ; lot 26 en dev ; table
  de dev recréée par la restauration le 2026-08-17 à 15:08:04, statistiques du 2026-08-20 à 09:13:04
  (fin de l'import local, Q6).
  `git log --follow --format='%h %ad %s' --date=iso -- database/migrations/2026_05_21_000001_create_public_contracts_table.php | cut -c1-60` ; `sed -n '/^SM4.54/p' $S`
  ```
  73883c2 2026-05-21 11:18:54 +0200 features: ajout de la bar
  SM4	54	2026_05_21_000001_create_public_contracts_table	26
  ```
- Prod : mêmes 12 colonnes, dans le même ordre (`$R` l. 28) ; types, index, compteur et date de
  création non mesurés (SM2, SM3).

## Q2 — Modèle

- `PublicContract` : `$table` par défaut, `$fillable` = les 9 colonnes métier, `$casts` dates,
  `montant` en `decimal:2` (chaîne, reconvertie en nombre par le contrôleur), `modification_id` en
  entier ; relation `company()` par SIREN, jamais appelée ; `Company::publicContracts()` en `hasMany`
  par SIREN. Le seul écrivain passe par `DB::table` (Q3) : `$fillable` et `$casts` n'y jouent pas.
  Aucune fabrique, aucun écart de nom avec le schéma.
  `grep -n -E 'class|table|fillable|casts|=> |belongsTo|SoftDeletes|booted' app/Models/PublicContract.php` ; `sed -n 10,21p app/Models/PublicContract.php` ; `sed -n 158,164p app/Models/Company.php` ;
  `git grep -n -A3 -e 'publicContracts()' -- app | grep -c -E "with\('company'|->company"` ; `git grep -n -e 'PublicContract::' -e 'new PublicContract' -e '->company()' -e "'company'" -- app/Models/PublicContract.php app/Http app/Console app/Services app/Repository | grep -i -E 'PublicContract|contract' | cut -c1-140`
  ```
  22: protected $casts = [   23: 'date_notification' => 'date',   24: 'date_fin_estimee'  => 'date',   25: 'montant' => 'decimal:2',   26: 'modification_id' => 'integer',   31: return $this->belongsTo(Company::class, 'siren', 'siren');
  protected $fillable = [ 'siren', 'uid', 'montant', 'duree_mois', 'date_notification', 'date_fin_estimee', 'objet', 'acheteur_siret', 'modification_id', ];
  public function publicContracts() { return $this->hasMany(PublicContract::class, 'siren', 'siren');
  0
  app/Http/Controllers/Company/CompanyEnrichmentController.php:115:                // PublicContract::montant est casté en decimal:2 (string)
  ```

## Q3 — Écrivains

Inventaire : `git grep -n -e "DB::table('public_contracts')" -e 'PublicContract::create' -e 'PublicContract::insert' -e 'PublicContract::upsert' -e 'publicContracts()->create' -- app database routes bootstrap | cut -c1-120`
et toute suppression : `git grep -n -i -E "public_contracts|publicContracts|PublicContract" -- app routes bootstrap database ':!database/audit' | grep -i -E "delete|truncate|destroy|drop" | cut -c1-130`
```
app/Console/Commands/ImportDecpContractsCommand.php:387:            DB::table('public_contracts')->upsert($batch, ['uid'
app/Console/Commands/ImportDecpContractsCommand.php:393:            return DB::table('public_contracts')->insertOrIgnore
database/migrations/2026_05_21_000001_create_public_contracts_table.php:31:        Schema::dropIfExists('public_contracts');
```

- W1 — `decp:import --force`, chaque lundi à 07:30 Paris (05:30 UTC l'été, 06:30 UTC l'hiver),
  verrou de 240 min, en arrière-plan, sortie jetée (aucune tâche ne garde sa sortie) ; seuls un
  journal d'échec du téléchargement et les messages de fin du cron. Télécharge le CSV consolidé
  (~2,5 Go), charge les SIREN des entreprises **non retirées** de `companies` (modèle à suppression
  douce), ne garde que les lignes dont le titulaire (SIREN ou SIRET) y figure, écarte les `uid` de plus
  de 100 caractères, puis `upsert` par lots de 500 sur `uid` : seules `montant`, `duree_mois`,
  `date_fin_estimee`, `objet`, `acheteur_siret`, `modification_id` et `updated_at` sont mises à jour ;
  `siren`, `uid`, `date_notification` et `created_at` ne changent plus une fois la ligne créée. Sans
  `--force` (à la main) : `insertOrIgnore`, qui n'actualise rien.
  `grep -n -B2 -A6 "decp:import" bootstrap/app.php` ; `grep -c -E 'appendOutputTo|sendOutputTo|emailOutputTo|storeOutput' bootstrap/app.php` ; `grep -n -E 'Log::' app/Console/Commands/ImportDecpContractsCommand.php` ; `grep -n -E 'SoftDeletes' app/Models/Company.php` ;
  `sed -n '90,94p;145,150p;160,163p' app/Console/Commands/ImportDecpContractsCommand.php` ; `sed -n 384,393p app/Console/Commands/ImportDecpContractsCommand.php`
  ```
  499: $schedule->command('decp:import --force')   500: ->weeklyOn(1, '07:30')   501: ->timezone('Europe/Paris')   502: ->withoutOverlapping(240)   503: ->runInBackground()
  504: ->onFailure(fn () => \Log::error('🔴 decp:import FAILED at '.now()))   505: ->onSuccess(fn () => \Log::info('✅ decp:import COMPLETED at '.now()));
  0
  279:            Log::error('DECP: téléchargement échoué', [
  7:use Illuminate\Database\Eloquent\SoftDeletes;   12:    use HasFactory, SoftDeletes;
  $knownSirens = Company::whereNotNull('siren') ->where('siren', '!=', '') ->pluck('siren') ->flip() ->all();
  // Extraire le SIREN depuis titulaire_id (SIREN 9 car. ou SIRET 14 car.) … if (! $siren || ! isset($knownSirens[$siren])) { continue; }
  if ($uid !== null && mb_strlen($uid) > self::UID_MAX_LENGTH) { $stats['uid_invalide']++; continue; }
  $updateCols = ['montant', 'duree_mois', 'date_fin_estimee', 'objet', 'acheteur_siret', 'modification_id', 'updated_at'];
  if ($force) { DB::table('public_contracts')->upsert($batch, ['uid'], $updateCols); … } else { … return DB::table('public_contracts')->insertOrIgnore($batch);
  ```
- W1, valeurs : `parseDate` accepte toute date `AAAA-MM-JJ`, `JJ/MM/AAAA` ou `JJ-MM-AAAA`, sans
  borne ; `parseInt` et `parseAmount` tout nombre positif ; `objet` coupé à 500 caractères ; fin
  estimée = notification + durée (`Carbon::addMonths`), nulle si l'une manque. Supposé (fichier non
  gardé) : un marché à plusieurs titulaires connus reste au premier SIREN rencontré, `siren` n'étant
  pas mis à jour (Q8 (2)).
  `sed -n 165,172p app/Console/Commands/ImportDecpContractsCommand.php` ; `sed -n 338,375p app/Console/Commands/ImportDecpContractsCommand.php | grep -E 'return|preg_match|addMonths'`
  ```
  $montant = $this->parseAmount(…); $dureeMois = $this->parseInt(…); $dateNotif = $this->parseDate(…); … $objet = mb_substr(trim($data[$colMap['objet'] ?? ''] ?? ''), 0, 500);
  $dateFin = $this->computeDateFin($dateNotif, $dureeMois);
  return is_numeric($clean) && $clean > 0 ? (float) $clean : null;   return $clean > 0 ? $clean : null;
  if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value)) { return $value;   if (preg_match('/^(\d{2})[\/\-](\d{2})[\/\-](\d{4})$/', $value, $m)) { return "{$m[3]}-{$m[2]}-{$m[1]}";
  if (! $dateNotif || ! $dureeMois) { return null; }   return \Carbon\Carbon::parse($dateNotif)->addMonths($dureeMois)->toDateString();
  ```
- Les compteurs de la commande (lignes lues, appariées, insérées ou mises à jour, écartées) ne sont
  qu'affichés : la sortie du cron est jetée (ci-dessus), rien ne les garde.
  `sed -n 216,224p app/Console/Commands/ImportDecpContractsCommand.php`
  ```
  ['Lignes lues', number_format($stats['read'])],   ['Matchées (SIREN connu)', number_format($stats['matched'])],   ['Insérées / mises à jour', …],   ['Écartées (uid corrompu)', …],
  ```
- Aucun autre écrivain ; aucune suppression, ni par la commande ni par `companies:purge`, qui retire
  une entreprise par `forceDelete()` sans cascade vers cette table (Q1). Un test,
  `DecpImportUidGuardTest`, couvre la seule garde des `uid` (base de test) ; aucun seeder.
  `grep -n -i -E 'public_contract|publicContracts|forceDelete' app/Console/Commands/PurgeDeletedCompaniesCommand.php` ; `grep -n -A3 "companies:purge --days=90" bootstrap/app.php | head -3`
  ```
  42:            $company->forceDelete();
  510: $schedule->command('companies:purge --days=90')   511: ->monthlyOn(1, '03:30')   512: ->timezone('Europe/Paris')
  ```

## Q4 — Lecteurs

Inventaire : `git grep -n -E "publicContracts|public_contracts|has_public_contracts" -- app routes resources/js | cut -c1-160`
(lectures : `CompanyEnrichmentController.php:109, 127, 149, 158`, `CompanyRepository.php:385-386`,
`ValuationCalculator.php:222`, `OpportunityFilterRequest.php:29` ; front : `EntrepriseDetails.tsx:133,
141, 436-438`, `FiltersPanel.tsx:25, 280-282`, `Entreprises.tsx:36, 119, 254` ; texte :
`AdminStatusService.php:366, 373, 446`).

- L1 — fiche `/entreprise/{siren}` : `fetch` de `GET /api/companies/{company}/enrichment` (30 par
  minute) depuis `EntrepriseDetails.tsx:160`, sans cache : les 20 marchés les plus récents par
  `date_notification`, et `contracts_stats` : `total` (toutes les lignes), `actifs` (attributions,
  `modification_id = 0`, à fin nulle ou à venir), `montant_total` (somme des attributions). La carte
  `PublicContractsCard` affiche ces trois chiffres (« Total marchés », « Marchés actifs », « Valeur
  notifiée »), puis les attributions parmi les 20 lignes lues, 10 au plus, avec leurs dates de
  notification et de fin, et « + N autres marchés » où N = attributions lues − 10 (donc 10 au plus) ;
  elle disparaît sans marché.
  `sed -n 21,24p routes/company.php` ; `sed -n '109,112p;127,133p' app/Http/Controllers/Company/CompanyEnrichmentController.php` ; `grep -n -E 'fetch\(`/api/companies/\$\{company.id\}/enrichment`' resources/js/pages/EntrepriseDetails.tsx` ;
  `grep -n -E 'contracts_stats|stats\.|total|actifs|montant_total|attributions|slice\(|autres marchés|length|date_notification|date_fin_estimee|formatDate|return null|modification_id' resources/js/components/entreprise-details/PublicContractsCard.tsx`
  ```
  22: Route::get('/api/companies/{company}/enrichment', [CompanyEnrichmentController::class, 'show'])   23: ->middleware('throttle:30,1')
  $publicContracts = $company->publicContracts() ->orderBy('date_notification', 'desc') ->limit(20)
  'COUNT(*) as total, ' . 'SUM(CASE WHEN modification_id = 0 AND (date_fin_estimee IS NULL OR date_fin_estimee >= ?) THEN 1 ELSE 0 END) as actifs, ' . 'COALESCE(SUM(CASE WHEN modification_id = 0 THEN montant ELSE 0 END), 0) as montant_total',
  160:        fetch(`/api/companies/${company.id}/enrichment`)
  41: if (contracts.length === 0) return null;   43: const attributions = contracts.filter(c => c.modification_id === 0);   61: {stats.total}   65: {stats.actifs}   69: {fmt(stats.montant_total)}
  75: {attributions.slice(0, 10).map(c => (   100: {fmtDate(c.date_notification)}   111: fin {fmtDate(c.date_fin_estimee)}   118: {attributions.length > 10 && (   120: + {attributions.length - 10} autres marchés
  ```
- L2 — page Opportunités (`/opportunites`), case « Marchés publics (DECP) » : filtre
  `has_public_contracts=true` → `whereHas('publicContracts')`, présence d'au moins un marché quel que
  soit son âge, dans `buildOpportunityQuery()`, donc la liste paginée, l'export et le compte. Aucun cache
  de ce filtre (les deux caches du dépôt sont ceux du tableau de bord).
  `sed -n 385,387p app/Repository/CompanyRepository.php` ; `grep -n 'buildOpportunityQuery(' app/Repository/CompanyRepository.php` ; `grep -n -E "Route::get\('/api/opportunites|Route::get\('/opportunites" routes/web.php` ;
  `sed -n 276,288p resources/js/components/entreprises/FiltersPanel.tsx | grep -E 'has_public|DECP'` ; `grep -n -B3 -A3 'Cache::remember' app/Repository/CompanyRepository.php | grep -E 'function |CacheKeys::'`
  ```
  if (($filters['has_public_contracts'] ?? null) === 'true') { $query->whereHas('publicContracts');
  245: private function buildOpportunityQuery(array $filters): Builder   432: (getPaginatedOpportunities)   546: (getOpportunitiesForExport)   691: (countOpportunities)
  39: Route::get('/api/opportunites', …   42: Route::get('/api/opportunites/export', …   45: Route::get('/opportunites', …
  checked={filters.has_public_contracts ?? false}   set({ has_public_contracts: e.target.checked })   Marchés publics (DECP)
  48-    public function getDashboardStats(): array   104-    public function getDashboardTopOpportunities(): array
  ```
- L3 — valorisation : `ValuationCalculator::computePublicContractsBonus()` additionne les montants
  des attributions à fin nulle ou à venir et multiplie min, médiane et max par 1.05 (au-dessus de 0),
  1.10 (100000 €), 1.20 (500000 €) ou 1.30 (1000000 €) ; son commentaire dit « date_fin_estimee >=
  today », le code compte aussi les fins nulles. Seul appelant : `valuation:calculate`, chaque nuit à
  01:00 Paris sur les cibles (`--force`), résultat stocké dans `company_valuations`. Le bonus ne figure
  ni dans l'explication ni dans le détail des méthodes, calculés avant lui.
  `sed -n '81,86p;94,98p;210,234p' app/Services/Valuation/ValuationCalculator.php` ; `grep -n -i -E 'function |bonus|march|contract' app/Services/Valuation/ValuationCalculator.php | cut -c1-120` ; `sed -n 112,114p bootstrap/app.php`
  ```
  $contractBonus = $this->computePublicContractsBonus($company); if ($contractBonus > 1.0) { $avgMin = (int) ($avgMin * $contractBonus); $avgMedian = … $avgMax = …
  $explanation = $this->buildExplanation($company, $results, $avgMedian);   $details = array_map(fn($result) => $result->toArray(), $results);
  * La valeur totale des contrats actifs (date_fin_estimee >= today, attribution initiale)
  ->where('modification_id', 0) ->where(function ($q) { $q->whereNull('date_fin_estimee') ->orWhere('date_fin_estimee', '>=', now()->toDateString()); }) ->sum('montant');
  $totalActif >= 1_000_000 => 1.30, $totalActif >= 500_000 => 1.20, $totalActif >= 100_000 => 1.10, $totalActif > 0 => 1.05, default => 1.0,
  137:    protected function buildExplanation(Company $company, array $results, int $medianValue): string   (aucune ligne bonus, march ou contract entre 137 et 180)
  $schedule->command('valuation:calculate --only-targets --force --no-interaction') ->dailyAt('01:00') ->timezone('Europe/Paris')
  ```
- L4 — Admin : texte seulement (fiche de source et liste des crons), aucun compte de la table ; la
  note, affichée par `Admin.tsx`, dit « ~15-40k lignes matchées sur 47k SIRENs » et demande de relancer
  `valuation:calculate --no-interaction` après l'import.
  `sed -n 373p app/Services/AdminStatusService.php` ; `grep -n -E 'svc\.note' resources/js/pages/Admin.tsx`
  ```
  'note' => 'Cron hebdomadaire (lundi 07h30) : decp:import --force. Après import : relancer valuation:calculate --no-interaction. Table : public_contracts (~15-40k lignes matchées sur 47k SIRENs).',
  508: {svc.note && (   511: {svc.note}
  ```
- Aucun cache ne contient ces marchés ; la valorisation, elle, est stockée.
  `grep -c 'Cache::' app/Http/Controllers/Company/CompanyEnrichmentController.php app/Services/Valuation/ValuationCalculator.php app/Console/Commands/ImportDecpContractsCommand.php app/Repository/CompanyRepository.php`
  ```
  ImportDecpContractsCommand.php:0 · CompanyRepository.php:4 (tableau de bord) · CompanyEnrichmentController.php:0 · ValuationCalculator.php:0
  ```

## Q5 — Fraîcheur

- Relecture complète chaque lundi : un `uid` présent dans le fichier est actualisé (sauf `siren`,
  `uid`, `date_notification`, `created_at`) ; un `uid` absent du fichier n'est plus jamais touché ni
  retiré (Q3). En prod, la plus ancienne mise à jour est la première création (2026-06-29 05:30:22) :
  au moins une ligne du 29 juin n'a été reprise par aucun passage depuis.
  `grep -n '^public_contracts' $R | grep -o -E '"dates":.*'`
  ```
  "dates":{"date_notification":["0001-01-01","2026-10-19"],"date_fin_estimee":["0001-08-03","4639-09-24"],"created_at":["2026-06-29 05:30:22","2026-10-19 05:36:59"],"updated_at":["2026-06-29 05:30:22","2026-10-19 05:36:59"]}}
  ```
- Une entreprise entrée dans `companies` en cours de semaine n'a ses marchés qu'au lundi suivant ; une
  entreprise retirée ou purgée garde les siens, figés (aucune clé étrangère, aucune purge ; dev : 0
  SIREN dans ce cas, Q7). La valorisation suit chaque nuit à 01:00 Paris (L3). Aucun cache.

## Q6 — Historique

- La logique d'écriture n'a pas changé depuis le 2026-05-21 (`4559470`, après `73883c2` et cinq
  correctifs du même jour) : seuls s'y ajoutent le message et le journal de curl (`ba27fc4`,
  2026-08-19), la garde des `uid` trop longs (`ced1438`, 2026-08-20) et la suppression du CSV
  temporaire (`7fc5796`, 2026-08-20). Le cron a toujours porté `--force` ; son verrou de 14400 valait
  10 jours (des minutes) jusqu'au 2026-08-19 (`8b7c4c0`).
  `git log --format='%h %ad %s' --date=iso -- app/Console/Commands/ImportDecpContractsCommand.php | cut -c1-110` ;
  `git diff 4559470 HEAD -- app/Console/Commands/ImportDecpContractsCommand.php | grep -E '^[-+]' | grep -v -E '^(\+\+\+|---)' | grep -v -E '^[-+]\s*(//|\*|/\*\*|\*/)' | grep -v -E '^[-+]\s*$' | cut -c1-150` ;
  `git log --format='%h %ad %s' --date=iso -S'withoutOverlapping(14400)' -- bootstrap/app.php | cut -c1-110`
  ```
  e986182 2026-09-21 (fusion) · 7fc5796 2026-08-20 11:16:20 +0200 fix(decp): le CSV temporaire de 2,5 Go survivait a tout echec · ced1438 2026-08-20 11:15:03 +0200 fix(decp): 20 identifiants corrompus …
  ba27fc4 2026-08-19 12:08:27 +0200 · 7d3426f 2026-08-14 (commentaires) · 4559470 2026-05-21 14:45:17 +0000 fix: harden favorites JSON handling and decp uid mapping · … · 73883c2 2026-05-21 11:18:54 +0200
  +    private const UID_MAX_LENGTH = 100;   + if ($uid !== null && mb_strlen($uid) > self::UID_MAX_LENGTH) {   + register_shutdown_function(static fn () => @unlink($filePath));
  +        $curlError = curl_error($ch);   +            Log::error('DECP: téléchargement échoué', [   (rien d'autre que ces gardes, messages et nettoyages)
  8b7c4c0 2026-08-19 12:04:58 +0200 fix(crons): withoutOverlapping compte en MINUTES, pas en secondes · 73883c2 2026-05-21 …
  ```
- Passages du cron en prod jusqu'au 2026-08-17 (copie de `cron_runs` restaurée en dev ; `ran_at` est
  la fin réelle d'une tâche de fond) : un seul succès, le 2026-06-29, fini à 05:34:08, l'heure de la
  dernière ligne créée ce jour-là ; dix échecs, tous finis dans les 30 s du lancement de 05:30, trop tôt
  pour un fichier lu jusqu'à 83 % (le passage réussi a duré 4 min). Supposé : échecs au téléchargement
  (`ba27fc4` : « Connection refused » le 2026-08-19). D'après `ced1438`, 20 `uid` corrompus arrêtaient
  aussi l'import à 83 % du fichier du 2026-08-20 et la table « n'avait pas été rafraîchie depuis le
  29/06 ». Passages après le 2026-08-17 : non mesurés (SM8) ; la prod a des lignes créées jusqu'au
  2026-10-19 à 05:36:59, un lundi (Q7).
  `echo "SELECT id, command, status, runtime_ms, ran_at FROM cron_runs WHERE command LIKE '%decp%' ORDER BY id;" | $DB` ; `sed -n 15,22p app/Listeners/RecordCronRun.php | grep -E 'Background'` ;
  `git show -s --format=%B ced1438 | grep -v -i 'co-authored' | sed -n 3,12p` ; `git show -s --format=%B ba27fc4 | grep -v -i 'co-authored' | sed -n 5,6p`
  ```
  3165 failed 2026-06-08 05:30:00 · 7170 failed 06-15 05:30:04 · 11175 failed 06-22 05:30:00 · 15199 success 06-29 05:34:08
  19210 failed 07-06 05:30:00 · 23218 failed 07-13 05:30:00 · 27233 failed 07-20 05:30:00 · 31248 failed 07-27 05:30:01
  35266 failed 08-03 05:30:07 · 39282 failed 08-10 05:30:30 · 43294 failed 08-17 05:30:01   (runtime_ms NULL partout)
   * Gestion des tâches runInBackground :   *   - ScheduledBackgroundTaskFinished se déclenche à la *fin réelle* (via
  Mesure sur le CSV du 20/08/2026 (3 240 022 lignes) : 20 lignes concernees, la premiere a **83,11 %** du fichier — …
  Le cron hebdomadaire echouait chaque lundi et `public_contracts` n'avait pas ete rafraichie depuis le 29/06.
  code. Le message de curl est desormais affiche et journalise : le 19/08/2026 il disait « Connection refused », ce que le code taisait.
  ```
- Dev, 2026-08-20 : deux passages à la main, absents de `cron_runs`, sur le poste local (`ced1438` :
  « Vérifié de bout en bout en local ») : le premier crée 216723 lignes à partir de 08:13, jusqu'avant
  08:30, puis s'arrête ; le second crée 34709 lignes (4 dès 09:0x, 34705 à partir de 09:10) et met à
  jour, de 09:09:51 à 09:13:07, toutes les lignes du premier (donc par `upsert`, avec `--force`) ; les
  236467 lignes du 2026-06-29 (copie de la prod) ne sont plus touchées.
  `echo "SELECT CONCAT(DATE_FORMAT(created_at, '%H:'), LPAD(FLOOR(MINUTE(created_at) / 10) * 10, 2, '0')) creation_par_10_min, COUNT(*) lignes, MIN(updated_at), MAX(updated_at) FROM public_contracts WHERE created_at >= '2026-08-20' GROUP BY creation_par_10_min ORDER BY creation_par_10_min;" | $DB` ;
  `sed -n '/^SM7/p' $S` ; `git show -s --format=%B ced1438 | grep -E 'en local|236 467'`
  ```
  08:10	117935	2026-08-20 09:09:51	2026-08-20 09:13:07
  08:20	98788	2026-08-20 09:11:33	2026-08-20 09:13:07
  09:00	4	2026-08-20 09:09:51	2026-08-20 09:10:44
  09:10	34705	2026-08-20 09:10:10	2026-08-20 09:13:07
  SM7	2026-06-29	2026-06-29	236467	1	383548	28	26.2
  SM7	2026-08-20	2026-08-20	251432	383550	1722420	251272	35.0
  Verifie de bout en bout en local : dry-run puis import reel du fichier
  `public_contracts` 236 467 -> 487 899, MAX(LENGTH(uid)) = 45.
  ```
- **Le format des `uid` de la source a changé entre le fichier du 2026-06-29 et celui du
  2026-08-20** : 251272 des 251432 lignes d'août portent un suffixe « _ » suivi de 8 chiffres, contre
  28 des 236467 de juin ; longueur moyenne 26.2 puis 35.0 caractères (SM7 ci-dessus). Le suffixe a
  4989 valeurs pour 251272 lignes ; il n'est ni la date de notification (0 en `AAAAMMJJ`, 3 en
  `JJMMAAAA`), ni le SIREN (0 et 1), ni la modification (344) : sens inconnu. Code de correspondance
  des colonnes inchangé depuis le 2026-05-21 (ci-dessus) : le changement vient de la source (supposé :
  fichiers non gardés).
  `echo "SELECT COUNT(*) n, COUNT(DISTINCT RIGHT(uid, 8)) suffixes_distincts, SUM(RIGHT(uid, 8) = DATE_FORMAT(date_notification, '%Y%m%d')) egal_notif_aaaammjj, SUM(RIGHT(uid, 8) = DATE_FORMAT(date_notification, '%d%m%Y')) egal_notif_jjmmaaaa, SUM(RIGHT(uid, 8) = RIGHT(siren, 8)) fin_siren, SUM(RIGHT(uid, 8) = LEFT(siren, 8)) debut_siren, SUM(RIGHT(uid, 8) = LPAD(modification_id, 8, '0')) egal_modif, SUM(RIGHT(uid, 8) = LEFT(acheteur_siret, 8)) debut_acheteur FROM public_contracts WHERE created_at >= '2026-07-01' AND uid REGEXP '_[0-9]{8}\$';" | $DB`
  ```
  251272	4989	0	3	0	1	344	9
  ```

## Q7 — Mesures de prod

- Prod (2026-10-20) : 791306 lignes, 382.00 Mo ; renseignées : `uid` 791306, `montant` 761432,
  `duree_mois` 788060, `date_notification` 787237, `date_fin_estimee` 782765 (8541 fins nulles),
  `objet` 791306, `acheteur_siret` 791210 ; notification du 0001-01-01 au 2026-10-19, fin estimée du
  0001-08-03 au 4639-09-24 ; créées du 2026-06-29 05:30:22 au 2026-10-19 05:36:59 (un lundi, 07:36
  Paris : le cron a écrit ce jour-là, supposé un passage réussi, SM8 ; Corrigé par la prod :
  prouvé, `success` le 2026-10-19 à 05:36:59 UTC), plus ancienne mise à jour
  égale à la première création (Q5).
  `grep -n '^public_contracts' $R`
  ```
  28:public_contracts	{"lignes":791306,"taille_mo":382.00,"colonnes":{"id":791306,"siren":791306,"uid":791306,"montant":761432,"duree_mois":788060,"date_notification":787237,"date_fin_estimee":782765,"objet":791306,"acheteur_siret":791210,"modification_id":791306,"created_at":791306,"updated_at":791306},"dates":{…}}
  ```
- Dev : 487899 lignes, 11029 SIREN, `uid` tous renseignés et distincts ; deux vagues, 236467 lignes du
  2026-06-29 (copie de la prod) et 251432 du 2026-08-20 (import local, Q6) ; tous les SIREN sont dans
  `companies`, non retirés : 1625 cibles (30240 marchés) et 9404 non cibles (457659).
  `echo "SELECT COUNT(*), MIN(id), MAX(id), COUNT(DISTINCT siren), COUNT(uid), COUNT(DISTINCT uid) FROM public_contracts;" | $DB` ; `sed -n '/^SM12b/p' $S`
  ```
  487899	1	1722420	11029	487899	487899
  SM12b	cible	1625	30240
  SM12b	presente_non_cible	9404	457659
  ```
- Non mesurés en prod : bornes des ids, compteur, date de création et schéma (SM1 à SM3), vagues
  d'écriture (SM7), passages du cron depuis juin (SM8), doublons (SM9), effet sur le bonus (SM10),
  valeurs aberrantes et lignes fondues (SM11), marchés par SIREN et état des SIREN (SM12).

## Q8 — Fiabilité

- (1) **Les mêmes marchés stockés deux fois, sous l'ancien et le nouvel `uid`** (dev) : 236104 des
  236467 lignes du 2026-06-29 (99.8 %) ont un jumeau du 2026-08-20 dont l'`uid` est l'ancien suivi du
  suffixe (240821 paires ; 4717 anciennes lignes ont plusieurs jumeaux) ; 232667 (98.4 %) ont un
  jumeau du même SIREN, donc sont comptées deux fois pour leur entreprise, chez 10510 SIREN ; dans les
  paires : même acheteur partout, même SIREN 233153, même montant 235113, même notification 233011,
  même modification 235710, les quatre à la fois 225979. Cause : changement du format des `uid` de la
  source (Q6), `upsert` par `uid`, et aucune suppression d'une ligne absente du dernier fichier (Q3).
  Les 7668 paires de SIREN différents et les anciennes lignes à plusieurs jumeaux suggèrent que le
  nouveau format distingue des titulaires que l'ancien fondait (supposé). Mesure par l'index unique de
  `uid` (3.3 s sur dev). Prod : supposé identique, la plus ancienne mise à jour y étant toujours du
  2026-06-29 (Q5) ; SM7, SM9. (Corrigé par la prod : 232671 des 236467 lignes de juin ont un jumeau,
  dont 223611 du même SIREN, sur 10387 SIREN ; section « Mesures de production du 2026-10-25 ».)
  `sed -n '/^SM9/p' $S` ;
  `echo "SELECT COUNT(*) paires, COUNT(DISTINCT o.id) anciens_distincts, COUNT(DISTINCT n.id) nouveaux_distincts, SUM(o.created_at < '2026-07-01') ancien_de_juin, SUM(n.created_at >= '2026-07-01') nouveau_apres_juin, SUM(o.siren = n.siren) meme_siren, SUM(o.acheteur_siret <=> n.acheteur_siret) meme_acheteur, SUM(o.objet <=> n.objet) meme_objet, SUM(o.montant <=> n.montant) meme_montant, SUM(o.date_notification <=> n.date_notification) meme_notif, SUM(o.modification_id = n.modification_id) meme_modif, SUM(o.siren = n.siren AND o.modification_id = n.modification_id AND o.date_notification <=> n.date_notification AND o.montant <=> n.montant) strict_a, COUNT(DISTINCT IF(o.siren = n.siren, o.id, NULL)) anciens_doubles_meme_siren, COUNT(DISTINCT n.siren) sirens_nouveaux, COUNT(DISTINCT IF(o.siren = n.siren, o.siren, NULL)) sirens_doubles_meme_siren FROM public_contracts n JOIN public_contracts o ON o.uid = LEFT(n.uid, CHAR_LENGTH(n.uid) - 9) WHERE n.uid REGEXP '_[0-9]{8}\$'\G" | $DB` (15:36 UTC, 3.3 s) ;
  `echo "EXPLAIN SELECT COUNT(*) FROM public_contracts n JOIN public_contracts o ON o.uid = LEFT(n.uid, CHAR_LENGTH(n.uid) - 9) WHERE n.uid REGEXP '_[0-9]{8}\$';" | $DB`
  ```
  SM9	240821	236104	233153	232667	10510	235113	233011	235710	2026-06-29 05:30:22	2026-06-29 05:34:08	2026-06-29 05:34:08	2026-08-20 08:13:46
  paires 240821 · anciens_distincts 236104 · nouveaux_distincts 240821 · ancien_de_juin 240821 · nouveau_apres_juin 240821 · meme_siren 233153 · meme_acheteur 240821
  meme_objet 235797 · meme_montant 235113 · meme_notif 233011 · meme_modif 235710 · strict_a 225979 · anciens_doubles_meme_siren 232667 · sirens_nouveaux 10673 · sirens_doubles_meme_siren 10510
  n	index	public_contracts_uid_unique	…	Using where; Using index   ·   o	eq_ref	public_contracts_uid_unique	…	func	1	…	Using where; Using index
  ```
- (2) **Lignes d'un même `uid` fondues par l'`upsert`** (dev) : quand plusieurs lignes d'un fichier
  portent le même `uid`, la ligne stockée garde `siren` et `date_notification` de la première, le reste
  de la dernière (Q3). 82165 lignes, dans les deux vagues, ont une fin qui ne découle pas de leur
  notification et de leur durée (hors effet de fin de mois) ; 28193 finissent avant leur notification
  (27303 attributions) ; 929 n'ont pas de fin alors que notification et durée sont là. Le passage du
  2026-06-29, sur une table vide, a pris 383548 ids pour 236467 lignes : supposé, 147081 lignes
  appariées fondues dans une ligne déjà écrite (un id par ligne d'`INSERT … ON DUPLICATE KEY UPDATE`).
  Supposé (fichier non lu) : si les lignes fondues sont des cotitulaires, les suivants perdent le
  marché. Prod : SM11.
  `sed -n '/^SM11/p' $S` (colonnes `fin_nulle_notif_et_duree`, `fin_incoherente`, `fin_avant_notif`, `fin_avant_notif_attribution`) ; `sed -n '/^SM7/p' $S` (ids de la vague du 2026-06-29)
  ```
  SM11	487899	0	6322	3468	2031	929	6303	0001-12-28	60	2026-08-19	4639-09-24	217	31410	257	99999999999.99	387	963	9059	82165	28193	27303	43
  SM7	2026-06-29	2026-06-29	236467	1	383548	28	26.2
  ```
- (3) **Valeurs aberrantes acceptées telles quelles** (dev) : 60 notifications avant 1990 (62 avant
  2000 ; la plus ancienne le 0001-12-28, en prod le 0001-01-01), 217 fins à partir de 2046 (188 après
  2050 ; la plus lointaine le 4639-09-24, en prod aussi), 257 durées de plus de 20 ans (jusqu'à 31410
  mois), 387 montants d'un milliard d'euros ou plus (jusqu'à 99999999999.99), 963 de moins d'un euro.
  Cause : `parseDate`, `parseInt` et `parseAmount` ne bornent rien (Q3). Prod : SM11.
  `sed -n '/^SM11/p' $S` ;
  `echo "SELECT SUM(date_notification < '2000-01-01') notif_avant_2000, SUM(date_fin_estimee > '2050-12-31') fin_apres_2050 FROM public_contracts;" | $DB`
  ```
  SM11	487899	0	6322	3468	2031	929	6303	0001-12-28	60	2026-08-19	4639-09-24	217	31410	257	99999999999.99	387	963	…
  62	188
  ```
- (4) **Fin inconnue, marché actif pour toujours** : 6322 lignes sans fin en dev (8541 en prod),
  parce que la notification (3468) ou la durée (2031) manque, ces deux ensembles se recouvrant, ou par
  fusion (929, (2)) ; 6303 sont des attributions, que le compte « Marchés actifs » et le bonus tiennent
  pour actives sans limite (L1, L3) ; 53 cibles ne doivent leur bonus qu'à elles (dev, (5)). Cause : le
  code compte la fin nulle comme active, contre son commentaire (L3).
  `sed -n '/^SM11/p' $S` (colonnes 4 à 8) ; `sed -n '/^SM10/p' $S` (colonne 4)
  ```
  SM11	487899	0	6322	3468	2031	929	6303	…
  SM10	1625	661	53	306	189	189	67	2
  ```
- (5) **Bonus de valorisation gonflé par les doublons** (dev, règle du code au 2026-10-25) : des 1625
  cibles qui ont un marché, 661 reçoivent un bonus et 306 sont au palier ×1.30 ; si l'on retire
  l'ancienne ligne dont le jumeau porte le même SIREN, 189 changent de palier, toutes vers le bas, 67
  n'atteignent ×1.30 que par les doublons, 2 n'ont de bonus que par eux. Les montants d'un milliard et
  plus portent seuls une cible au palier ×1.30 ((3)). Prod : SM10.
  `sed -n '/^SM10/p' $S` ;
  `echo "SELECT COUNT(*) cibles_avec_attribution_active, SUM(total > 0) dont_total_positif, SUM(total IS NULL OR total = 0) dont_total_nul FROM (SELECT c.id, SUM(p.montant) total FROM companies c JOIN public_contracts p ON p.siren = c.siren WHERE c.is_target = 1 AND c.deleted_at IS NULL AND p.modification_id = 0 AND (p.date_fin_estimee IS NULL OR p.date_fin_estimee >= CURDATE()) GROUP BY c.id) x;" | $DB` (vers 15:50 UTC)
  ```
  SM10	1625	661	53	306	189	189	67	2
  682	661	21
  ```
- (6) **Lignes de modification** (dev) : 9059 lignes ont `modification_id > 0` ; 72 SIREN n'ont que de
  telles lignes : leur carte affiche des marchés, « 0 actif », une valeur notifiée de 0 et une liste
  vide (L1). Un marché dont la ligne stockée est une modification sort du bonus, des actifs, de la
  valeur notifiée et de la liste (supposé : la ligne gardée est la dernière du `uid` dans le fichier,
  une modification). Prod : SM11, SM12.
  `sed -n '/^SM11/p' $S` (colonne `modifications`) ; `sed -n '/^SM12a/p' $S`
  ```
  … 9059 …
  SM12a	11029	3315	6528	72
  ```
- (7) **Couverture bornée par `companies`** (piège de `CLAUDE.md`, prouvé par le code, Q3) : un marché
  n'entre que si son titulaire est une entreprise non retirée de `companies` (dev : 240363, dont 11029
  ont un marché) ; le stock SIRENE n'y est qu'à 2.91 % (125780 sur 4318205, dev). Ce que le filtre
  laisse de côté n'est pas dans la base : la commande l'affiche (« Lignes lues », « Matchées »), mais
  la sortie du cron est jetée (Q3). Seuls repères : 3240022 lignes dans le fichier du 2026-08-20
  (`ced1438`, 3240020 lues en local), et au moins 383548 lignes appariées le 2026-06-29 (ids pris,
  (2)). Mesure hors base : question à l'utilisateur (règle 9).
  `sed -n '/^SM6/p' $S` ; `sed -n '/^SM12a/p' $S` ; `git show -s --format=%B ced1438 | grep -E '3 240 02[02]'`
  ```
  SM6	240363	125780	45054	26071
  SM12a	11029	3315	6528	72
  Mesure sur le CSV du 20/08/2026 (3 240 022 lignes) : 20 lignes
  complet, 3 240 020 lignes lues, 2 lignes ecartees (les 18 autres
  ```
- (8) **Mineurs** : `acheteur_siret` de moins de 14 caractères sur 43 lignes (`extractSiret` garde de 9
  à 14 chiffres) ; note de l'Admin fausse, « ~15-40k lignes » pour 791306 en prod (L4) ; index `siren`
  redondant avec `(siren, date_fin_estimee, modification_id)` (Q1). Dev.
  `sed -n '/^SM11/p' $S` (dernière colonne) ; `sed -n 332,336p app/Console/Commands/ImportDecpContractsCommand.php | grep -E 'return'`
  ```
  … 43
  return strlen($clean) >= 9 ? substr($clean, 0, 14) : null;
  ```
- (9) **Table de prod figée du 2026-06-29 au moins jusqu'au 2026-08-17** : 10 passages hebdomadaires
  sur 11 en échec (Q6) ; état depuis : SM8.

## Q9 — Conséquences

- Fiche entreprise, carte « Contrats publics (DECP) » : pour les entreprises aux marchés de juin
  doublés (10510 SIREN en dev), « Total marchés », « Marchés actifs » et « Valeur notifiée » comptent
  ces marchés deux fois, et la liste répète le même marché (Q8 (1)) ; des dates absurdes peuvent s'y
  afficher (notification en l'an 1, fin en 4639, fin avant notification) (Q8 (2), (3)) ; « + N autres
  marchés » ne dépasse jamais 10, quand 3315 SIREN ont plus de 20 marchés (jusqu'à 6528), seuls les 20
  plus récents étant lus (L1) ; 72 SIREN affichent des marchés, « 0 actif » et une liste vide (Q8 (6)).
- Valorisation des cibles : palier du bonus relevé par les doublons pour 189 cibles en dev, bonus venu
  des seuls marchés sans fin pour 53, montant d'un milliard et plus suffisant pour ×1.30, sans que
  l'explication de la valorisation le dise (Q8 (4), (5), L3). Ces valorisations nourrissent les pages
  de `company_valuations` (fiche D1e).
- Une entreprise nouvelle n'a ses marchés qu'au lundi suivant ; une entreprise retirée garde les siens
  (Q5).
- Filtre « Marchés publics (DECP) » des Opportunités : présence d'au moins un marché, quel que soit
  son âge ; les doublons n'y changent rien (L2).
- Admin : une note de volume fausse (Q8 (8)).

## Mesures de prod manquantes

Mesures regroupées pour le groupe dans une seule requête (SM1 à SM12, fichier de travail de la
fusion, sortie de dev `$S`) ; celles qui portent sur cette table :

- **SM1** — bornes des ids et compte (et ouverture de la table avant la lecture du compteur).
- **SM2** — date de création, compteur et statistiques : combien d'ids les passages ont-ils pris ?
- **SM3** — schéma de prod (colonnes, index unique `uid`, index redondant) identique à la dev ?
- **SM7** — vagues d'écriture (jour de création × jour de mise à jour, part des `uid` au nouveau
  format) : quels lundis ont écrit, que reste-t-il, intact, du 2026-06-29 ?
- **SM8** — passages de `decp:import` depuis juin : le cron réussit-il depuis le 2026-08-20 ?
- **SM9** — doublons par l'index unique de `uid` : combien de marchés de juin ont un jumeau en prod,
  dont du même SIREN ?
- **SM10** — effet des doublons sur le bonus des cibles : combien de paliers en dépendent en prod ?
- **SM11** — valeurs aberrantes, fins nulles, fins incohérentes, lignes de modification en prod.
- **SM12** — marchés par SIREN (plus de 20, que des modifications) et état des SIREN dans `companies`
  (absents, retirés, cibles).

## Mesures de production du 2026-10-25

Requête `database/audit/complement-divers-sirene.sql`, sortie
`database/audit/complement-divers-sirene-prod.txt`, lancée le 2026-10-25 de 19:43:44 à 19:44:42 UTC
(20:43 Paris, un dimanche). Règle 8 : `decp:import` n'écrit que le lundi à 07:30 Paris (Q5) ; rien
n'a écrit la table pendant la mesure.

- Volume (SM1, SM2) : 791306 lignes, ids 1 à 1317700, compteur à 1318051 ; table créée le
  2026-05-26 13:33:11 UTC ; schéma égal à la dev (SM3a : 12 colonnes, empreinte 2232147049).
- Vagues d'écriture (SM7) : 236467 lignes créées et jamais mises à jour depuis le 2026-06-29
  (ids 1 à 383548, 28 `uid` au nouveau format) ; 554839 créées le 2026-10-19 (ids 383550 à 1317700,
  554627 au nouveau format). Aucune autre vague : les passages d'août à octobre n'ont rien écrit.
- Passages (SM8) : 20 lundis du 2026-06-08 au 2026-10-19, 2 `success` (2026-06-29 et 2026-10-19),
  18 `failed` ; aucune durée.
- Doublons (SM9) : 243607 paires, 232671 lignes de juin à jumeau (98.4 %), dont 223611 du même
  SIREN, sur 10387 SIREN ; 231443 de même montant, 227140 de même notification (dev : 236104 lignes
  à jumeau, 232667 du même SIREN, 10510 SIREN). Le doublement est prouvé en prod (Q8, corrigé).
- Bonus des cibles (SM10) : 1855 cibles ont un marché, 788 un bonus selon le code, dont 53 par
  des fins nulles seules ; 362 au palier ×1.30 ; 170 cibles ont un palier plus haut à cause des
  doublons, dont 64 au ×1.30, et 2 ne doivent leur bonus qu'aux doublons (dev : 1625, 661, 53, 306,
  189, 67, 2).
- Valeurs aberrantes (SM11) : 8541 fins nulles, 8521 attributions sans fin ; notification la plus
  ancienne 0001-01-01, 98 avant 1990 ; fin estimée jusqu'au 4639-09-24, 365 après 2046 ; durée
  jusqu'à 31410 mois, 424 au-delà de 240 ; montant jusqu'à 99999999999.99, 502 d'au moins un
  milliard, 1406 de moins d'un euro ; 12490 lignes de modification.
- SIREN (SM12) : 19662 SIREN, dont 5215 à plus de 20 marchés (jusqu'à 17158), 143 à modifications
  seules ; tous présents dans `companies` : 1855 cibles (32354 marchés), 17807 non cibles
  (758952 marchés), aucun absent.

## Décision de l'utilisateur du 2026-10-26

- Marchés écartés par le filtre sur `companies` (`decp:import` ne garde ni ne journalise ses
  compteurs) : non mesurés. Le passage à blanc en prod (`decp:import --dry-run`, environ 2,5 Go
  téléchargés sur le serveur) est abandonné, avec l'accord de l'utilisateur.

## Mesures de production du 2026-10-26 (relecture)

Requête `database/audit/complement-divers-relecture.sql`, demandée par la relecture neutre, sortie
`database/audit/complement-divers-relecture-prod.txt`, lancée le 2026-10-26 vers 09:38 UTC (10:38
Paris, un lundi), en lecture seule, avec l'accord de l'utilisateur. Règle 8 : hors du créneau de l'en-tête (lundi 07:30-11:30
Paris) ; le passage de `decp:import` du jour était fini depuis 06:30:02 UTC (PC1) : rien n'a écrit la
table pendant la mesure.

- Passages (PC1) : `success` le 2026-10-19 à 05:36:59 UTC, `failed` le 2026-10-26 à 06:30:02 UTC :
  l'import est encore en échec (19 lundis sur 21 depuis le 2026-06-08).
- Écritures (PC2, PC3) : aucune ligne mise à jour depuis le 2026-10-20 ; compteur à 1318051, comme
  le 2026-10-25 : le passage du jour n'a rien écrit.

## Q10 — Suppression de l'index `public_contracts_siren_index`

Ce que la fiche dit juste. Aucun code ne nomme l'index ni n'impose un index : `git grep -n -e "public_contracts_siren_index" -e "pc_siren_fin_modif_idx" -- .` ne rend que la ligne 25 de la migration et des fichiers d'audit, et `git grep -n -i -E "force index|use index|ignore index|useIndex|forceIndex" -- app database routes` ne rend que des preuves d'autres tables. L'index ne porte que `siren`, première colonne de `pc_siren_fin_modif_idx` : `grep -n -E "index\(|unique\(" database/migrations/2026_05_21_000001_create_public_contracts_table.php` → `13: $table->string('siren', 9)->index();` · `25: $table->index(['siren', 'date_fin_estimee', 'modification_id'], 'pc_siren_fin_modif_idx');`. La prod porte les mêmes index : `grep -n '^SM3b' database/audit/complement-divers-sirene-prod.txt` → `… public_contracts_siren_index(siren) …`. Aucune donnée n'est perdue.

Ce que la fiche oublie.

1. L'optimiseur se sert de l'index, même sans qu'aucune requête le nomme. Sur la dev, il a lu 4981792 lignes depuis le démarrage du serveur (2026-10-24 09:17:58 UTC), contre 620266198 pour l'index composé : `SELECT index_name, count_read FROM performance_schema.table_io_waits_summary_by_index_usage WHERE object_schema = DATABASE() AND object_name = 'public_contracts'` → `public_contracts_siren_index 4981792` · `pc_siren_fin_modif_idx 620266198` · `public_contracts_date_fin_estimee_index 6`. Le lecteur qui le prend est le bonus de valorisation (`app/Services/Valuation/ValuationCalculator.php:222`, `valuation:calculate` chaque nuit à 01:00 Paris) : pour un SIREN à 3 marchés, `EXPLAIN SELECT SUM(montant) FROM public_contracts WHERE siren = @t AND modification_id = 0 AND (date_fin_estimee IS NULL OR date_fin_estimee >= CURDATE())` → `ref public_contracts_siren_index 3`. Le même `EXPLAIN` avec `IGNORE INDEX (public_contracts_siren_index)` → `range pc_siren_fin_modif_idx 3 Using index condition` : le plan change, sans perte attendue.
2. Les autres lecteurs gardent leur plan (dev, 2026-10-26). Les 20 derniers marchés de la fiche (`app/Http/Controllers/Company/CompanyEnrichmentController.php:109-112`) passent par `public_contracts_date_notification_index` à rebours pour le SIREN aux 11632 marchés, et par `pc_siren_fin_modif_idx` avec un tri pour un SIREN à 3 marchés. Les totaux de la fiche (`:127-134`) passent par `pc_siren_fin_modif_idx`. Le filtre « Marchés publics (DECP) » des Opportunités (`app/Repository/CompanyRepository.php:385-386`, `whereHas`) passe par `pc_siren_fin_modif_idx` en semi-jointure (`FirstMatch(companies)`). La jointure `p.siren = c.siren` des requêtes d'audit versionnées (`database/audit/complement-divers-sirene.sql`, SM10 et SM12b) passe par `pc_siren_fin_modif_idx`. L'écrivain (`app/Console/Commands/ImportDecpContractsCommand.php:387` et `:393`) ne lit que l'index unique `uid` : chaque ligne écrite tiendra un index de moins à jour. Aucun cache, aucun composant du front ni la page Admin ne dépendent des index (`git grep -n -e public_contracts -e PublicContract -e publicContracts -- app resources/js`).
3. « La migration de la table » veut dire une migration nouvelle (`dropIndex('public_contracts_siren_index')`, et un `down()` qui le recrée par `index('siren')`), pas une retouche de `2026_05_21_000001`, déjà passée en prod : `grep -n "create_public_contracts" database/audit/complement-divers-laravel-prod.txt` → `L4b 54 26 2026_05_21_000001_create_public_contracts_table`. La suite de tests rejoue toutes les migrations sur sa base (`RefreshDatabase` dans 28 fichiers de tests : `git grep -c "RefreshDatabase" -- tests`), donc la nouvelle aussi ; `DecpImportUidGuardTest` ne lit que `uid`.
4. Exécution. `deploy.sh` migre à l'étape 5 (l. 132), après le `down` (l. 73) et avant le redémarrage de nginx, du scheduler et du worker (l. 168), lu avec l'outil Read : aucune requête ne tourne en même temps, donc aucune attente de verrou de métadonnées. Sous MySQL 8.4 (`SELECT @@version` → `8.4.11` en dev ; prod passée en 8.4 par `ef773c6` du 2026-10-16, déploiement non daté ici), supprimer un index secondaire se fait en place, sur les seules métadonnées : quelques secondes au plus, quelle que soit la taille de la table (supposé : documentation de MySQL, non rejoué, base de dev en lecture seule). Hors d'un déploiement, `SELECT @@lock_wait_timeout` → `31536000` en dev : un `ALTER` lancé pendant une longue lecture attendrait jusqu'à un an et bloquerait toutes les requêtes suivantes sur la table ; il ne passe donc que par `deploy.sh`.
5. Place disque. L'index pèse 20.55 Mo en dev : `SELECT index_name, ROUND(stat_value * @@innodb_page_size / 1048576, 2) FROM mysql.innodb_index_stats WHERE database_name = DATABASE() AND table_name = 'public_contracts' AND stat_name = 'size'` → `public_contracts_siren_index 20.55` (prod non mesurée ; supposé environ 33 Mo, en proportion des 791306 lignes). La place libérée reste dans le fichier de la table (`SELECT @@innodb_file_per_table` → `1`) et sert à sa croissance ; la rendre au disque demanderait de reconstruire la table (`OPTIMIZE TABLE`, copie des 382 Mo), inutile ici.
6. Préalables. Aucune sauvegarde de la prod (#125 abandonnée), mais rien n'est perdu, et le `down()` rend l'index. Une migration en échec (nom d'index faux) arrête `deploy.sh` après le `down` (`set -e`, l. 3) : le site reste fermé jusqu'à la reprise à la main (`sed -n 187,189p DEPLOY.md` → « Si une migration échoue à mi-parcours, … relancer `./deploy.sh` ») ; d'où un passage préalable sur la dev et par `composer test`. La fenêtre « hors du lundi 07:30-11:30 Paris » tient au déploiement, pas à l'index : le `down` tuerait `decp:import` en cours (verrou de 240 min, `bootstrap/app.php` l. 499-503), son verrou serait libéré à l'étape 7b (l. 163), et l'import ne repasserait que le lundi suivant.
7. Extension possible. `public_contracts_date_fin_estimee_index` (14.17 Mo en dev, même requête qu'au point 5) n'a que 6 lignes lues en dev depuis le 2026-10-24 09:17:58 UTC (point 1), et aucun lecteur ne filtre sur `date_fin_estimee` sans `siren` : `git grep -n "date_fin_estimee" -- app routes` ne rend que l'écrivain, la fiche (par SIREN) et le bonus (par SIREN). Il est candidat à la même migration, à confirmer en prod par la lecture de `performance_schema` du point 1 (facultatif).


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **(5) « sans alerte lisible » : l'échec était signalé ; manquent la cause et une réparation de l'échec lui-même.**
   - Fiche, Fiabilité (5) : « 18 passages sur 20 en échec … : la table est restée figée du 2026-06-29 au 2026-10-19 sans alerte lisible — R17 ». Les preuves de la table ne parlent d'aucune alerte : `grep -n -i -E "alerte|récapitulatif|digest|R17|R16" database/audit/preuves/public_contracts.md` → vide.
   - Juste : chaque lundi en échec a été signalé. Le récapitulatif du soir range en « ECHECS » toute tâche dont un passage des dernières 24 h a échoué : `grep -n -E "subDay|status === 'failed'|ECHECS" app/Console/Commands/CronDigestCommand.php` → `34: $since = now()->subDay();` · `43: if ($rows->contains(fn ($r) => $r->status === 'failed')) {` · `103: $lines[] = '🔴 ECHECS (' …`. Il existe depuis le 2026-06-01, avant le premier échec du 2026-06-08 : `git log --format='%h %ad' --date=short --follow -- app/Console/Commands/CronDigestCommand.php` → `452c458 2026-06-01`. L'utilisateur le reçoit depuis juin, et son rejeu sur 35 soirs donne « `decp:import` 30 soirs sans ligne et 4 avec un échec » : `sed -n 618,622p database/audit/preuves/cron_runs.md`, et § « Réponses de l'utilisateur du 2026-10-26 » du même fichier. Ce qui manque, c'est la cause : sortie jetée, cause inconnue (preuves Q6 : « Supposé : échecs au téléchargement », « Connection refused » le 2026-08-19 d'après `ba27fc4`) ; la fiche ne l'écrit pas (règle 2).
   - Rattachement : R17 couvre la cause muette (`grep -n -E '^\| R17 ' database/audit/reparations.md` → « Rendre visibles les échecs des tâches planifiées | bodacc_scan_jobs (5), `cron_runs` sans message d'erreur »), pas l'échec de l'import, qu'aucune réparation ne porte (R65 à R68 traitent des doublons, des valeurs, du bonus et de la carte). Le succès du 2026-10-19 suit des changements de Docker sans lien prouvé, et aucun changement de la commande : `git log --since=2026-08-21 --format='%h %ad %s' --date=short -- app/Console/Commands/ImportDecpContractsCommand.php docker-compose.prod.yml` → `ef773c6 2026-10-16 … MySQL 8.0 à 8.4` · `7681f9a 2026-10-13` · `26df456 2026-10-12` · … · `e986182 2026-09-21` (fusion de branche, dernier commit qui touche la commande).
   - Correction proposée : « (5) Import en échec 18 lundis sur 20, du 2026-06-08 au 2026-10-19, cause inconnue (sortie jetée ; supposé : au téléchargement) ; chaque échec signalé « échec » par le récapitulatif du lundi soir, sans la cause ; table figée du 2026-06-29 au 2026-10-19 — R17 pour la cause ; l'échec de l'import, à rattacher (réparation nouvelle, ou issue si le passage du 2026-10-26 a échoué, mesure PC1) ».

2. **(2) Chiffre de dev donné quand la prod est mesurée ; mesure SM11 de prod versée en partie dans les preuves.**
   - Fiche, Fiabilité (2) : « 28193 fins avant la notification en dev ». Preuves, § Mesures de production du 2026-10-25 : SM11 réduite à « 8541 fins nulles, … 365 après 2046 … 12490 lignes de modification ».
   - Juste : la sortie SM11 de prod porte aussi 135001 fins incohérentes, 46858 fins avant la notification, dont 45543 attributions, 51 SIRET d'acheteur qui n'ont pas 14 caractères, et les fins nulles par cause (4069 sans notification, 3246 sans durée, 1433 avec les deux) ; et sa colonne des fins lointaines compte les fins à partir du 2046-01-01, pas « après 2046 ». `grep -n '^SM11' database/audit/complement-divers-sirene-prod.txt` → `SM11 791306 0 8541 4069 3246 1433 8521 0001-01-01 98 2026-10-19 4639-09-24 365 31410 424 99999999999.99 502 1406 12490 135001 46858 45543 51` ; colonnes : `grep -n -A16 "^SELECT 'SM11'" database/audit/complement-divers-sirene.sql` → `SUM(date_fin_estimee >= '2046-01-01') fin_des_2046` … `fin_incoherente` · `fin_avant_notif` · `fin_avant_notif_attribution` · `acheteur_pas_14`.
   - Ampleur de la fusion en prod, que ni la fiche ni les preuves ne chiffrent. Le passage de prod du 2026-10-19 a pris 934501 identifiants (du premier, 383550, au compteur 1318051) pour 554839 lignes créées, sans toucher une ligne de juin : environ 379662 lignes appariées (40.6 %) ont été fondues dans une autre du même `uid`. `grep -n -E '^SM(2|7)\s+(public_contracts|2026-10-19)' database/audit/complement-divers-sirene-prod.txt` → `SM2 public_contracts 2026-05-26 13:33:11 1318051 …` · `SM7 2026-10-19 2026-10-19 554839 383550 1317700 …`. Le calcul suppose qu'une ligne d'`INSERT … ON DUPLICATE KEY UPDATE` prend un identifiant même quand elle met à jour (supposé des preuves, Q1) ; c'est vérifié sur la dev ce jour : le passage du 2026-10-26 a fait passer le compteur de 1722422 (SM2 de dev, preuves l. 49) à 2141048, soit 418626 identifiants, autant que d'insertions comptées, pour 7307 lignes créées et 247837 mises à jour (163482 lignes fondues, 39.1 %). `SELECT auto_increment FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'public_contracts'` → `2141048` ; `SELECT count_insert FROM performance_schema.table_io_waits_summary_by_index_usage WHERE object_schema = DATABASE() AND object_name = 'public_contracts' AND index_name IS NULL` → `418626`. Mode du compteur de prod non mesuré (2 par défaut depuis MySQL 8.0, 2 en dev).
   - Correction proposée : « (2) Lignes d'un même `uid` fondues par l'`upsert` (SIREN et notification de la première, le reste de la dernière) : environ 379662 lignes du fichier du 2026-10-19 fondues dans une autre (déduit du compteur) ; 46858 fins avant la notification, dont 45543 attributions, et 135001 fins incohérentes ; valeurs sans borne : … ». Dans les preuves : verser les colonnes omises de SM11 et écrire « 365 à partir du 2046-01-01 ».

3. **(1) Cause supposée donnée pour sûre.**
   - Fiche, Fiabilité (1) : « la source a changé ses identifiants et l'import ne supprime jamais une ligne absente du dernier fichier ».
   - Juste : la seconde moitié est prouvée par le code (aucune suppression, preuves Q3). La première est supposée dans les preuves, sur un code de lecture des colonnes inchangé depuis le 2026-05-21 : `sed -n 282,283p database/audit/preuves/public_contracts.md` → « … le changement vient de la source (supposé : / fichiers non gardés). »
   - Correction proposée : « la source a changé le format de ses identifiants (supposé : code de lecture inchangé depuis le 2026-05-21, fichiers non gardés) ».

4. **Défaut des preuves absent de la fiche : les SIREN qui n'ont que des lignes de modification.**
   - Preuves, Q8 (6) et § Mesures de production : « 143 à modifications seules » (prod ; 72 en dev) ; leur carte affiche un total de marchés, « 0 actif », une valeur notifiée de 0 et une liste vide, car les actifs, la valeur et la liste ne retiennent que `modification_id = 0` (`sed -n 127,134p app/Http/Controllers/Company/CompanyEnrichmentController.php` ; `PublicContractsCard.tsx` l. 43 : `contracts.filter(c => c.modification_id === 0)`).
   - La fiche n'en dit rien : `sed -n 322p audit-base.md | grep -o -E "modification[a-z]*|143|0 actif"` → vide ; prod : `grep -n '^SM12a' database/audit/complement-divers-sirene-prod.txt` → `SM12a 19662 5215 17158 143` (dernière colonne `sirens_que_des_modifications`).
   - Correction proposée : ajouter « (7) 143 SIREN n'ont que des lignes de modification : leur carte affiche un total, « 0 actif », une valeur notifiée de 0 et aucune ligne ; supposé : la ligne gardée d'un `uid` est la dernière du fichier, une modification (défaut (2)) — avec R66 ».

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### public_contracts$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Fiabilité (5) : échec signalé chaque lundi, cause inconnue ; encore en échec le 2026-10-26, PC1 ; R87).
2. Corrigée dans la fiche (Fiabilité (2) : chiffres de prod de SM11 et fusion du 2026-10-19).
3. Corrigée dans la fiche (Fiabilité (1) : changement de format de la source supposé).
4. Corrigée dans la fiche (Fiabilité (6) : 143 SIREN à modifications seules, R66).

## Écarts A/B tranchés par la fusion (2026-10-25)

Écarts entre les relevés A et B (gardés hors dépôt) qui portent sur cette table ; chaque fait d'un
seul relevé n'est gardé que reprouvé par la commande citée à la question indiquée.

1. Écart A/B tranché : A, Q8 (1), 226208 lignes de juin sur 236467 (95.7 %) ont un jumeau à `uid`
   plus long, de même SIREN, modification, date et montant / B, Q8 (1), 236104 (99.8 %) ont un jumeau
   dont l'`uid` est l'ancien suivi de « _ » et 8 chiffres, de tout SIREN → les deux justes pour leur
   définition ; retenu : 236104 jumeaux par l'`uid`, dont 232667 du même SIREN (comptés deux fois
   pour l'entreprise), 225979 paires identiques sur SIREN, modification, notification et montant.
   Mesure par l'index unique de `uid` ; la forme de A (sous-requête corrélée sur un préfixe), qui a
   tourné plus de 3 h sur dev, n'a pas été relancée. Q8 (1) : `echo "SELECT COUNT(*) paires, … FROM public_contracts n JOIN public_contracts o ON o.uid = LEFT(n.uid, CHAR_LENGTH(n.uid) - 9) WHERE n.uid REGEXP '_[0-9]{8}\$'\G" | $DB` → `paires 240821` `anciens_distincts 236104` `strict_a 225979` `anciens_doubles_meme_siren 232667`.
2. Écart A/B tranché : A, Q9, « 10528 des 11029 SIREN » (SIREN présents dans les deux vagues) / B,
   Q8 (1), 10673 SIREN (SIREN des nouvelles lignes à jumeau) → retenu 10510 SIREN qui ont au moins un
   marché compté deux fois sous leur propre SIREN. Q8 (1) : même commande → `sirens_nouveaux 10673` `sirens_doubles_meme_siren 10510`.
3. Écart A/B tranché : A, Q9 et MP6, 682 cibles à marché actif, 177 à palier plus haut, 62 au ×1.30
   par les doublons / B, Q8 (2) et B11, 661 cibles à bonus, 195 paliers changés → retenu : 661 cibles
   à bonus (les 21 autres cibles de A ont des attributions actives de montant total nul) ; 189
   paliers changés, tous vers le bas, 67 au ×1.30 par les doublons, en ne retirant que l'ancienne ligne
   dont le jumeau porte le même SIREN (A ne retirait que les paires identiques, B toutes les paires,
   même de SIREN différent). Q8 (5) : `sed -n '/^SM10/p' $S` → `SM10 1625 661 53 306 189 189 67 2` ; requête des 682 → `682 661 21`.
4. Écart A/B tranché : A, Q6, « deux passes à la main le 2026-08-20 » / B, Q8 (3), « un passage
   `--force` en dev » → retenu : deux passages, le premier interrompu après 216723 créations, le
   second en `upsert` (`--force`), qui met à jour toutes les lignes du premier. Q6 : `echo "SELECT CONCAT(DATE_FORMAT(created_at, '%H:'), …) creation_par_10_min, COUNT(*) lignes, MIN(updated_at), MAX(updated_at) FROM public_contracts WHERE created_at >= '2026-08-20' GROUP BY creation_par_10_min ORDER BY creation_par_10_min;" | $DB` → `08:10 117935 …09:09:51` · `08:20 98788` · `09:00 4` · `09:10 34705`.
5. Écart A/B tranché : B, Q8 (5), 6322 fins nulles « parce que la notification (3468) ou la durée
   (2031) manque » / A, rien → retenu B complété : 929 lignes n'ont pas de fin alors que notification et
   durée sont là (fusion, Q8 (2)). Q8 (2) : `sed -n '/^SM11/p' $S` → colonne `fin_nulle_notif_et_duree` = `929`.
6. Écart A/B tranché : A, Q8 (2), 62 notifications avant 2000 et 188 fins après 2050 / B, Q8 (4), 60
   avant 1990 et 217 dès 2046 → les deux justes, seuils différents ; retenus les quatre. Q8 (3) : `sed -n '/^SM11/p' $S` → `60 … 217` ; `echo "SELECT SUM(date_notification < '2000-01-01') notif_avant_2000, SUM(date_fin_estimee > '2050-12-31') fin_apres_2050 FROM public_contracts;" | $DB` → `62 188`.
7. Écart A/B tranché : A, Q9, le filtre des Opportunités « retient toute entreprise qui a eu un
   marché, même ancien ou en double » / B, Q9, il « reste juste » → retenu : il teste la présence d'au
   moins un marché, sans date ; les doublons n'y changent rien ; compter un marché ancien est un choix
   de produit, pas un défaut prouvé. Q4, L2 : `sed -n 385,387p app/Repository/CompanyRepository.php` → `$query->whereHas('publicContracts');`.
8. Écart A/B tranché : A, Q8 (1), sur un échantillon de 5000 lignes de juin, 4620 suffixes « _ » + 8
   chiffres, qui ne sont pas la date de notification / B, Q6, sur toutes les lignes, 4989 valeurs, ni
   date, ni SIREN, ni modification → retenu B, reprouvé. Q6 : requête du suffixe → `251272 4989 0 3 0 1 344 9`.
9. Écart A/B tranché : A, Q3, « toute date `AAAA-MM-JJ` acceptée » / B, Q8 (4), `AAAA-MM-JJ` ou
   `JJ/MM/AAAA` → retenu B, complété de `JJ-MM-AAAA`. Q3 : `sed -n 338,375p …ImportDecpContractsCommand.php | grep -E 'return|preg_match|addMonths'` → `'/^(\d{2})[\/\-](\d{2})[\/\-](\d{4})$/'`.
10. Écart A/B tranché : A, Q6, cause des dix échecs supposée au téléchargement / B, Q6, l'import
    « échouait chaque lundi » d'après `ced1438` (identifiants corrompus à 83 % du fichier) → retenu A,
    supposé : les dix échecs finissent dans les 30 s du lancement, trop tôt pour atteindre 83 % du
    fichier quand le passage réussi a duré 4 min ; l'arrêt à 83 % est celui du fichier du 2026-08-20.
    Q6 : requête de `cron_runs` → `failed … 05:30:00` à `05:30:30`, `success 2026-06-29 05:34:08` ; `sed -n 15,22p app/Listeners/RecordCronRun.php | grep -E 'Background'` → `ScheduledBackgroundTaskFinished se déclenche à la *fin réelle* (via`.
11. Écart A/B tranché : A, Q6, « six correctifs le même jour, dont `4559470` » / B, Q6, logique
    inchangée depuis `4559470` hors trois ajouts → retenu B, reprouvé par le `git diff` de Q6.
12. Faits d'un seul relevé, reprouvés (sortie à la question citée) : limite de 30 appels par minute
    (B), L1 ; « + N autres marchés » plafonné à 10 et 3315 SIREN à plus de 20 marchés, jusqu'à 6528
    (B), L1 et Q8 (6) ; bonus absent de l'explication et du détail (B), L3 ; 72 SIREN sans attribution
    (B), Q8 (6) ; fins incohérentes 82165, fins avant notification 28193 et 27303, 147081 ids pris sans
    ligne (B), Q8 (2) ; 1625 cibles et 9404 non cibles (B), Q7 ; note de l'Admin affichée par
    `Admin.tsx` (A), L4 ; aucun cache des trois lecteurs (A), Q4 ; 240363 entreprises vivantes et
    125780 SIREN du stock dans `companies` (A), Q8 (7).
13. Fait d'un seul relevé, non repris : A, Q8 (3), « environ 7.8 % des lignes » gardées (251432 `uid`
    pour 3240022 lignes) : des `uid` gardés ne sont pas des lignes appariées (fusions, Q8 (2)) ; la part
    écartée reste à mesurer hors base (question).

## Chantier B1 — retrait de `public_contracts_siren_index` (2026-11-02, #320)

Migration `2026_11_02_000005_drop_duplicate_indexes`, jouée sur la dev par
`docker compose exec -T app php artisan migrate` (35.60 ms). Taille en prod avant retrait :
`grep -P '^RB3\tpublic_contracts\.' database/audit/remesure-b1-prod.txt` →
`RB3	public_contracts.public_contracts_siren_index	33.58` (Mo).

Deux lecteurs prenaient l'index. Mesures avant à 2026-11-02 21:37:55 UTC, après à 21:39:22 UTC,
sur la dev, de part et d'autre de `migrate`.

1. Le bonus de valorisation (`ValuationCalculator::computePublicContractsBonus()`), pour un SIREN
   à 3 marchés :
   `docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$MYSQL_DATABASE" -e "EXPLAIN SELECT SUM(montant) FROM public_contracts WHERE siren = \"071501571\" AND modification_id = 0 AND (date_fin_estimee IS NULL OR date_fin_estimee >= CURDATE())"'`

   Avant :
   ```
   type ref · possible_keys pc_siren_fin_modif_idx,public_contracts_siren_index,public_contracts_date_fin_estimee_index · key public_contracts_siren_index · key_len 38 · ref const · rows 3 · filtered 5.13 · Using where
   ```
   Après :
   ```
   type range · possible_keys pc_siren_fin_modif_idx,public_contracts_date_fin_estimee_index · key pc_siren_fin_modif_idx · key_len 44 · rows 3 · filtered 100.00 · Using index condition
   ```
   Mêmes 3 lignes lues ; les conditions sur la date de fin et la modification se filtrent dans
   l'index (`Using index condition`) au lieu d'après lecture des lignes.

2. Le filtre « avec marchés publics » des Opportunités (`CompanyRepository`,
   `whereHas('publicContracts')`) :
   `docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$MYSQL_DATABASE" -e "EXPLAIN SELECT COUNT(*) FROM companies WHERE EXISTS (SELECT 1 FROM public_contracts WHERE companies.siren = public_contracts.siren) AND companies.deleted_at IS NULL"'`

   Avant :
   ```
   companies        ALL · key NULL · rows 212884 · Using where
   public_contracts ref · possible_keys pc_siren_fin_modif_idx,public_contracts_siren_index · key public_contracts_siren_index · key_len 38 · ref laravel.companies.siren · rows 42 · Using where; Using index; FirstMatch(companies)
   ```
   Après :
   ```
   companies        ALL · key NULL · rows 212884 · Using where
   public_contracts ref · possible_keys pc_siren_fin_modif_idx · key pc_siren_fin_modif_idx · key_len 38 · ref laravel.companies.siren · rows 49 · Using where; Using index; FirstMatch(companies)
   ```
   Même accès (`ref` sur `siren`, 38 octets, index couvrant, arrêt au premier marché trouvé). La
   colonne `rows` est une estimation de l'optimiseur, tirée des statistiques de l'index choisi :
   42 et 49 ne sont pas des comptes.

Les deux autres lecteurs filtrés par `siren`, les 20 derniers marchés et les totaux de la fiche
(`CompanyEnrichmentController`, `publicContracts()`), passaient déjà par `pc_siren_fin_modif_idx`
(Q10, point 2). Plans après seulement (2026-11-02 21:45:09 UTC), même SIREN à 3 marchés :

- `docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$MYSQL_DATABASE" -e "EXPLAIN SELECT * FROM public_contracts WHERE siren = \"071501571\" ORDER BY date_notification DESC LIMIT 20"'`
  ```
  type ref · possible_keys pc_siren_fin_modif_idx · key pc_siren_fin_modif_idx · key_len 38 · ref const · rows 3 · Using filesort
  ```
- `docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$MYSQL_DATABASE" -e "EXPLAIN SELECT COUNT(*), SUM(CASE WHEN modification_id = 0 THEN montant ELSE 0 END) FROM public_contracts WHERE siren = \"071501571\""'`
  ```
  type ref · possible_keys pc_siren_fin_modif_idx · key pc_siren_fin_modif_idx · key_len 38 · ref const · rows 3
  ```

Pendant les mesures, aucune tâche planifiée n'écrit la table : entre 22:37 et 22:40 Paris,
`bootstrap/app.php` ne lance que les `*:warm` de 30 min, aux créneaux :00 et :30, qui ne font que
lire.
