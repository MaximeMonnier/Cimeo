# company_officers

Preuves fusionnées des relevés A et B (#289, étape 3 de `database/audit/METHODE.md`), 2026-10-22.
Commandes relancées le 2026-10-22 entre 15:42 et 17:45 UTC, au commit `cdc30e6`, depuis la racine
du dépôt.

- `$DB` = `docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
  (base de dev, `SELECT` et `SHOW` seulement, chaque lot précédé de
  `SET SESSION TRANSACTION READ ONLY;`). `$DBu` : la même, avec `--default-character-set=utf8mb4`
  après `mysql`, pour les comparaisons à un libellé accentué (le client de dev est sinon en latin1,
  voir `bodacc_announcements.md`). La base de dev tourne en UTC ; l'application écrit ses colonnes
  `timestamp` en UTC (`grep -n "'timezone'" config/app.php` → `68: 'timezone' => 'UTC',`).
- `$P` = `database/audit/mesures-prod-2026-10-20.txt` (relevé de prod du 2026-10-20, versionné à
  10:16 Paris par `a7d840b`).
- `$C` = sortie de dev de `database/audit/complement-entreprises.sql` (EN6), prise le 2026-10-22 à
  14:51 UTC, gardée hors dépôt, recopiée ici. Cette requête n'a pas encore tourné en prod.
  (Corrigé par la prod : lancée le 2026-10-24, avec OF1 à OF3, dernière section.)
- `OF1` à `OF3` : requête proposée pour la prod, écrite en entier dans la section « Mesures de
  prod manquantes » ; sa sortie de dev du 2026-10-22 à 17:23 UTC sert aussi de preuve plus haut.
- `$PC` = `database/audit/complement-entreprises-prod.txt`, sortie de prod de
  `complement-entreprises.sql` (EN6, OF1 à OF3 repris tels quels), du 2026-10-24 de 11:52:55 à
  11:54:47 Paris (dernière section).
- La base de dev a été restaurée le 2026-08-17 (voir `bodacc_scan_jobs.md`, Q7) ; ses crons
  continuent d'y écrire les dirigeants de l'Annuaire. Ses chiffres ne sont pas ceux de la prod.
- Écrivains nommés W1 à W6 (Q3), lecteurs L1 à L7 (Q4).

## Q1 — Schéma

- Colonnes et index (dev) : `company_id` obligatoire, clé étrangère vers `companies (id)` en
  `ON DELETE CASCADE` (les lignes partent avec l'entreprise supprimée) ; `name` et `role`
  obligatoires, en texte libre ; `role_type` ENUM (liste fermée) `executive`, `board`, `officer`,
  `legal`, défaut `executive` ; `type` ENUM `pp`, `pm`, défaut `pp` ; `appointment_date`,
  `removal_date`, `birth_date` en `date` ; `nationality`, `address` ; `is_active` défaut 1 ;
  `source` en texte libre ; `source_url`. Aucun index unique. Index `company_id`,
  `(company_id, role_type)`, `appointment_date` et `co_company_birth_active_idx`
  `(company_id, birth_date, is_active)` ; `company_id` seul est le préfixe des deux composites.
  `echo "SHOW CREATE TABLE company_officers\G" | $DB`
  ```
  `company_id` bigint unsigned NOT NULL, `name` varchar(255) … NOT NULL, `role` varchar(255) … NOT NULL,
  `role_type` enum('executive','board','officer','legal') … NOT NULL DEFAULT 'executive',
  `appointment_date` date DEFAULT NULL, `removal_date` date DEFAULT NULL,
  `type` enum('pp','pm') … NOT NULL DEFAULT 'pp', `nationality` varchar(255) … DEFAULT NULL,
  `birth_date` date DEFAULT NULL, `address` text …, `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `source` varchar(255) … DEFAULT NULL, `source_url` text …,
  KEY `company_officers_company_id_index` (`company_id`),
  KEY `company_officers_company_id_role_type_index` (`company_id`,`role_type`),
  KEY `company_officers_appointment_date_index` (`appointment_date`),
  KEY `co_company_birth_active_idx` (`company_id`,`birth_date`,`is_active`),
  CONSTRAINT `company_officers_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
  ) ENGINE=InnoDB AUTO_INCREMENT=443293
  ```
- Une clé étrangère entrante : `procedure_timeline.related_officer_id`, en `ON DELETE SET NULL`
  (la colonne passe à `NULL` quand le dirigeant est supprimé). Jamais écrite : 0 ligne sur 101732
  en dev, 0 en prod.
  `echo "SELECT rc.table_name, rc.constraint_name, rc.referenced_table_name, rc.delete_rule FROM information_schema.referential_constraints rc WHERE rc.constraint_schema = DATABASE() AND (rc.referenced_table_name IN ('company_officers','financial_data') OR rc.table_name IN ('company_officers','financial_data')); SELECT COUNT(*), SUM(related_officer_id IS NOT NULL) FROM procedure_timeline;" | $DB` ;
  `grep -n -o -E '"related_officer_id":[0-9]+' $P`
  ```
  company_officers	company_officers_company_id_foreign	companies	CASCADE
  financial_data	financial_data_company_id_foreign	companies	CASCADE
  procedure_timeline	procedure_timeline_related_officer_id_foreign	company_officers	SET NULL
  101732	0
  27:"related_officer_id":0
  ```
- Trois migrations, aux lots 4, 9 et 29 de dev : création le 2025-12-07 (`4f5c592`) ;
  `nationality`, `birth_date`, `address`, `is_active` le 2025-12-11 (`3c00450`, migration commune
  avec `financial_data`) ; index `co_company_birth_active_idx` le 2026-08-14 (`df650ea`, pour le
  filtre d'âge de la carte ; commentaires retouchés par `7d3426f` et `5d996dc`).
  `for f in database/migrations/2025_12_07_120001_create_company_officers_table.php database/migrations/2025_12_11_184015_add_pappers_fields_to_officers_and_financial_data.php database/migrations/2026_08_14_000002_add_birth_date_index_to_company_officers.php; do git log --follow --format='%h %ad %s' --date=short -- "$f"; done` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration LIKE '%officer%' ORDER BY id;" | $DB`
  ```
  4f5c592 2025-12-07 migration et services
  3c00450 2025-12-11 ajout de pappers
  5d996dc 2026-09-22 chore(claude): rendre autonomes les commentaires qui renvoyaient vers la doc
  7d3426f 2026-08-14 chore(comments): nettoyage et condensation des commentaires
  df650ea 2026-08-14 feat(carte): âge du dirigeant — filtre, colonne, et composant de filtre partagé
  2025_12_07_120001_create_company_officers_table	4
  2025_12_11_184015_add_pappers_fields_to_officers_and_financial_data	9
  2026_08_14_000002_add_birth_date_index_to_company_officers	29
  ```
- Compteur et identifiants (dev) : table recréée par la restauration du 2026-08-17 ; compteur à
  443293 pour 423945 lignes ; ids de 3 à 443292. L'Annuaire supprime puis réinsère ses lignes à
  chaque passage (Q3 W1) : l'écart entre compteur et nombre de lignes en vient (supposé).
  `echo "SET SESSION information_schema_stats_expiry = 0; SELECT table_name, create_time, auto_increment FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('financial_data', 'company_officers'); SELECT 'financial_data' t, COUNT(*), MIN(id), MAX(id) FROM financial_data UNION ALL SELECT 'company_officers', COUNT(*), MIN(id), MAX(id) FROM company_officers;" | $DB`
  ```
  company_officers	2026-08-17 15:07:38	443293
  company_officers	423945	3	443292
  ```

## Q2 — Modèle

- `app/Models/CompanyOfficer.php` : pas de `$table` (nom déduit par Eloquent) ; `$fillable` = les
  13 colonnes de données ; `$casts` : les trois dates en `date`, `is_active` en `boolean` ; relation
  `company()`. Ni scope, ni `booted()`, ni `SoftDeletes`. Inverse `Company::officers()`. Aucun écart
  de nom avec le schéma. Inchangé depuis le 2025-12-11.
  `grep -v -E '^\s*(\*|/\*\*|\*/|//)' app/Models/CompanyOfficer.php` ; `sed -n 92,95p app/Models/Company.php` ;
  `git log --format='%h %ad %s' --date=short -- app/Models/CompanyOfficer.php`
  ```
  protected $fillable = [ 'company_id', 'name', 'role', 'role_type', 'appointment_date', 'removal_date', 'type',
      'nationality', 'birth_date', 'address', 'is_active', 'source', 'source_url', ];
  protected $casts = [ 'appointment_date' => 'date', 'removal_date' => 'date', 'birth_date' => 'date', 'is_active' => 'boolean', ];
  return $this->belongsTo(Company::class);
  public function officers() { return $this->hasMany(CompanyOfficer::class);
  3c00450 2025-12-11 ajout de pappers
  4f5c592 2025-12-07 migration et services
  ```
- Le retrait d'une entreprise (suppression douce) garde ses dirigeants ; seule la suppression
  définitive les emporte, par la clé étrangère (Q1).
  `sed -n 18p app/Models/Company.php`
  ```
  // Ne pas cascader : financialData, officers, bodaccAnnouncements (garder pour audit)
  ```
- Valeurs écrites : `source` `annuaire`, `inpi`, `inpi_formalites`, `pappers` ; `role_type` hors
  défaut seulement par Pappers (`officer` si la qualité contient « liquidat », « syndic » ou
  « mandataire », `legal` pour « juge », `board` pour « administrateur » ou « conseil »), toutes
  dans l'ENUM ; `type` `pm` seulement par Pappers. Dev : jamais `legal`.
  `git grep -n -E "'source' *=> *'(annuaire|pappers|inpi|inpi_formalites)'" -- app/Services app/Console/Commands/ImportInpiFormalitesCommand.php` ;
  `sed -n '270,284p' app/Services/PappersService.php`
  ```
  app/Console/Commands/ImportInpiFormalitesCommand.php:526:                    'source'     => 'inpi_formalites',
  app/Services/AnnuaireEntreprisesService.php:260:                'source'     => 'annuaire',
  app/Services/InpiEnrichmentService.php:406:                        'source'     => 'inpi',
  app/Services/PappersService.php:249:                'source'           => 'pappers',
  app/Services/PappersService.php:318:                'source'          => 'pappers',
  if (str_contains($q, 'liquidat') || str_contains($q, 'syndic') || str_contains($q, 'mandataire')) { return 'officer';
  if (str_contains($q, 'juge')) { return 'legal';
  if (str_contains($q, 'administrateur') || str_contains($q, 'conseil')) { return 'board';
  return 'executive'; // PDG, DG, Directeur, Gérant…
  ```
  (`PappersService.php:318` est l'écriture des comptes.)
- `role` n'a pas de forme commune : qualité en clair pour l'Annuaire et Pappers, libellé traduit
  par `RoleDirigeant::fromCode()` pour l'API INPI, code numérique brut pour l'import du stock RNE
  (Q3, Q8 (1)). `RoleDirigeant` le dit, et traduit `30` par « Président », `40` par « Directeur
  Général » ; il masque à l'affichage les codes qu'il ne connaît pas (`73`, `53`, `29`…).
  `sed -n '8,11p;26,33p;64,70p' app/Support/RoleDirigeant.php`
  ```
  * ⚠️ `company_officers.role` est **hétérogène selon la source d'enrichissement** : libellé en clair
  *    via Pappers (« Gérant », « Entrepreneur individuel »), code catégorie INPI via l'import RNE
  *    (« 30 », « 73 »…). Mesuré en base : sur les 43 391 dirigeants datés, les valeurs les plus
  *    fréquentes sont des CODES (30 → 14 048, 73 → 12 999, 40 → 8 897).
  '30' => 'Président', '40' => 'Directeur Général', '50' => 'Gérant', '60' => 'Administrateur', '66' => 'Président du CA', '67' => 'Gérant',
  if (! ctype_digit($role)) { return $role; }
  $label = self::fromCode($role);
  return $label === self::FALLBACK ? null : $label;
  ```

## Q3 — Écrivains

Recherche : `git grep -n -E "company_officers|CompanyOfficer|->officers\(|'officers'|officers as |whereDoesntHave\('officers'|whereHas\('officers'" -- app routes bootstrap config resources/js`
(écrivains ci-dessous, lecteurs en Q4). Aucun cron n'écrit la table directement :
`grep -n -E "import-formalites|enrich-inpi" bootstrap/app.php` ne rend que `bodacc:enrich-inpi`
(qui écrit `bodacc_scan`) et le cron `companies:enrich-inpi` commenté (W2).

- W1 — Annuaire (`AnnuaireEntreprisesService::syncOfficers()`), `source = 'annuaire'` : à chaque
  enrichissement Annuaire qui rend des dirigeants, garde les personnes physiques hors commissaires
  aux comptes ; s'il en reste une, supprime les lignes `annuaire` de l'entreprise et insère `name`
  (prénoms et nom), `role` (qualité, repli « Dirigeant »), `role_type = 'executive'`,
  `type = 'pp'`, `nationality`, `is_active = true`. Jamais de date de naissance ni de nomination.
  S'il n'en reste aucune, rien n'est supprimé (B). Depuis le 2026-03-25 (`c417ade`). Déclencheurs :
  `enrich:annuaire` chaque jour à 12:00 Paris (entreprises sans succès Annuaire au journal) et le
  dimanche à 23:00 Paris avec `--missing-address --targets-only` (cibles sans adresse) ; boutons
  « Annuaire » de la fiche entreprise et de la fiche vendeur.
  `sed -n '221,223p;242,247p;258,267p;272,281p' app/Services/AnnuaireEntreprisesService.php` ;
  `git log --format='%h %ad %s' --date=iso -S'syncOfficers' -- app/Services/AnnuaireEntreprisesService.php` ;
  `sed -n '377,378p;391,392p' bootstrap/app.php` ; `sed -n '66,72p' app/Console/Commands/EnrichFromAnnuaireCommand.php`
  ```
  if (!empty($data['dirigeants']) && is_array($data['dirigeants'])) { $this->syncOfficers($company, $data['dirigeants']);
  if (($d['type_dirigeant'] ?? '') !== 'personne physique') { continue; } if (in_array($d['qualite'] ?? '', $excluded, true)) { continue; }
  'company_id' => $company->id, 'source' => 'annuaire', 'name' => $fullName, 'role' => $d['qualite'] ?? 'Dirigeant',
  'role_type' => 'executive', 'type' => 'pp', 'nationality' => $d['nationalite'] ?? null, 'is_active' => true,
  if (empty($toInsert)) { return; }
  CompanyOfficer::where('company_id', $company->id) ->where('source', 'annuaire') ->delete(); CompanyOfficer::insert($toInsert);
  c417ade 2026-03-25 21:50:48 +0100 fix api inpi
  $schedule->command('enrich:annuaire') ->dailyAt('12:00')
  $schedule->command('enrich:annuaire --missing-address --targets-only') ->weeklyOn(0, '23:00')
  // Exclure les entreprises déjà enrichies (avec enrichment_logs source=annuaire)
  $query->whereDoesntHave('enrichmentLogs', function ($q) { $q->where('source_type', 'annuaire') ->where('status', 'success');
  ```
- W2 — API INPI (`InpiEnrichmentService::enrichCompany()`), `source = 'inpi'` : `updateOrCreate`
  sur `(company_id, source)`, une ligne par entreprise : `name`, `role` = code `roleEntreprise`
  traduit par `RoleDirigeant::fromCode()` (« Dirigeant » pour un code inconnu, « Entrepreneur
  individuel » pour une personne physique), `role_type = 'executive'`, `type = 'pp'`,
  `is_active = true`. Le dirigeant retenu est le premier pouvoir à personne physique, quelle que soit
  sa fonction. La date de naissance est lue (`parseCompanyData()`) mais pas écrite (D3, #194) ; elle
  reste dans `companies.inpi_raw`. Déclencheurs : `companies:enrich-inpi`, planifié par un commit du
  2026-03-17 (`eccf77e`) et commenté par un commit du 2026-04-17 (`d2419e0`), sans date de mise en
  prod connue (corrigé après la relecture : ce sont des dates de commits) ; bouton « INPI » de la fiche entreprise
  (`POST /api/companies/{siren}/enrich/inpi`, routé vers `MesDonneesController::enrichInpi()`,
  `EntrepriseDetails.tsx:184`) ; bouton « INPI » de la fiche vendeur, qui enrichit aussi
  l'entreprise connue. Le bouton INPI de la fiche cession n'écrit que `bodacc_scan`
  (`enrichSiren()`). Écart A/B tranché : les boutons sont sur la fiche entreprise (A) ; la page
  « Mes données » n'a aucun bouton (B les y plaçait : la route passe par son contrôleur).
  `sed -n '198,216p;401,415p' app/Services/InpiEnrichmentService.php` ; `sed -n '188,190p' bootstrap/app.php` ;
  `for c in eccf77e d2419e0; do git show $c -- bootstrap/app.php | grep -E "^[-+].*companies:enrich-inpi --limit"; done` ;
  `sed -n 52p routes/web.php` ; `sed -n '49,52p' app/Http/Controllers/ModuleVendeur/VendeurEnrichmentController.php` ;
  `sed -n 44p app/Http/Controllers/ModuleCessions/CessionsEnrichmentController.php` ;
  `grep -n -E "enrich|inpi|pappers|Enrich" resources/js/pages/MesDonnees.tsx` → vide
  ```
  foreach ($pouvoirs as $pouvoir) { if (data_get($pouvoir, 'individu') === null) { continue; } …
      $parsed['fonction_dirigeant']       = $this->mapRoleCode((string) $role);
      $parsed['date_naissance_dirigeant'] = data_get($pouvoir, 'individu.descriptionPersonne.dateDeNaissance') ?: null;
      break;
  CompanyOfficer::updateOrCreate( [ 'company_id' => $company->id, 'source' => 'inpi', ],
      [ 'name' => $parsed['nom_dirigeant'], 'role' => $parsed['fonction_dirigeant'] ?? 'Dirigeant', 'role_type' => 'executive', 'type' => 'pp', 'is_active' => true, ] );
  // DÉSACTIVÉ — Module Reprise INPI (quota basculé sur Module Cessions)
  // Réactiver quand Module Cessions sera suffisamment enrichi (~96 jours à 5000/j)
  // $schedule->command('companies:enrich-inpi --limit=5000')
  +        $schedule->command('companies:enrich-inpi --limit=4000')        (eccf77e, 2026-03-17)
  +        //   php artisan companies:enrich-inpi --limit=5000               (d2419e0, 2026-04-17)
  -        $schedule->command('companies:enrich-inpi --limit=5000')
  +        // $schedule->command('companies:enrich-inpi --limit=5000')
  Route::post('/api/companies/{siren}/enrich/inpi', [MesDonneesController::class, 'enrichInpi'])->name('api.enrich.inpi');
  $company = Company::where('siren', $siren)->whereNull('deleted_at')->first(); if ($company) { $service->enrichCompany($company, force: true);
  $result = $service->enrichSiren($siren, force: true);
  ```
- W3 — `inpi:import-formalites` (`ImportInpiFormalitesCommand`), `source = 'inpi_formalites'`,
  lancé à la main sur le stock des formalités du RNE (aucun cron). Sélection : SIREN de `companies`
  non retirés ; une seule ligne par entreprise, insérée seulement si l'entreprise n'a pas déjà une
  ligne `inpi_formalites`, jamais mise à jour ensuite. Le dirigeant retenu est le premier pouvoir à
  personne physique (`break`), quelle que soit sa fonction. Écrit `name`, `role` = libellé de
  `qualites[0]` s'il existe, sinon le code `roleEntreprise` brut, `birth_date` (« AAAA-MM »
  complété en « AAAA-MM-01 », valeur illisible mise à `NULL`), `is_active = true` ; `role_type` et
  `type` prennent leur défaut (`executive`, `pp`).
  `sed -n '81,84p;444,470p;520,529p;675,698p' app/Console/Commands/ImportInpiFormalitesCommand.php`
  ```
  $companySirenMap = DB::table('companies') ->whereNotNull('siren')->where('siren', '!=', '') ->whereNull('deleted_at') ->pluck('id', 'siren')
  foreach ((array) $pouvoirs as $pouvoir) { $desc = data_get($pouvoir, 'individu.descriptionPersonne'); if (! $desc) { continue; } …
      $qualites = $pouvoir['qualites'] ?? $pouvoir['roles'] ?? []; if (is_array($qualites) && ! empty($qualites)) { $fonctionDirigeant = $qualites[0]['libelle'] ?? null; }
      $fonctionDirigeant ??= $pouvoir['roleEntreprise'] ?? null;
      break; // Premier dirigeant physique uniquement
  $officerBatch[] = [ 'company_id' => $companyId, 'name' => $parsed['nom_dirigeant'], 'role' => $parsed['fonction_dirigeant'] ?? 'Dirigeant',
      'birth_date' => $parsed['date_naissance_dirigeant'], 'is_active' => true, 'source' => 'inpi_formalites', …
  // Ne pas dupliquer si un officer source=inpi_formalites existe déjà pour ce company_id
  if ($d && preg_match('/^\d{4}-\d{2}$/', $d)) { $r['birth_date'] = $d . '-01'; } elseif (! $d || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) { $r['birth_date'] = null; }
  DB::table('company_officers')->insert(array_values($toInsert));
  ```
- W4 — Pappers (`PappersService::extractOfficers()`), `source = 'pappers'` : dans la transaction de
  l'enrichissement (voir `financial_data.md`, Q3 W3), supprime les lignes `pappers` puis crée chaque
  représentant : `name`, `role` (qualité), `role_type` (Q2), `type` `pp` ou `pm`,
  `appointment_date`, `removal_date`, `nationality`, `birth_date`, `address`,
  `is_active = empty(date_fin_de_poste)`. Déclencheurs : `opportunities:enrich` (aucun cron) et le
  bouton « Pappers » de la fiche entreprise.
  `sed -n '226,256p' app/Services/PappersService.php`
  ```
  CompanyOfficer::where('company_id', $company->id) ->where('source', 'pappers') ->delete();
  $type = isset($rep['personne_morale']) && $rep['personne_morale'] === true ? 'pm' : 'pp';
  'appointment_date' => $rep['date_prise_de_poste'] ?? null, 'removal_date' => $rep['date_fin_de_poste'] ?? null,
  'nationality' => $rep['nationalite'] ?? null, 'birth_date' => $rep['date_de_naissance'] ?? null, 'is_active' => empty($rep['date_fin_de_poste']),
  CompanyOfficer::create($officerData);
  ```
- W5 — Cascade : `companies:purge --days=90` (le 1er du mois à 03:30 Paris) supprime
  définitivement les entreprises retirées depuis 90 jours, et leurs dirigeants avec. Prod : aucune
  entreprise retirée le 2026-10-20 (voir `financial_data.md`, Q3 W5).
- W6 — `DevDataSeeder::attachOfficers()` (fabrique `CompanyOfficerFactory`, état `liquidateur()`),
  qui refuse de tourner hors des environnements `local` et `testing`.
  `sed -n '27p;144p;149p;157p' database/seeders/DevDataSeeder.php`
  ```
  if (!app()->environment('local', 'testing')) {
  private function attachOfficers($companies, bool $liquidateur = false): void
  $officer  = CompanyOfficer::factory()->for($company);
  CompanyOfficer::factory()->for($company)->liquidateur()->create();
  ```
- Seul Pappers écrit `is_active` à faux, `removal_date`, `appointment_date` et `address` ; aucun
  écrivain ne pose `source_url` (l'autre `is_active => false` du code vise la table `listings`).
  `git grep -n -E "is_active'? *=> *(false|0|empty)" -- app` ; `sed -n 124p app/Repository/ListingRepository.php`
  ```
  app/Repository/ListingRepository.php:128:                'is_active'  => false,
  app/Services/PappersService.php:248:                'is_active'        => empty($rep['date_fin_de_poste']),
          DB::table('listings')
  ```
- Dev, par source (2026-10-22, 17:35 UTC) : `annuaire` 376973 lignes pour 207381 entreprises ;
  `inpi` 2680 pour 2680 ; `inpi_formalites` 43597 pour 43597, dont 42851 datées et 40487 au rôle
  en code numérique ; `pappers` 695 pour 480, seules lignes à `role_type` autre qu'`executive`
  (41), à `type = 'pm'` (125), à date de nomination (676). Aucune ligne inactive, aucune date de
  fin de mandat, aucune `source_url`.
  `echo "SELECT source, COUNT(*) n, COUNT(DISTINCT company_id) entreprises, SUM(role_type='executive') exec, SUM(role_type='board') board, SUM(role_type='officer') officer, SUM(role_type='legal') legal, SUM(type='pm') pm, SUM(appointment_date IS NOT NULL) nomination, SUM(removal_date IS NOT NULL) fin, SUM(birth_date IS NOT NULL) naissance, SUM(is_active = 0) inactifs, SUM(NULLIF(source_url,'') IS NOT NULL) url, SUM(role REGEXP '^[0-9]+\$') role_code, MIN(created_at), MAX(created_at) FROM company_officers GROUP BY source ORDER BY source;" | $DB`
  ```
  source	n	entreprises	exec	board	officer	legal	pm	nomination	fin	naissance	inactifs	url	role_code	MIN(created_at)	MAX(created_at)
  annuaire	376973	207381	376973	0	0	0	0	0	0	0	0	0	0	2026-03-27 11:00:00	2026-10-21 10:00:31
  inpi	2680	2680	2680	0	0	0	0	0	0	0	0	0	0	2026-04-09 21:05:01	2026-09-25 16:19:36
  inpi_formalites	43597	43597	43597	0	0	0	0	0	0	42851	0	0	40487	2026-04-29 16:04:24	2026-04-29 17:41:14
  pappers	695	480	654	36	5	0	125	676	0	540	0	0	0	2025-12-11 18:57:01	2025-12-11 19:09:58
  ```

## Q4 — Lecteurs

- L1 — Fiche entreprise `/entreprise/{siren}` : `fetch` de `GET /api/companies/{company}/enrichment`
  (`EntrepriseDetails.tsx:160`) ; `CompanyEnrichmentController::show()`
  (`CompanyEnrichmentController.php:79-90`) rend tous les dirigeants sans `removal_date`, toutes
  sources, triés par date de nomination. `OfficersListCard` (`EntrepriseDetails.tsx:406`) affiche
  « n personnes en fonction », le nom, l'âge calculé côté front (18 à 110 ans), `role` tel quel et
  un badge tiré de `role_type` (« Direction » pour `executive`)
  (`OfficersListCard.tsx:22,29-34,49,76,85-87`). `has_officers` met une coche verte au bouton
  « Pappers » (`EntrepriseDetails.tsx:247`). Aucun cache.
  `sed -n '79,90p' app/Http/Controllers/Company/CompanyEnrichmentController.php` ;
  `sed -n '22p;30p;49p;76p' resources/js/components/entreprise-details/OfficersListCard.tsx`
  ```
  $officers = $company->officers() ->whereNull('removal_date') ->orderBy('appointment_date', 'desc') ->get()
      ->map(fn($officer) => [ 'id' => …, 'full_name' => $officer->name, 'role' => $officer->role, 'role_type' => $officer->role_type,
        'appointment_date' => $officer->appointment_date, 'birth_date' => $officer->birth_date?->format('Y-m-d'), ]);
  return age >= 18 && age <= 110 ? age : null;
  executive: { label: "Direction", color: "default" },
  {officers.length} personne{officers.length > 1 ? 's' : ''} en fonction
  <p className="text-sm text-muted-foreground">{officer.role}</p>
  ```
- L2 — Carte d'accueil `/` et son export `/export.csv`, couches reprises et annonces (la couche
  vendeurs porte son propre âge, `layerKnowsAge()`) :
  - filtre « Âge du dirigeant » des reprises : `EXISTS` sur un dirigeant actif daté dans la fenêtre
    de dates (`CompanyRepository.php:346-362`) ; un dirigeant sans date exclut l'entreprise dès
    qu'une borne est posée ;
  - colonnes « Dirigeant », « Fonction dirigeant », « Âge dirigeant » : `getActiveOfficersBySirens()`
    (`CompanyRepository.php:705-724`) rend les dirigeants actifs datés ; `attachDirigeants()`
    (`CarteController.php:1283-1335`) retient celui de la tranche filtrée, sinon le plus âgé parmi
    les âges plausibles (18 à 110 ans), sinon le premier lu ; fonction affichée par
    `RoleDirigeant::label()` (l. 1330), qui masque un code inconnu ; export l. 75 et 384-386 ;
  - texte d'aide affiché dès qu'un âge est filtré : « L'âge du dirigeant est connu sur 89 % des
    reprises et 72 % des vendeurs » (`Carte.tsx:2323-2327`).
  Aucun cache : le seul `Cache::remember` de `CarteController` compte la couche Marché (l. 614).
  `sed -n '350,361p;711,721p' app/Repository/CompanyRepository.php` ;
  `sed -n '1311,1331p' app/Http/Controllers/CarteController.php` ; `sed -n '2325,2327p' resources/js/pages/Carte.tsx`
  ```
  $q->from('company_officers') ->whereColumn('company_officers.company_id', 'companies.id') ->where('company_officers.is_active', true)
      ->whereNotNull('company_officers.birth_date'); if ($bornBefore !== null) { $q->where('company_officers.birth_date', '<=', $bornBefore); } …
  ->join('company_officers', 'company_officers.company_id', '=', 'companies.id') ->whereIn('companies.siren', $sirens) ->whereNull('companies.deleted_at')
      ->where('company_officers.is_active', true) ->whereNotNull('company_officers.birth_date')
  'age' => AgeDirigeant::fromBirthDate($o->birth_date), ] ) … ->sortByDesc(fn ($o) => $o['age'] ?? -1)
  $retenu = $candidats->first(fn ($o) => $o['age'] !== null && ($ageMin === null || $o['age'] >= $ageMin) && ($ageMax === null || $o['age'] <= $ageMax)) ?? $candidats->first();
  $r['dirigeant_role'] = RoleDirigeant::label($retenu['role'] ?? null);
  L'âge du dirigeant est connu sur 89 % des
  reprises et 72 % des vendeurs : filtrer dessus
  écarte les entreprises dont il est inconnu.
  ```
- L3 — Page Admin : tuile « Dirigeant connu » = cibles ayant au moins une ligne, toutes sources,
  datée ou non (`AdminStatusService.php:86,91,219`), cache `admin.status.aggregates` de 600 s,
  réchauffé toutes les 4 min.
  `sed -n '86p;91p;219p' app/Services/AdminStatusService.php`
  ```
  SUM(c.deleted_at IS NULL AND c.is_target = 1 AND co.company_id IS NOT NULL)         AS with_officer
  LEFT JOIN (SELECT DISTINCT company_id FROM company_officers)                            co ON co.company_id = c.id
  ['label' => 'Dirigeant connu',                     'value' => (int) $c->with_officer,
  ```
- L4 — Page « Mes données » (`/mes-donnees`) : compte les dirigeants et les dirigeants `pappers`
  (`MesDonneesController.php:43,46,214-216`) dans une clé `enrichments` qu'aucun composant ne lit
  (voir `financial_data.md`, Q4 L8). Écart A/B tranché : aucune pastille « Pappers » ne s'affiche
  (B en citait une).
- L5 — Sélections : `enrich:annuaire --missing-officers` (entreprises sans aucun dirigeant, sans
  cron, `EnrichFromAnnuaireCommand.php:49-51`) ; `opportunities:enrich` saute les entreprises qui
  ont un dirigeant `pappers` (`EnrichTopOpportunities.php:84,114`) ; W3 saute celles qui ont une
  ligne `inpi_formalites` (`ImportInpiFormalitesCommand.php:676-683`).
- L6 — Aucun score ni valorisation ne lit la table : le score et la population vendeur lisent le
  dirigeant dans `bodacc_scan`. La seule commande `*:warm` qui la lit est `admin:warm-status`, par
  `AdminStatusService` (L3). Un seul test la touche, qui fige la
  date de naissance non écrite et la traduction des codes `30` et `40`, marqué « Défaut corrigé par
  D3 (#194) ».
  `git grep -n -E "officers\b|->officers|'officers|officers\(\)|company_officers" -- app/Services/Scoring app/Services/Valuation app/Console/Commands/*Warm* app/Repository/VendeurRepository.php app/Repository/AnalyticsRepository.php app/Console/Commands/RebuildVendeurPotentielsCommand.php`
  → vide (code de retour 1) ;
  `git grep -l -E "company_officers|CompanyOfficer|officers" -- tests` ;
  `sed -n '238p;258,260p;267,268p' tests/Unit/Services/InpiEnrichmentServiceTest.php`
  ```
  tests/Unit/Services/InpiEnrichmentServiceTest.php
  public function test_enrich_company_ecrit_le_dirigeant_sans_date_de_naissance_aujourd_hui(string $code, string $role): void
      // Défaut corrigé par D3 (#194).
      $this->assertSame($role, $dirigeant->role);
      $this->assertNull($dirigeant->birth_date);
      'code 30' => ['30', 'Président'],
      'code 40' => ['40', 'Directeur Général'],
  ```
- L7 — `source_url`, qu'aucun écrivain ne pose (Q3), n'a aucun lecteur : seul le `$fillable` du
  modèle la nomme, avec sa migration (relevé le 2026-10-24).
  `git grep -n -E "source_url" -- app resources/js database tests ':!database/audit' | grep -i -E "officer|CompanyOfficer|company_officers"`
  ```
  app/Models/CompanyOfficer.php:26:        'source_url',
  database/migrations/2025_12_07_120001_create_company_officers_table.php:37:            $table->text('source_url')->nullable();
  ```

## Q5 — Fraîcheur

- `annuaire` : réécrit seulement quand l'Annuaire rend au moins une personne physique (Q3 W1). Le
  cron quotidien ne reprend jamais une entreprise déjà réussie ; celui du dimanche ne reprend que
  les cibles sans adresse. La liste reste donc celle du premier succès, sauf bouton.
- `inpi` (API) : écrit par le cron, planifié par un commit du 2026-03-17 et commenté par un commit
  du 2026-04-17 (lignes de dev créées du 2026-04-09 au 2026-04-18), puis par les boutons seulement
  (Q6). `inpi_formalites` : un seul import, jamais mis à jour (W3 n'insère que si la ligne manque).
  `pappers` : un seul passage, le 2025-12-11 (Q6).
- Aucun écrivain ne retire un dirigeant parti, hors Pappers : `is_active` vaut 1 et `removal_date`
  est vide sur toutes les lignes de dev ; `removal_date` vide aussi en prod (Q3, Q7). Un dirigeant
  remplacé reste « en fonction » tant que sa source n'est pas réécrite.
- L'âge est recalculé à chaque lecture depuis `birth_date` (`AgeDirigeant::fromBirthDate()`,
  carte ; `calcAge()`, fiche) : il suit le calendrier, pas les données.
- Caches : seul le compte de la page Admin (L3), réchauffé toutes les 4 min par
  `admin:warm-status`, seul cron qui lit la table sans l'écrire.

## Q6 — Historique

- 2025-12-11 : seul passage Pappers, de 18:57:01 à 19:09:58 UTC (695 lignes pour 480 entreprises
  en dev, Q3), avec dates de naissance et de nomination.
- 2026-03-06 : dirigeant `inpi` par l'API (`7d84cf6`), déjà traduit par la table de codes qui
  donne `30` « Président » (`1d73b30`) ; table déplacée dans `RoleDirigeant` le 2026-08-14
  (`df650ea`). Le cron `companies:enrich-inpi` est planifié par un commit du 2026-03-17 et commenté
  par un commit du 2026-04-17 (Q3 W2) ; en
  dev, les lignes `inpi` naissent du 2026-04-09, jour où `5d91a12` répare les adresses de l'API
  INPI, au 2026-04-18, puis au compte-gouttes, et 377 le 2026-09-25. (Corrigé par la prod : la
  prod compte 2306 lignes `inpi`, la dernière écrite le 2026-10-16 à 12:55:14 UTC (EN6) ; supposé :
  les 377 lignes du 2026-09-25 n'existent qu'en dev, 2680 − 377 = 2303.)
  `git log --format='%h %ad %s' --date=iso -S"CompanyOfficer::updateOrCreate" -- app/Services/InpiEnrichmentService.php` ;
  `git log --all --format='%h %ad %s' --date=iso -G"'30'\s*=>\s*'Président'" -- app | tail -3` ;
  `git log -1 --format='%h %ad %s' --date=short 5d91a12` ;
  `echo "SELECT DATE(created_at) jour, COUNT(*) FROM company_officers WHERE source = 'inpi' GROUP BY jour ORDER BY jour;" | $DB`
  ```
  7d84cf6 2026-03-06 16:08:30 +0100 ajout de la commande pour enrichir avec inpi
  df650ea 2026-08-14 16:15:17 +0200 feat(carte): âge du dirigeant — filtre, colonne, et composant de filtre partagé
  1d73b30 2026-03-06 13:54:57 +0100 ajout de la commande pour enrichir avec inpi
  5d91a12 2026-04-09 fix: INPI a encor changer ces endpoints
  2026-04-09 248 · 04-10 255 · 04-11 257 · 04-12 257 · 04-13 250 · 04-14 422 · 04-15 300 · 04-16 174 · 04-17 88 · 04-18 45
  2026-04-20 2 · 04-28 1 · 06-07 2 · 06-30 1 · 08-12 1 · 09-25 377
  ```
- 2026-03-25 : dirigeants `annuaire` (`c417ade`, 20:50:48 UTC). Les entreprises dont l'Annuaire a
  réussi avant n'ont reçu aucun dirigeant `annuaire`, et le cron quotidien ne les reprend pas. Dev :
  392 entreprises, toutes cibles, n'ont que des succès Annuaire antérieurs à `c417ade`, et aucune
  n'a de dirigeant `annuaire` (dev, 2026-10-22). Supposé : la date de mise en production de
  `c417ade` n'est pas connue ; la borne est l'heure du commit. (Corrigé par la prod : 386 cibles en
  prod, toutes avec un dirigeant d'une autre source ; la borne est sans effet, aucune entreprise
  n'ayant son dernier succès entre le commit et le premier dirigeant `annuaire` écrit, le
  2026-03-27 à 11:00:00 UTC ; OF4, section « relecture ».)
  `echo "SELECT (l.premier_succes < '2026-03-25 20:50:48') AS avant_c417ade, COUNT(*), SUM(o.company_id IS NULL), SUM(o.company_id IS NULL AND c.is_target = 1), SUM(l.dernier_succes >= '2026-03-25 20:50:48'), SUM(c.is_target = 1) FROM (SELECT company_id, MIN(created_at) AS premier_succes, MAX(created_at) AS dernier_succes FROM enrichment_logs WHERE source_type = 'annuaire' AND status = 'success' GROUP BY company_id) l JOIN companies c ON c.id = l.company_id AND c.deleted_at IS NULL LEFT JOIN (SELECT DISTINCT company_id FROM company_officers WHERE source = 'annuaire') o ON o.company_id = l.company_id GROUP BY avant_c417ade;" | $DB`
  ```
  avant_c417ade  entreprises  sans_dirigeant_annuaire  dont_cibles  succes_apres_c417ade  cibles
  0              239715       32334                    3259         239715                44409
  1              392          392                      392          0                     392
  ```
- 2026-04-27 : création de W3 (`e011692`), avec le repli sur le code `roleEntreprise` dès
  l'origine. 2026-04-29 : import de 16:04:24 à 17:41:14 UTC, en dev (Q3) comme en prod (EN6,
  dernière création et dernière mise à jour comprises) ; la normalisation
  « AAAA-MM » → « AAAA-MM-01 » arrive par `ee1e289` à 16:06:18 UTC, deux minutes après les
  premières lignes, qui sont pourtant au 1er du mois (supposé : le code tournait avant d'être
  commité).
  `git log -p --format='=== %h %ad' --date=iso -- app/Console/Commands/ImportInpiFormalitesCommand.php | grep -E "^=== (ee1e289|e011692)|^[-+].*(roleEntreprise|-01';)"`
  ```
  === ee1e289 2026-04-29 18:06:18 +0200
  +                $r['birth_date'] = $d . '-01';
  === e011692 2026-04-27 20:38:04 +0200
  +                $fonctionDirigeant ??= $pouvoir['roleEntreprise'] ?? null;
  ```

## Q7 — Mesures de prod

- Prod, relevé du 2026-10-20 : 576772 lignes, 138.98 Mo ; renseignés : `birth_date` 43391,
  `nationality` 10635, `appointment_date` 676, `address` 569 ; `removal_date` et `source_url` à 0 ;
  `birth_date` du 1900-01-01 au 2023-11-01 ; `appointment_date` du 1957-12-31 au 2025-12-08 ;
  `created_at` du 2025-12-11 18:57:01 au 2026-10-20 08:11:32 UTC. Le compte `is_active` 576772 est
  celui des valeurs non nulles, pas des 1.
  `grep -E '^company_officers\s' $P`
  ```
  company_officers	{"lignes":576772,"taille_mo":138.98,"colonnes":{…"role_type":576772,"appointment_date":676,"removal_date":0,"type":576772,
  "nationality":10635,"birth_date":43391,"address":569,"is_active":576772,"source":576772,"source_url":0,…},
  "dates":{"appointment_date":["1957-12-31","2025-12-08"],"removal_date":[null,null],"birth_date":["1900-01-01","2023-11-01"],
  "created_at":["2025-12-11 18:57:01","2026-10-20 08:11:32"],"updated_at":["2025-12-11 18:57:01","2026-10-20 08:11:32"]}}
  ```
- Dev, même lecture le 2026-10-22 : 423945 lignes ; `birth_date` 43391, `appointment_date` 676,
  `address` 569, comme la prod ; mêmes extrêmes de `birth_date` et d'`appointment_date` ; même
  première création. Les colonnes que seuls l'import du stock RNE et Pappers remplissent ont donc
  les mêmes comptes ; 43391 = 42851 (`inpi_formalites`) + 540 (`pappers`). Supposé : ces deux
  sources sont les mêmes lignes dans les deux bases (la dev vient de la prod, restaurée le
  2026-08-17). `nationality` (Annuaire et Pappers) : 9724 en dev, 10635 en prod ; la prod a 152827
  lignes de plus, supposées de l'Annuaire (elle compte 411143 entreprises, la dev 240136). Prod par
  source : non mesuré (EN6). (Corrigé par la prod : EN6 donne en prod les comptes de dev pour
  `inpi_formalites` et `pappers`, dates de naissance et dates de création comprises ; l'identité
  ligne à ligne reste supposée. Le surplus est l'Annuaire : 586905 lignes en prod le 2026-10-24,
  376973 en dev ; `inpi` 2306 contre 2680 ; dernière section.)
  `echo "SELECT COUNT(*), COUNT(NULLIF(nationality,'')), COUNT(birth_date), COUNT(appointment_date), COUNT(NULLIF(address,'')), COUNT(removal_date), COUNT(NULLIF(source_url,'')), MIN(birth_date), MAX(birth_date), MIN(appointment_date), MAX(appointment_date), MIN(created_at), MAX(created_at) FROM company_officers; SELECT COUNT(*) FROM companies;" | $DB`
  ```
  423945	9724	43391	676	569	0	0	1900-01-01	2023-11-01	1957-12-31	2025-12-08	2025-12-11 18:57:01	2026-10-21 10:00:31
  240136
  ```
- Dev, par source (EN6, 2026-10-22 14:51 UTC) : naissances, 1900-01-01, moins de 16 ans.
  `sed -n 16,20p $C`
  ```
  mesure	source	lignes	entreprises	naissance_renseignee	naissance_1900_01_01	naissance_moins_de_16_ans	actifs	premiere_creation	derniere_maj
  EN6	annuaire	376973	207381	0	0	0	376973	2026-03-27 11:00:00	2026-10-21 10:00:31
  EN6	inpi	2680	2680	0	0	0	2680	2026-04-09 21:05:01	2026-09-25 16:19:36
  EN6	inpi_formalites	43597	43597	42851	1	8	43597	2026-04-29 16:04:24	2026-04-29 17:41:14
  EN6	pappers	695	480	540	0	0	695	2025-12-11 18:57:01	2025-12-11 19:09:58
  ```

## Q8 — Fiabilité

- (1) Fonctions fausses ou masquées (D3, #194). Cause : la table `RoleDirigeant::CODES` (Q2), et le
  repli de W3 sur le code brut. Preuve (dev, 2026-10-22) : chaque dirigeant `inpi_formalites`
  croisé avec la qualité que l'Annuaire donne à la même personne (même entreprise, même nom en
  majuscules) : `30` est « Gérant » (10085 paires sur 10604 au libellé exact, 10166 commençant par
  « Gérant »), pas « Président » ; `40` est « Liquidateur » (6958 sur 6997), pas « Directeur
  Général » ; `73` est « Président de SAS » (9808 sur 10425), `53` « Directeur Général » (822 sur
  839), `29` « Gérant et associé indéfiniment responsable » (671 sur 890), `75` « Associé
  indéfiniment responsable » (698 sur 735), tous masqués. Écart A/B tranché : A comptait les libellés exacts, B
  les débuts de libellé ; mêmes paires, deux définitions, toutes deux justes. Sur 43597 lignes
  `inpi_formalites`, 40487 portent un code brut (Q3). La source `inpi` (API) porte la même erreur,
  déjà traduite : 875 de ses 879 « Président » sont « Gérant » pour l'Annuaire, ses 66 « Directeur
  Général » recoupés sont tous « Liquidateur ». (Corrigé par la prod : mêmes codes et mêmes comptes
  `inpi_formalites` en prod, OF1 ; la source `inpi` y porte 967 « Président », 80 « Directeur
  Général » et 1036 « Dirigeant » ; le recoupement avec l'Annuaire n'est mesuré qu'en dev.)
  `echo "SELECT i.role AS code, COUNT(*) AS paires, SUM(a.role = 'Gérant') AS gerant_exact, SUM(a.role LIKE 'G_rant%') AS gerant_motif, SUM(a.role = 'Liquidateur') AS liquidateur_exact, SUM(a.role LIKE '%Liquidateur%') AS liquidateur_motif, SUM(a.role = 'Président de SAS') AS president_sas_exact, SUM(a.role LIKE 'Pr_sident%') AS president_motif, SUM(a.role = 'Directeur Général') AS dg_exact, SUM(a.role LIKE 'Directeur g_n_ral%') AS dg_motif, SUM(a.role = 'Gérant et associé indéfiniment responsable') AS gerant_associe_ir, SUM(a.role = 'Associé indéfiniment responsable') AS associe_ir FROM company_officers i JOIN company_officers a ON a.company_id = i.company_id AND a.source = 'annuaire' AND UPPER(TRIM(a.name)) = UPPER(TRIM(i.name)) WHERE i.source = 'inpi_formalites' AND i.role IN ('29', '30', '40', '53', '73', '75') GROUP BY i.role ORDER BY i.role;" | $DBu` ;
  `echo "SELECT role, COUNT(*) FROM company_officers WHERE source = 'inpi' GROUP BY role ORDER BY 2 DESC; SELECT i.role, COUNT(*), SUM(a.role = 'Gérant'), SUM(a.role = 'Liquidateur') FROM company_officers i JOIN company_officers a ON a.company_id = i.company_id AND a.source = 'annuaire' AND UPPER(TRIM(a.name)) = UPPER(TRIM(i.name)) WHERE i.source = 'inpi' AND i.role IN ('Président', 'Directeur Général') GROUP BY i.role ORDER BY i.role;" | $DBu`
  ```
  code paires gerant_exact gerant_motif liquidateur_exact liquidateur_motif president_sas_exact president_motif dg_exact dg_motif gerant_associe_ir associe_ir
  29   890    2            696          151               179               0                   0               0        0        671               33
  30   10604  10085        10166        393               477               1                   1               0        0        0                 2
  40   6997   1            5            6958              6973              1                   1               0        0        0                 1
  53   839    0            0            6                 9                 3                   3               822      827      0                 0
  73   10425  0            0            437               579               9808                9863            1        1        0                 0
  75   735    0            0            10                30                0                   0               0        0        0                 698
  Dirigeant 1222 · Président 1147 · Entrepreneur individuel 221 · Directeur Général 85 · Président du CA 3 · Administrateur 2
  Directeur Général	66	0	66
  Président	879	875	0
  ```
- (2) Le liquidateur pris pour le dirigeant. Cause : W3 (et W2) gardent le premier pouvoir à
  personne physique, quelle que soit sa fonction. Dev, 2026-10-22 : 8897 lignes au code `40`, toutes
  actives et datées, dont 1697 de cibles. La carte affiche ce liquidateur comme dirigeant de 1697
  cibles, avec son âge : pour 1692, c'est leur seul dirigeant actif daté, affiché « Directeur
  Général » ; pour 5, la même personne figure aussi chez Pappers comme « Liquidateur », au même âge,
  et le libellé dépend de l'ordre de lecture. Le filtre « Âge du dirigeant » porte sur son âge.
  Écart A/B tranché : 1697 cibles (A en comptait 1692, sans les 5 à égalité ; B donnait 8897
  lignes, toutes entreprises, et l'effet à l'écran pour supposé). Prod : non mesuré (OF2).
  (Corrigé par la prod : mêmes 1697 cibles en prod, 1692 et 5, OF2.)
  OF2 (section « Mesures de prod manquantes »), dev, 17:23 UTC ;
  `echo "SELECT COUNT(*) FROM (SELECT o.company_id, COUNT(*) n, SUM(o.source = 'inpi_formalites' AND o.role = '40') code40 FROM company_officers o JOIN companies c ON c.id = o.company_id AND c.is_target = 1 AND c.deleted_at IS NULL WHERE o.is_active = 1 AND o.birth_date IS NOT NULL GROUP BY o.company_id) t WHERE n = code40;" | $DB` (cibles dont le seul dirigeant actif daté est un code 40) ;
  `echo "SELECT o.company_id, GROUP_CONCAT(o.source ORDER BY o.source), COUNT(DISTINCT UPPER(TRIM(o.name))), GROUP_CONCAT(IF(o.role REGEXP '^[0-9]+\$', o.role, 'libelle') ORDER BY o.source) FROM company_officers o JOIN companies c ON c.id = o.company_id AND c.is_target = 1 AND c.deleted_at IS NULL WHERE o.is_active = 1 AND o.birth_date IS NOT NULL AND o.company_id IN (SELECT company_id FROM company_officers WHERE source = 'inpi_formalites' AND role = '40') GROUP BY o.company_id HAVING COUNT(*) > 1;" | $DB` ;
  `echo "SELECT o.company_id, o.role FROM company_officers o WHERE o.source = 'pappers' AND o.company_id IN (146, 541, 687, 1036, 4163) AND o.birth_date IS NOT NULL;" | $DBu`
  ```
  OF2	44822	41700	31407	1697	1692	5	0
  1692
  146 inpi_formalites,pappers 1 40,libelle · 541 … · 687 … · 1036 … · 4163 inpi_formalites,pappers 1 40,libelle
  146 Liquidateur · 541 Liquidateur · 687 Liquidateur · 1036 Liquidateur · 4163 Liquidateur
  ```
- (3) Date de naissance absente hors deux imports ponctuels. Cause : W1 (Annuaire) ne la reçoit
  pas ; W2 (API INPI) la lit sans l'écrire (D3). Dev : 0 date sur 376973 lignes `annuaire` et 2680
  `inpi` (Q3) ; prod : 43391 dates sur 576772 lignes (7,5 %). Couverture (dev, 2026-10-22) : 31407
  des 44822 cibles (70 %) ont un dirigeant actif daté, contre « 89 % » écrit dans six commentaires
  du code (PHP et front) et dans le texte d'aide de la carte (L2). Pour l'API INPI, la date reste dans
  `companies.inpi_raw` : 2645 des 2882 entreprises qui en ont un y portent une date de naissance (de
  n'importe quel pouvoir) ; 388 d'entre elles ont un dirigeant `inpi` et aucun dirigeant daté.
  (Corrigé par la prod : 31407 des 48506 cibles, soit 65 %, ont un dirigeant actif daté, OF2 ; les
  dates restent 43391, sur 633503 lignes le 2026-10-24, EN6 ; CO6, mesure de `companies` : 2268
  des 2468 entreprises non retirées qui ont un `inpi_raw` y portent une date de naissance. IR1 :
  25 seulement n'ont aucun dirigeant daté, dont 20 cibles ; dev 402 et 44, section « relecture ».)
  OF2 (section « Mesures de prod manquantes ») ; `git grep -n '89 %' -- app resources/js` ;
  `echo "SELECT COUNT(*), SUM(JSON_SEARCH(inpi_raw, 'one', '%', NULL, '\$**.dateDeNaissance') IS NOT NULL), SUM(EXISTS (SELECT 1 FROM company_officers o WHERE o.company_id = companies.id AND o.source = 'inpi')), SUM(JSON_SEARCH(inpi_raw, 'one', '%', NULL, '\$**.dateDeNaissance') IS NOT NULL AND EXISTS (SELECT 1 FROM company_officers o WHERE o.company_id = companies.id AND o.source = 'inpi') AND NOT EXISTS (SELECT 1 FROM company_officers o WHERE o.company_id = companies.id AND o.birth_date IS NOT NULL)) FROM companies WHERE inpi_raw IS NOT NULL;" | $DB`
  ```
  OF2 cibles 44822 · avec_dirigeant 41700 · avec_dirigeant_actif_date 31407
  app/Http/Controllers/CarteController.php:1165:     * (0 % de couverture, contre 89 % des reprises et 72 % des vendeurs) — SIRENE est un registre
  app/Http/Controllers/CarteController.php:1272:     * Source : `company_officers` (import INPI RNE), couverture 89 % des reprises.
  app/Repository/CompanyRepository.php:334:        // (import INPI RNE, couverture 89 % des reprises).
  app/Repository/CompanyRepository.php:696:     * toute une page. Source : `company_officers` (import INPI RNE), couverture 89 % des reprises.
  resources/js/pages/Carte.tsx:856:    // Reprises. Le dirigeant y était absent alors que sa date de naissance couvre 89 % des lignes
  resources/js/pages/Carte.tsx:2325:                                L'âge du dirigeant est connu sur 89 % des
  resources/js/types/index.ts:305:    // (une requête par page, couverture 89 %). Annonces : quasi toujours null (3 lignes sur 501).
  2882	2645	2680	388
  ```
- (4) La même personne listée plusieurs fois sur la fiche (L1). Cause : la fiche rend toutes les
  sources, et la même personne figure dans plusieurs ; aucun index unique, aucun dédoublonnage.
  Dev, 2026-10-22 : 34363 couples (entreprise, nom) ont plusieurs lignes, dans 34343 entreprises ;
  24951 de ces couples sont chez 24931 cibles ; 34231 mêlent plusieurs sources, 132 sont des
  doublons d'une même source. 43810 entreprises ont des dirigeants de plusieurs sources (32003
  cibles), jusqu'à 355 lignes pour une entreprise. 29133 lignes de cibles portent un code
  numérique brut, affiché tel quel par la fiche. Écart A/B tranché : deux mesures différentes,
  toutes deux justes ; « 24951 cibles » de A est un nombre de couples (24931 cibles). Prod : non
  mesuré (OF3). (Corrigé par la prod : 34082 couples dans 34062 entreprises, dont 24927 chez
  24907 cibles, et 33914 entre sources, OF3.)
  OF3 (section « Mesures de prod manquantes ») ;
  `echo "SELECT 'multi_sources', COUNT(*), SUM(nsrc > 1), SUM(nsrc > 1 AND cible), MAX(n) FROM (SELECT o.company_id, COUNT(DISTINCT o.source) nsrc, COUNT(*) n, MAX(c.is_target = 1 AND c.deleted_at IS NULL) cible FROM company_officers o JOIN companies c ON c.id = o.company_id GROUP BY o.company_id) t; SELECT COUNT(*) FROM company_officers o JOIN companies c ON c.id = o.company_id AND c.is_target = 1 AND c.deleted_at IS NULL WHERE o.role REGEXP '^[0-9]+\$';" | $DB`
  ```
  OF3	34363	34343	24951	24931	34231
  multi_sources	207961	43810	32003	355
  29133
  ```
- (5) `is_active` et `removal_date` ne disent rien : hors Pappers, aucun écrivain ne les pose ;
  toutes les lignes de dev sont actives, aucune fin de mandat en dev ni en prod (Q3, Q7). Un
  dirigeant parti reste « en fonction » (Q5). (Corrigé par la prod : toutes les lignes sont
  actives en prod aussi, EN6.)
- (6) Dates de naissance implausibles, recopiées du stock RNE sans contrôle : dev, 14 lignes
  `inpi_formalites` hors des bornes de la carte (3 avant 1916 dont 1 au 1900-01-01, 11 de moins de
  18 ans ; EN6 compte 8 de moins de 16 ans) ; prod de 1900-01-01 à 2023-11-01 (Q7). Toutes les
  dates `inpi_formalites` sont au 1er du mois (complément « -01 », W3). La carte et la fiche
  n'affichent pas ces âges (bornes 18 à 110) ; le filtre de la carte, qui porte sur la colonne, les
  laisse passer (L2). Écart A/B tranché : seuils différents, chiffres justes (A : moins de 18 ans,
  11 ; B et EN6 : moins de 16 ans, 8). (Corrigé par la prod : mêmes comptes en prod, 1 au
  1900-01-01 et 8 de moins de 16 ans, EN6 ; 14 âges hors des bornes de la carte, OF1.)
  `echo "SELECT source, SUM(birth_date IS NOT NULL), SUM(birth_date < '1916-01-01'), SUM(birth_date = '1900-01-01'), SUM(birth_date > DATE_SUB(CURDATE(), INTERVAL 18 YEAR)), SUM(birth_date > DATE_SUB(CURDATE(), INTERVAL 16 YEAR)), MIN(birth_date), MAX(birth_date), SUM(DAY(birth_date) = 1), SUM(YEAR(CURDATE()) - YEAR(birth_date) - (MONTH(CURDATE()) < MONTH(birth_date)) NOT BETWEEN 18 AND 110) FROM company_officers WHERE birth_date IS NOT NULL GROUP BY source;" | $DB`
  ```
  pappers	540	0	0	0	0	1935-09-01	2003-03-01	69	0
  inpi_formalites	42851	3	1	11	8	1900-01-01	2023-11-01	42851	14
  ```
- (7) 392 cibles enrichies par l'Annuaire avant le 2026-03-25 n'ont aucun dirigeant `annuaire`
  (dev, Q6). Cause : `syncOfficers` n'existait pas, et le cron ne reprend pas une entreprise réussie.
  (Corrigé par la prod : 386 cibles, toutes avec un dirigeant d'une autre source, OF4.)
- (8) La tuile Admin « Dirigeant connu » compte toute ligne, de toute source, datée ou non :
  41700 cibles sur 44822 en dev (OF2), alors que 31407 seulement ont un âge (3). (Corrigé par la
  prod : 44684 cibles sur 48506, contre 31407 qui ont un âge, OF2.)

## Q9 — Conséquences

- Carte d'accueil, tableau et export (L2), dev : la fonction affichée est « Président » pour les
  dirigeants au code `30`, au plus 12717 dirigeants actifs datés de cibles, des gérants à 95 %
  d'après le recoupement de dev (la carte n'en montre qu'un par cible, le plus âgé ; corrigé après
  la relecture), et « Directeur Général » pour les
  liquidateurs au code `40` ; elle est vide pour `73`, `53`, `29`, `75`… (Q8 (1), OF1). Pour
  1697 cibles, le dirigeant affiché, son âge et le filtre « Âge du dirigeant » sont ceux du
  liquidateur (Q8 (2)). Le texte d'aide annonce un âge connu sur 89 % des reprises ; la dev en
  compte 70 % (Q8 (3)). (Corrigé par la prod : 65 %, et les mêmes 12717 gérants et 1697 cibles,
  OF1 et OF2.)
- Fiche entreprise (L1) : la même personne listée deux ou trois fois, sous des fonctions en code
  (« 30 », « 40 ») ou fausses (« Président » pour un gérant), les liquidateurs sous le badge
  « Direction », les dirigeants partis toujours comptés « en fonction » (Q8 (1), (4), (5)).
- Page Admin : « Dirigeant connu » ne dit pas si l'âge est connu (Q8 (8)).
- Fiche entreprise : le bouton « Pappers » porte une coche verte dès qu'un dirigeant existe, de
  toute source (L1) ; aucune donnée Pappers récente n'existe (Q6).
- Hors de cette table, même cause (premier pouvoir à personne physique) : le dirigeant de
  `bodacc_scan`, que lisent la population vendeur et le critère d'âge du score vendeur
  (`AgeDirigeantCriterion`, 30 points sur 100), porte lui aussi le code `40` (dev : 12067 lignes
  de `vendeur_potentiels`, dont 12064 avec un âge ; famille D1c, non mesuré ici plus avant).
  `echo "SELECT COUNT(*), SUM(fonction_dirigeant = '40'), SUM(fonction_dirigeant = '40' AND age_dirigeant IS NOT NULL), MAX(rebuilt_at) FROM vendeur_potentiels;" | $DB` ;
  `git grep -n "date_naissance_dirigeant" -- app/Console/Commands/CalculateVendeurScoresCommand.php app/Services/Scoring/Criteria/Vendeur/AgeDirigeantCriterion.php` ;
  `sed -n 16p app/Support/AgeDirigeant.php`
  ```
  248956	12067	12064	2026-10-20 22:45:00
  app/Console/Commands/CalculateVendeurScoresCommand.php:61:                DB::raw('MAX(m.date_naissance_dirigeant) AS date_naissance_dirigeant'),
  app/Services/Scoring/Criteria/Vendeur/AgeDirigeantCriterion.php:26:        $dateNaissance = $data['date_naissance_dirigeant'] ?? null;
   * `AgeDirigeantCriterion`, critère le plus lourd du score vendeur (30 points sur 100).
  ```

## Mesures de prod manquantes

Toutes regroupées le 2026-10-22 dans `database/audit/complement-entreprises.sql`, lancée en prod
en une fois (sortie : `database/audit/complement-entreprises-prod.txt`).

Le relevé du 2026-10-20 et EN6 de `complement-entreprises.sql` (pas encore lancée en prod ;
corrigé par la prod : lancée le 2026-10-24 avec OF1 à OF3, section suivante) donnent le volume, la
couverture et les dates de naissance par source. Il manque, pour la fiche : les
fonctions stockées par les deux sources INPI et leurs lignes de cibles (OF1) ; la couverture des
cibles par un dirigeant daté, à opposer aux « 89 % » affichés, et le nombre de cibles dont la carte
affiche le liquidateur (OF2) ; les doublons de personnes sur la fiche (OF3). Aucune valeur de texte
des données ne sort : comptes, `source` (valeurs fixées par l'application) et fonctions ramenées à
une liste fermée écrite dans la requête (codes de fonction INPI, libellés de `RoleDirigeant`) ;
les noms ne servent qu'à grouper. Testée sur dev le 2026-10-22 à 17:23 UTC : 3,8 s pour les trois
mesures (423945 lignes, 240136 entreprises). En prod (576772 lignes, 139 Mo ; 411143 entreprises),
OF1 et OF3 lisent toute la table, OF2 les dirigeants datés des cibles par l'index
`co_company_birth_active_idx`, sans écriture. Créneau, comme `complement-entreprises.sql` : un jour
de semaine autre que le lundi, entre 09:00 et 10:45 Paris, hors d'`enrich:annuaire` (12:00 Paris),
qui écrit la table.

```sql
SET SESSION TRANSACTION READ ONLY;

-- OF1 Fonctions stockées par les deux sources INPI, ramenées à une liste fermée écrite dans la
-- requête (aucun texte de la base ne sort) : codes de l'import du stock, libellés que
-- RoleDirigeant::fromCode() écrit pour l'API (accents remplacés par `_` dans un LIKE : le résultat
-- ne dépend pas du jeu de caractères du client). Lignes, lignes datées, lignes de cibles, lignes
-- datées de cibles, et âges hors des bornes de la carte (18 à 110 ans, AgeDirigeant).
SELECT 'OF1' AS mesure, o.source,
       CASE
           WHEN o.source = 'inpi_formalites' AND o.role IN ('29', '30', '40', '53', '65', '71', '72', '73', '75', '99') THEN CONCAT('code ', o.role)
           WHEN o.source = 'inpi_formalites' AND o.role REGEXP '^[0-9]+$' THEN 'autre code'
           WHEN o.role LIKE 'Pr_sident' THEN 'President'
           WHEN o.role LIKE 'Directeur G_n_ral' THEN 'Directeur General'
           WHEN o.role = 'Dirigeant' THEN 'Dirigeant'
           WHEN o.role = 'Entrepreneur individuel' THEN 'Entrepreneur individuel'
           ELSE 'autre libelle'
       END AS fonction,
       COUNT(*) AS lignes,
       SUM(o.birth_date IS NOT NULL) AS datees,
       SUM(c.is_target = 1 AND c.deleted_at IS NULL) AS de_cibles,
       SUM(c.is_target = 1 AND c.deleted_at IS NULL AND o.is_active = 1 AND o.birth_date IS NOT NULL) AS datees_actives_de_cibles,
       SUM(YEAR(CURDATE()) - YEAR(o.birth_date) - (MONTH(CURDATE()) < MONTH(o.birth_date)) NOT BETWEEN 18 AND 110) AS age_hors_bornes_carte
FROM company_officers o
JOIN companies c ON c.id = o.company_id
WHERE o.source IN ('inpi', 'inpi_formalites')
GROUP BY o.source, fonction
ORDER BY o.source, lignes DESC;

-- OF2 Cibles : avec un dirigeant (tuile Admin « Dirigeant connu »), avec un dirigeant actif daté
-- (texte « L'âge du dirigeant est connu sur 89 % des reprises » de la carte), et celles dont la
-- carte affiche le liquidateur (code 40 de l'import du stock) sans filtre d'âge : règle de
-- CarteController::attachDirigeants() (le plus âgé parmi les âges plausibles, sinon le premier lu).
WITH d AS (
    SELECT o.company_id,
           (o.source = 'inpi_formalites' AND o.role = '40') AS c40,
           IF(YEAR(CURDATE()) - YEAR(o.birth_date) - (MONTH(CURDATE()) < MONTH(o.birth_date)) BETWEEN 18 AND 110,
              YEAR(CURDATE()) - YEAR(o.birth_date) - (MONTH(CURDATE()) < MONTH(o.birth_date)), NULL) AS age
    FROM company_officers o
    JOIN companies c ON c.id = o.company_id AND c.is_target = 1 AND c.deleted_at IS NULL
    WHERE o.is_active = 1 AND o.birth_date IS NOT NULL
), m AS (
    SELECT company_id, MAX(age) AS age_max FROM d GROUP BY company_id
), t AS (
    SELECT d.company_id, COUNT(*) AS n, SUM(d.c40) AS n40, SUM(d.age IS NOT NULL) AS n_plausibles,
           SUM(d.age = m.age_max) AS n_max, SUM(d.age = m.age_max AND d.c40) AS n40_max
    FROM d JOIN m ON m.company_id = d.company_id
    GROUP BY d.company_id
)
SELECT 'OF2' AS mesure,
       (SELECT COUNT(*) FROM companies c WHERE c.is_target = 1 AND c.deleted_at IS NULL) AS cibles,
       (SELECT COUNT(*) FROM companies c WHERE c.is_target = 1 AND c.deleted_at IS NULL
          AND EXISTS (SELECT 1 FROM company_officers o WHERE o.company_id = c.id)) AS avec_dirigeant,
       COUNT(*) AS avec_dirigeant_actif_date,
       SUM(n40 > 0) AS avec_un_code_40,
       SUM(n_plausibles > 0 AND n40_max = n_max) AS affiche_code_40,
       SUM(n_plausibles > 0 AND n40_max > 0 AND n40_max < n_max) AS code_40_a_egalite,
       SUM(n_plausibles = 0 AND n40 > 0) AS code_40_sans_age_plausible
FROM t;

-- OF3 Même personne listée plusieurs fois sur la fiche (même entreprise, même nom en majuscules
-- sans espaces de bord ; aucun nom ne sort), toutes entreprises et cibles.
SELECT 'OF3' AS mesure, COUNT(*) AS couples, COUNT(DISTINCT company_id) AS entreprises,
       SUM(cible) AS couples_de_cibles, COUNT(DISTINCT IF(cible = 1, company_id, NULL)) AS cibles,
       SUM(nsrc > 1) AS couples_multi_sources
FROM (SELECT o.company_id, UPPER(TRIM(o.name)) AS nom, COUNT(*) AS n, COUNT(DISTINCT o.source) AS nsrc,
             MAX(c.is_target = 1 AND c.deleted_at IS NULL) AS cible
      FROM company_officers o JOIN companies c ON c.id = o.company_id
      GROUP BY o.company_id, nom HAVING n > 1) x;
```

Sortie de dev, 2026-10-22 à 17:23 UTC :

```
mesure	source	fonction	lignes	datees	de_cibles	datees_actives_de_cibles	age_hors_bornes_carte
OF1	inpi	Dirigeant	1222	0	1041	0	NULL
OF1	inpi	President	1147	0	979	0	NULL
OF1	inpi	Entrepreneur individuel	221	0	221	0	NULL
OF1	inpi	Directeur General	85	0	79	0	NULL
OF1	inpi	autre libelle	5	0	2	0	NULL
OF1	inpi_formalites	code 30	14054	14048	12723	12717	0
OF1	inpi_formalites	code 73	13008	12999	11666	11658	4
OF1	inpi_formalites	code 40	8897	8897	1697	1697	0
OF1	inpi_formalites	Entrepreneur individuel	3050	2426	2972	2374	0
OF1	inpi_formalites	code 29	1140	1140	817	817	0
OF1	inpi_formalites	code 53	1111	1111	935	935	0
OF1	inpi_formalites	code 75	1081	1081	298	298	6
OF1	inpi_formalites	code 99	375	374	301	300	3
OF1	inpi_formalites	autre code	294	293	224	223	0
OF1	inpi_formalites	code 72	268	198	241	177	0
OF1	inpi_formalites	code 71	153	118	139	105	1
OF1	inpi_formalites	code 65	106	106	92	92	0
OF1	inpi_formalites	Dirigeant	60	60	10	10	0
mesure	cibles	avec_dirigeant	avec_dirigeant_actif_date	avec_un_code_40	affiche_code_40	code_40_a_egalite	code_40_sans_age_plausible
OF2	44822	41700	31407	1697	1692	5	0
mesure	couples	entreprises	couples_de_cibles	cibles	couples_multi_sources
OF3	34363	34343	24951	24931	34231
```

## Mesures de production du 2026-10-24

Requête `database/audit/complement-entreprises.sql` (EN6, et OF1 à OF3 repris tels quels de la
section précédente), lancée en prod le 2026-10-24 de 11:52:55 à 11:54:47 Paris, en lecture seule,
avec l'accord de l'utilisateur ; sortie versionnée `database/audit/complement-entreprises-prod.txt`
(`$PC`, commit `4f14114`). Les dates de la table sont en UTC. Chaque fait de plus haut que la prod
change porte la mention « (Corrigé par la prod : …) ».

- EN6, lignes et dates de naissance par source. Prod : `annuaire` 586905 lignes pour 353165
  entreprises, sans date de naissance ; `inpi` 2306 pour 2306, sans date ; `inpi_formalites` 43597
  pour 43597, dont 42851 datées, 1 au 1900-01-01 et 8 de moins de 16 ans ; `pappers` 695 pour 480,
  dont 540 datées ; toutes actives. Lecture : `inpi_formalites` et `pappers` ont en prod les comptes
  de dev, première et dernière dates comprises (Q7) : les deux seules sources datées sont les mêmes
  imports ponctuels. Le surplus de la prod est l'Annuaire (586905 lignes, dev 376973), qui a écrit
  jusqu'au 2026-10-23 à 10:33:11 UTC. `inpi` compte 374 lignes de moins qu'en dev (Q6). Au total,
  633503 lignes le 2026-10-24 (576772 au relevé du 2026-10-20) ; 43391 seulement ont une date de
  naissance (6.8 %).
  `sed -n 17,21p $PC`
  ```
  mesure	source	lignes	entreprises	naissance_renseignee	naissance_1900_01_01	naissance_moins_de_16_ans	actifs	premiere_creation	derniere_maj
  EN6	annuaire	586905	353165	0	0	0	586905	2026-03-27 11:00:00	2026-10-23 10:33:11
  EN6	inpi	2306	2306	0	0	0	2306	2026-04-09 21:05:01	2026-10-16 12:55:14
  EN6	inpi_formalites	43597	43597	42851	1	8	43597	2026-04-29 16:04:24	2026-04-29 17:41:14
  EN6	pappers	695	480	540	0	0	695	2025-12-11 18:57:01	2025-12-11 19:09:58
  ```
- OF1, fonctions des deux sources INPI. Prod : `inpi_formalites` a les comptes de dev, code par
  code (`30` 14054 lignes, dont 12717 datées actives de cibles ; `73` 13008 ; `40` 8897, dont 1697
  de cibles ; 14 âges hors des bornes de la carte). `inpi` : 1036 « Dirigeant », 967 « Président »,
  221 « Entrepreneur individuel », 80 « Directeur Général », 2 autres. Lecture : Q8 (1), (2) et (6)
  valent pour la prod ; les 967 « Président » et 80 « Directeur Général » de l'API sont, par le
  recoupement de dev, presque tous des gérants et des liquidateurs (supposé pour la prod : le
  recoupement avec l'Annuaire n'y est pas mesuré).
  `grep -E '^OF1\s' $PC`
  ```
  OF1	inpi	Dirigeant	1036	0	1030	0	NULL
  OF1	inpi	President	967	0	966	0	NULL
  OF1	inpi	Entrepreneur individuel	221	0	221	0	NULL
  OF1	inpi	Directeur General	80	0	79	0	NULL
  OF1	inpi	autre libelle	2	0	2	0	NULL
  OF1	inpi_formalites	code 30	14054	14048	12723	12717	0
  OF1	inpi_formalites	code 73	13008	12999	11666	11658	4
  OF1	inpi_formalites	code 40	8897	8897	1697	1697	0
  OF1	inpi_formalites	Entrepreneur individuel	3050	2426	2972	2374	0
  OF1	inpi_formalites	code 29	1140	1140	817	817	0
  OF1	inpi_formalites	code 53	1111	1111	935	935	0
  OF1	inpi_formalites	code 75	1081	1081	298	298	6
  OF1	inpi_formalites	code 99	375	374	301	300	3
  OF1	inpi_formalites	autre code	294	293	224	223	0
  OF1	inpi_formalites	code 72	268	198	241	177	0
  OF1	inpi_formalites	code 71	153	118	139	105	1
  OF1	inpi_formalites	code 65	106	106	92	92	0
  OF1	inpi_formalites	Dirigeant	60	60	10	10	0
  ```
- OF2, couverture des cibles et liquidateur affiché. Prod : 48506 cibles ; 44684 ont un dirigeant
  (tuile Admin « Dirigeant connu ») ; 31407 ont un dirigeant actif daté, soit 65 %, contre « 89 %
  des reprises » affiché par la carte ; 1697 ont un code `40`, que la carte affiche pour 1692 et à
  égalité d'âge pour 5 ; aucune sans âge plausible. Lecture : la couverture de l'âge ne bouge pas
  depuis l'import du 2026-04-29 : les entreprises créées après l'import n'ont aucun dirigeant daté
  (déduit : l'import ne rattache que les SIREN déjà présents, et 31407 cibles sont datées en prod
  comme en dev, pour 3684 cibles de plus ; corrigé après la relecture). Q8 (2), (3) et (8) valent
  pour la prod.
  `sed -n 138,139p $PC`
  ```
  mesure	cibles	avec_dirigeant	avec_dirigeant_actif_date	avec_un_code_40	affiche_code_40	code_40_a_egalite	code_40_sans_age_plausible
  OF2	48506	44684	31407	1697	1692	5	0
  ```
- OF3, même personne listée plusieurs fois sur la fiche. Prod : 34082 couples (entreprise, nom) à
  plusieurs lignes, dans 34062 entreprises ; 24927 couples chez 24907 cibles ; 33914 couples mêlent
  plusieurs sources. Lecture : à peine moins qu'en dev (34363), l'Annuaire des deux bases différant ;
  Q8 (4) vaut pour la prod.
  `sed -n 140,141p $PC`
  ```
  mesure	couples	entreprises	couples_de_cibles	cibles	couples_multi_sources
  OF3	34082	34062	24927	24907	33914
  ```
- CO6 (mesure de `companies`), pour Q8 (3) : 2468 entreprises non retirées ont un `inpi_raw`, dont
  2458 cibles ; 2268 y portent au moins une date de naissance, au format mois et année (CO6b : 3118
  dates de 7 caractères). Lecture : la date de naissance que W2 n'écrit pas reste lisible là ; son
  rattachement au dirigeant retenu n'est pas mesuré.
  `sed -n 103,105p $PC`
  ```
  CO6	2468	2458	12913	6802591	4	1	2268	2319	2257
  mesure	longueur_date	dates	entreprises
  CO6b	7	3118	2268
  ```

## Mesures de production du 2026-10-24 (relecture)

Requête `database/audit/complement-entreprises-relecture.sql` (mesures demandées par la relecture
neutre ; pour cette table OF4, IR1, IX1 et IX2), lancée en prod le 2026-10-24 de 13:17:51 à 13:19:15
Paris, en lecture seule, avec l'accord de l'utilisateur, alors que le passage d'`enrich:annuaire` de
12:00 Paris pouvait encore écrire des dirigeants `annuaire` : les comptes qui les touchent (OF4,
taille) peuvent avoir bougé pendant la mesure. Sortie versionnée
`database/audit/complement-entreprises-relecture-prod.txt` (`$PR`, commit `11c9673`). `$MR` = sortie
de dev de la même requête, prise le 2026-10-24 à 11:13 UTC, gardée hors dépôt. Chaque fait de plus
haut que cette mesure change porte la mention « (Corrigé par la prod : …) ».

- OF4, entreprises dont le dernier succès Annuaire précède l'écriture des dirigeants (commit
  `c417ade`, 2026-03-25 à 20:50:48 UTC) ou le premier dirigeant `annuaire` écrit (2026-03-27 à
  11:00:00 UTC, EN6). Prod : 386 entreprises, toutes cibles, sans dirigeant `annuaire`, et toutes
  avec un dirigeant d'une autre source (`sans_aucun_dirigeant` 0) ; aucune entre le commit et le
  premier dirigeant écrit (pas de ligne `avant_premier_dirigeant`). Après : 409589 entreprises, dont
  55068 sans dirigeant `annuaire` (3559 cibles) et 54879 sans aucun dirigeant, l'Annuaire n'ayant
  rendu aucune personne physique (Q3 W1). Lecture : Q8 (7) vaut pour la prod, avec 386 cibles (dev :
  392) ; la borne du commit est sans effet ; ces cibles ont toutes un autre dirigeant, celui de
  l'import RNE ou de l'API INPI, qui porte un code ou une traduction (Q8 (1)).
  `sed -n 54,56p $PR` ; `grep -E '^OF4\s' $MR`
  ```
  mesure	periode	entreprises	sans_dirigeant_annuaire	dont_cibles	sans_aucun_dirigeant
  OF4	apres	409589	55068	3559	54879
  OF4	avant_commit	386	386	386	0
  OF4	apres	239738	32339	3263	32151   (dev)
  OF4	avant_commit	392	392	392	0   (dev)
  ```
- IR1, ce que `companies.inpi_raw` garde seul. Prod : 2468 entreprises non retirées ont un
  `inpi_raw` (2458 cibles) ; 2268 y portent une date de naissance, mais 25 seulement n'ont aucun
  dirigeant daté dans la table, dont 20 cibles sans dirigeant actif daté ; 3384 pouvoirs, 621
  entreprises à plusieurs pouvoirs ; 2306 dirigeants `inpi`. Lecture : la date de naissance que
  l'API lit sans l'écrire (Q8 (3), D3) ne donnerait un âge qu'à 20 cibles en prod (dev : 44, sur 402
  entreprises, le passage de dev du 2026-09-25 compris, supposé) ; les autres ont déjà la date par
  l'import du stock RNE.
  `sed -n 13,14p $PR` ; `grep -E '^IR1\s' $MR`
  ```
  mesure	avec_inpi_raw	cibles	avec_date_naissance	date_seulement_dans_inpi_raw	cibles_age_seulement_dans_inpi_raw	pouvoirs	plusieurs_pouvoirs	dirigeants_inpi
  IR1	2468	2458	2268	25	20	3384	621	2306
  IR1	2882	2483	2645	402	44	3910	710	2680   (dev)
  ```
- IX1, taille de chaque index (statistiques du 2026-10-20 à 07:34:33, heure du serveur). Prod : clé
  primaire 61.20 Mo, `co_company_birth_active_idx` 20.44 Mo, `appointment_date` 8.34 Mo,
  `company_id` 23.48 Mo, `(company_id, role_type)` 25.52 Mo. Lecture : l'index `company_id` seul,
  début des deux index composites (Q1), pèse 23.48 Mo ; il n'entre pas dans le chantier (Q10).
  `sed -n '17p;29,33p' $PR`
  ```
  mesure	table_name	index_name	mo	last_update
  IX1	company_officers	PRIMARY	61.20	2026-10-20 07:34:33
  IX1	company_officers	co_company_birth_active_idx	20.44	2026-10-20 07:34:33
  IX1	company_officers	company_officers_appointment_date_index	8.34	2026-10-20 07:34:33
  IX1	company_officers	company_officers_company_id_index	23.48	2026-10-20 07:34:33
  IX1	company_officers	company_officers_company_id_role_type_index	25.52	2026-10-20 07:34:33
  ```
- IX2, taille de la table et versions INSTANT. Prod : environ 568418 lignes (estimation du
  serveur ; 633503 comptées par EN6 le matin), 61.20 Mo de données et 77.78 Mo d'index, soit les
  138.98 Mo du relevé, 4 Mo libres, aucune version de ligne laissée par un `ALTER … INSTANT` (MySQL
  en admet 64) ; table créée le 2026-08-17 à 12:52:48 (heure du serveur, fuseau non lu). Lecture :
  rien ne s'oppose à retirer `source_url` en INSTANT (supposé, documentation MySQL).
  `sed -n '44p;47p' $PR`
  ```
  mesure	TABLE_NAME	TABLE_ROWS	donnees_mo	index_mo	libre_mo	CREATE_TIME	versions_instant
  IX2	company_officers	568418	61.20	77.78	4.00	2026-08-17 12:52:48	0
  ```

## Q10 — Suppression de la colonne `source_url`

Relecture neutre du 2026-10-24, au commit `15743f0`. `$DB` = base de dev, en
`SET SESSION TRANSACTION READ ONLY` (`SELECT`, `SHOW`, `EXPLAIN` seulement), heures en UTC.
`$M` = sortie de dev de la requête de relecture (texte d'OF4 au dernier point ; IX1 et IX2 dans la
relecture d'`enrichment_logs`), lancée le 2026-10-24 de 10:57:09 à 10:57:19 UTC.
`$PC` = `database/audit/complement-entreprises-prod.txt`.

- Aucun écrivain ni lecteur : seuls le modèle et la migration de création nomment la colonne. Les
  quatre écrivains passent des listes de colonnes sans elle (Annuaire, API INPI, import RNE,
  Pappers, preuves Q3) ; la fiche n'en rend que des champs choisis ; la fabrique
  `CompanyOfficerFactory` ne l'écrit pas (la recherche couvre `database/factories`).
  `git grep -n -E "source_url" -- app resources/js database tests ':!database/audit' | grep -i -E "officer|CompanyOfficer|company_officers"` ;
  `sed -n '79,90p' app/Http/Controllers/Company/CompanyEnrichmentController.php`
  ```
  app/Models/CompanyOfficer.php:26:        'source_url',
  database/migrations/2025_12_07_120001_create_company_officers_table.php:37:            $table->text('source_url')->nullable();
  $officers = $company->officers() ->whereNull('removal_date') ->orderBy('appointment_date', 'desc') ->get() ->map(fn($officer) => [
      'id' => $officer->id, 'full_name' => $officer->name, 'role' => $officer->role, 'role_type' => $officer->role_type,
      'appointment_date' => $officer->appointment_date, 'birth_date' => $officer->birth_date?->format('Y-m-d'), ]);
  ```
- Façon de faire : colonne `TEXT` facultative et sans index ; MySQL 8.4 la retire en INSTANT, sans
  réécrire la table (supposé, documentation, non rejouable en lecture seule ; aucune version INSTANT
  en dev, donc loin de la limite de 64). Aucune place à rendre : la colonne est vide partout (un
  `NULL` ne prend que son bit de nullité). La clé étrangère entrante
  `procedure_timeline.related_officer_id` porte sur `id`, que la migration ne touche pas.
  (Corrigé par la prod : aucune version INSTANT non plus en prod, IX2, § prod relecture.)
  IX2 de `$M` (ligne `company_officers`) ; preuves Q1 (`SHOW CREATE TABLE company_officers` : `` `source_url` text …, `` sans index)
  ```
  IX2	company_officers	416554	43.58	60.17	6.00	2026-08-17 15:07:38	0
  procedure_timeline	procedure_timeline_related_officer_id_foreign	company_officers	SET NULL
  ```
- Exécution : la migration part au merge vers `main` (CI, `deploy.yml`, `deploy.sh`), site fermé et
  `db` relancée, sans attente de verrou (détail : relecture de `companies`, Q10). Le seul écrivain
  planifié est `enrich:annuaire` ; le `down` de `deploy.sh` tuerait un passage en cours. Or la durée
  d'un passage n'est pas connue : 17 fins pour 77 départs depuis le 2026-08-17, la dernière le
  2026-10-23 à 10:33:15 UTC (12:33 Paris), sans durée enregistrée (une tâche de fond n'est
  inscrite qu'à sa fin, preuves d'`enrichment_logs`, § prod JL1b). « Hors des passages
  d'`enrich:annuaire` (12:00 Paris, et le dimanche à 23:00 Paris) » ne dit donc pas quand un passage
  finit : merger vers `main` entre 09:00 et 10:45 Paris, un jour de semaine autre que le lundi, en
  vérifiant d'abord qu'aucun passage ne tourne encore.
  `grep -E '^JL1b\senrich:annuaire' $PC` ; `grep -n -E "command\('enrich:annuaire" -A1 bootstrap/app.php` ; `grep -n 'tue les tâches' deploy.sh`
  ```
  JL1b	enrich:annuaire	success	17	14	2026-08-17 00:21:57	2026-10-23 10:33:15
  377:        $schedule->command('enrich:annuaire')   378-            ->dailyAt('12:00')
  391:        $schedule->command('enrich:annuaire --missing-address --targets-only')   392-            ->weeklyOn(0, '23:00')
  151:# 1. `down` (étape 2) tue les tâches en cours sans qu'elles relâchent leur verrou
  ```
- Aucune sauvegarde de la prod (#125 fermée) : sans perte, la colonne étant vide (0 au relevé du
  2026-10-20, aucun écrivain depuis : les 633503 lignes du 2026-10-24 ne la remplissent pas, déduit).
- Requêtes d'audit versionnées : aucune ne la nomme ; `mesures-base.sql` la retirera seulement de son
  relevé. Les commandes de dev des preuves qui la nomment (Q3, mesure par source ; Q7) échoueraient à
  une relance : documentation seulement.
  `grep -n "source_url" database/audit/*.sql; echo "rc=$?"`
  ```
  rc=1
  ```
- La liste de la fiche (« rien d'autre que le `$fillable` … et la migration ») est donc juste ; il
  manque seulement la conduite de la migration (point « Exécution »).
- Mesure de prod qui manque, pour le défaut (8) (lecture seule ; comptes). (Corrigé par la prod :
  OF4 lancée le 2026-10-24, 386 cibles, toutes avec un autre dirigeant, § prod relecture.) Testée sur dev le
  2026-10-24 de 10:57:09 à 10:57:19 UTC avec les autres mesures de la relecture (fichier
  `scratchpad/mesures-relecture-d1d.sql`) ; coût : les succès Annuaire du journal par l'index
  `(company_id, source_type)`, et les dirigeants `annuaire` (586905 lignes en prod, EN6).
  ```sql
  SET SESSION TRANSACTION READ ONLY;
  SELECT 'OF4' AS mesure,
         CASE WHEN l.dernier_succes < '2026-03-25 20:50:48' THEN 'avant_commit'
              WHEN l.dernier_succes < (SELECT MIN(created_at) FROM company_officers WHERE source = 'annuaire') THEN 'avant_premier_dirigeant'
              ELSE 'apres' END AS periode,
         COUNT(*) AS entreprises, SUM(o.company_id IS NULL) AS sans_dirigeant_annuaire,
         SUM(o.company_id IS NULL AND c.is_target = 1) AS dont_cibles,
         SUM(o.company_id IS NULL AND NOT EXISTS (SELECT 1 FROM company_officers x WHERE x.company_id = c.id)) AS sans_aucun_dirigeant
  FROM (SELECT company_id, MAX(created_at) AS dernier_succes FROM enrichment_logs
        WHERE source_type = 'annuaire' AND status = 'success' GROUP BY company_id) l
  JOIN companies c ON c.id = l.company_id AND c.deleted_at IS NULL
  LEFT JOIN (SELECT DISTINCT company_id FROM company_officers WHERE source = 'annuaire') o ON o.company_id = l.company_id
  GROUP BY periode ORDER BY periode;
  ```
  Sortie de dev (`$M`) ; aucune entreprise entre le commit et le premier dirigeant écrit :
  ```
  mesure	periode	entreprises	sans_dirigeant_annuaire	dont_cibles	sans_aucun_dirigeant
  OF4	apres	239738	32339	3263	32151
  OF4	avant_commit	392	392	392	0
  ```

## Relecture neutre du 2026-10-24

Fiche `company_officers` d'`audit-base.md` (lignes 143 à 153) relue contre
`database/audit/preuves/company_officers.md`, `$PC`, `database/audit/mesures-prod-2026-10-20.txt` et le
code au commit `15743f0`. Les chiffres de prod (EN6, OF1 à OF3) sont justes.

1. **Défaut (7) : #194 ne prévoit aucun contrôle des dates.**
   - Texte : « — preuves Q8 (6), § prod EN6, OF1 — #194. »
   - Faux : #194 traite la traduction des codes, la date de naissance que l'API lit sans l'écrire, les trois `MAX()` de `vendeur_potentiels` et la session INPI ; rien sur les dates implausibles (1900-01-01, moins de 16 ans).
   - Preuve : `gh issue view 194 --json body --jq .body | grep -n -i -E "plausib|vraisembl|1900|aberr|implaus|bornes"; echo "rc=$?"` → `rc=1`.
   - Correction : « — réparation nouvelle, avec le même contrôle que R18 (dates SIRENE aberrantes), ou à ajouter au cadrage de #194 ».
   - → corrigé : la fiche renvoie le défaut (7) à `réparation nouvelle` (décision de l'utilisateur du 2026-10-24 : aucune issue nouvelle), contrôle voisin de R18. Vérifié : `gh issue view 194 --json body --jq .body | grep -n -i -E "plausib|vraisembl|1900|aberr|implaus|bornes"; echo "rc=$?"` → `rc=1`.
2. **Rôle : une ligne par personne seulement pour l'Annuaire et Pappers.**
   - Texte : « dirigeants des entreprises, une ligne par personne et par source (`annuaire`, `inpi`, `inpi_formalites`, `pappers`) »
   - Faux : l'API INPI et l'import du stock RNE n'écrivent qu'une ligne par entreprise, le premier pouvoir à personne physique (la fiche le dit en Écrite par et en (2)).
   - Preuve : EN6 de prod → `inpi	2306	2306` et `inpi_formalites	43597	43597` (lignes = entreprises) ; preuves Q3 W2, W3.
   - Correction : « une ligne par personne et par source pour l'Annuaire et Pappers, une seule par entreprise pour les deux sources INPI ».
   - → corrigé : le Rôle de la fiche dit « une ligne par personne et par source pour l'Annuaire et Pappers, une seule par entreprise pour les deux sources INPI » (EN6 de prod : `inpi	2306	2306`, `inpi_formalites	43597	43597`).
3. **Écrite par et (3) : l'import RNE du 2026-04-29 est le même en prod.**
   - Texte : « (un dirigeant par entreprise, un seul passage, le 2026-04-29 en dev) » ; « l'import du stock RNE du 2026-04-29 (dev) »
   - Faux, par défaut : EN6 donne en prod la même date, de la première création à la dernière mise à jour.
   - Preuve : `grep -E '^EN6\sinpi_formalites' $PC` → `EN6	inpi_formalites	43597	43597	42851	1	8	43597	2026-04-29 16:04:24	2026-04-29 17:41:14`.
   - Correction : « le 2026-04-29, de 16:04:24 à 17:41:14 UTC, en prod comme en dev ».
   - → corrigé : la fiche (Écrite par, défaut (3)) et les preuves (Q6) disent « le 2026-04-29, de 16:04:24 à 17:41:14 UTC, en prod comme en dev ».
4. **Écrite par : les dates du cron INPI sont celles de commits.**
   - Texte : « par le cron `companies:enrich-inpi` du 2026-03-17 au 2026-04-17, commenté depuis »
   - Faux, par excès : ce sont les dates des commits qui le planifient (`eccf77e`) et le commentent (`d2419e0`) ; les lignes `inpi` de dev naissent du 2026-04-09 au 2026-04-18, puis au compte-gouttes.
   - Preuve : preuves Q3 W2 et Q6 (`2026-04-09 248 · … · 04-18 45`).
   - Correction : « par le cron `companies:enrich-inpi`, planifié par un commit du 2026-03-17 et commenté par un commit du 2026-04-17 (lignes de dev créées du 2026-04-09 au 2026-04-18) ».
   - → corrigé : la fiche et les preuves (Q3 W2, Q5, Q6) disent « planifié par un commit du 2026-03-17 et commenté par un commit du 2026-04-17 (lignes de dev créées du 2026-04-09 au 2026-04-18) ».
5. **Défaut (3) : ce qui est déduit, ce sont les entreprises créées après l'import.**
   - Texte : « les cibles venues depuis l'import n'en ont aucun (déduit) »
   - Faux, en partie : l'import ne rattache que les SIREN déjà présents ; une entreprise présente le 2026-04-29 et devenue cible ensuite a pu recevoir un dirigeant daté. La déduction des preuves porte sur les 3684 cibles de plus en prod qu'en dev, sans dirigeant daté de plus (31407 dans les deux bases).
   - Preuve : preuves § prod OF2 (« 31407, comme en dev, pour 3684 cibles de plus ; déduit ») ; `CLAUDE.md`, Pièges (« ne rattachent que les SIREN déjà présents »).
   - Correction : « les entreprises créées après l'import n'en ont aucun (déduit : 31407 cibles datées en prod comme en dev, pour 3684 cibles de plus) ».
   - → corrigé : la fiche et la lecture d'OF2 (§ prod) disent « les entreprises créées après l'import n'en ont aucun (déduit : l'import ne rattache que les SIREN déjà présents ; 31407 cibles datées en prod comme en dev, pour 3684 cibles de plus) ».
6. **Défaut (1) : 12717 est un nombre de dirigeants, et « gérants » vient du recoupement de dev.**
   - Texte : « La carte et son export affichent donc « Président » pour les 12717 gérants datés des cibles »
   - Faux, par excès : 12717 compte les lignes `30` actives et datées de cibles (OF1) ; la carte n'en affiche qu'un par cible, et le plus âgé quand il y en a plusieurs ; que ce soient des gérants vient du recoupement de dev (10085 paires sur 10604, 95 %).
   - Preuve : `grep -E '^OF1\sinpi_formalites\scode 30' $PC` → `OF1	inpi_formalites	code 30	14054	14048	12723	12717	0` ; preuves Q4 L2 (`attachDirigeants()` retient un dirigeant) et Q8 (1).
   - Correction : « La carte et son export affichent donc « Président » pour au plus 12717 dirigeants datés de cibles au code `30`, des gérants à 95 % d'après le recoupement de dev ».
   - → corrigé : la fiche et les preuves (Q9) disent « au plus 12717 dirigeants datés de cibles au code `30`, des gérants à 95 % d'après le recoupement de dev ».
7. **Défaut (8) : la borne du commit est sans effet en dev.**
   - Texte : « non mesuré en prod (supposé : date de mise en prod de `c417ade` inconnue, la borne est l'heure du commit) »
   - Précision : le premier dirigeant `annuaire` écrit date du 2026-03-27 à 11:00:00 UTC, en prod comme en dev (EN6), et aucune entreprise de dev n'a son dernier succès Annuaire entre le commit et cette heure : la borne ne change pas les 392 cibles. La mesure de prod s'écrit (OF4, en Q10).
   - Preuve : `grep -E '^EN6\sannuaire' $PC` → `… 586905	2026-03-27 11:00:00	2026-10-23 10:33:11` ; OF4 de `$M` → `avant_commit 392 392 392 0`, aucune ligne `avant_premier_dirigeant`.
   - Correction : « non mesuré en prod (OF4) ; en dev, la borne est sans effet : aucun dernier succès entre le commit (2026-03-25 20:50:48 UTC) et le premier dirigeant `annuaire` écrit (2026-03-27 11:00:00 UTC) ».
   - → corrigé, et mesuré en prod : OF4 compte 386 cibles, toutes avec un dirigeant d'une autre source, et aucune entre le commit et le premier dirigeant écrit (§ prod relecture) ; la fiche (défaut (8)) et les preuves (Q6, Q8 (7)) le disent.
8. **Chantier B1 : un créneau qui ne dit pas quand finit un passage.**
   - Texte : « un changement de structure sur 139 Mo, hors des passages d'`enrich:annuaire` (12:00 Paris, et le dimanche à 23:00 Paris), qui écrit la table. »
   - Faux, par omission : la migration part au merge vers `main`, et la durée d'un passage d'`enrich:annuaire` n'est pas connue (17 fins pour 77 départs) ; `deploy.sh` tuerait un passage en cours. La suppression elle-même est instantanée (INSTANT, supposé) : la taille de 139 Mo ne pèse pas.
   - Preuve : Q10 (JL1b, `deploy.sh` l. 151, `deploy.yml` l. 5-9).
   - Correction : « une suppression sans réécriture de la table (INSTANT, supposé), mergée vers `main` entre 09:00 et 10:45 Paris un jour de semaine autre que le lundi, après avoir vérifié qu'aucun passage d'`enrich:annuaire` ne tourne ».
   - → corrigé : « Préalables » du chantier donne le merge vers `main` entre 09:00 et 10:45 Paris un jour de semaine autre que le lundi, après avoir vérifié qu'aucun passage d'`enrich:annuaire` ne tourne, et une suppression en INSTANT (supposé ; IX2 de prod : aucune version INSTANT). Vérifié : `sed -n 5,9p .github/workflows/deploy.yml` ; `deploy.sh` lu (l. 73 `down`, l. 132 `migrate --force`, l. 151).

Points vérifiés justes : volume et couverture du relevé (7.5 %, 1.8 %, 676, 569, 0) ; 586905, 353165, 43597, 2306, 695 ; dates seulement chez `inpi_formalites` (42851) et `pappers` (540) (EN6) ; 44684 et 31407 sur 48506, 65 % (OF2) ; traductions `30` et `40` (`RoleDirigeant.php:26-33`) et recoupement de dev (10085 sur 10604, 6958 sur 6997, 9808 sur 10425, 822 sur 839) ; 40487 codes bruts (somme des codes d'OF1) ; 8897 et 1697, 1692 et 5 ; 43391 sur 633503 ; texte « 89 % » de `Carte.tsx:2325` et six commentaires ; 34082, 34062, 24907, 33914 (OF3) ; aucune fin de mandat, toutes lignes actives ; 14 âges hors bornes, 1 au 1900-01-01, 8 de moins de 16 ans ; tuile « Dirigeant connu » (R16) ; coche « Pappers » ; trouvaille pour D1c sur le code `40` de `bodacc_scan` ; `CompanyOfficer.php:26` ; renvois #194 pour (1) et (3) ; fuseaux et séparateurs de milliers.
