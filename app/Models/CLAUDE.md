# CLAUDE.md — `app/Models/` : Modèles Eloquent

> `Company` est le hub central. Toutes les relations en partent.
> Lire ce fichier avant toute requête impliquant des entreprises.

## Les deux familles de modèles

### Module Reprise (pipeline M&A)
| Modèle | Table | Rôle |
|--------|-------|------|
| `Company` | `companies` | Hub — identité légale + health_status + is_target |
| `OpportunityScore` | `opportunity_scores` | Score 0-100 (**relation HasOne**, pas colonne) |
| `CompanyValuation` | `company_valuations` | Fourchette de valorisation |
| `FinancialData` | `financial_data` | Données Pappers (CA, résultat, bilans) |
| `CompanyOfficer` | `company_officers` | Dirigeants et mandataires |
| `BodaccAnnouncement` | `bodacc_announcements` | Annonces brutes BODACC |
| `DifficultyReason` | `difficulty_reasons` | Raisons de difficulté (source BODACC local) |
| `ProcedureTimeline` | `procedure_timelines` | Événements procédure (source BODACC local) |
| `CompanyDocument` | `company_documents` | Documents liés |
| `EnrichmentLog` | `enrichment_logs` | Historique des enrichissements |
| `Favorite` | `favorites` | Favoris par cookie visiteur |

### Module Cessions (RCS)
| Modèle | Table | Rôle |
|--------|-------|------|
| `BodaccScan` | `bodacc_scan` | Cessions multi-années — **pas de global scope** |
| `BodaccScan2025` | `bodacc_scan` | Cessions 2025 uniquement — **global scope `scan_year=2025`** |
| `RcsChange2025` | `rcs_changes_2025` | Changements RCS (direction, capital, siège) |
| `CsvImport` | `csv_imports` | Métadonnées d'un import CSV |
| `PublicContract` | `public_contracts` | Marchés publics DECP — siren, uid, montant, duree_mois, date_notification, date_fin_estimee, objet, acheteur_siret, modification_id |

### Infrastructure
`BodaccScanJob`, `ScanHistory`, `DataCoverageStat`, `User`, `BodaccSyncQueue`, `CronRun`

> `CronRun` — table `cron_runs` (monitoring). Une ligne par exécution de tâche planifiée :
> `command`, `status` (success/failed), `runtime_ms`, `ran_at`. Écrit par `App\Listeners\RecordCronRun`
> (écoute les événements scheduler), lu par la commande `monitor:cron-digest` (récap ntfy quotidien).

> `BodaccSyncQueue` — table de staging entre le scan BODACC (phase 1) et la sync SIRENE (phase 2).
> Colonnes clés : `scan_history_id` (FK), `siren`, `status` (pending/processed/failed), `error_message`.
> Unique sur `(scan_history_id, siren)` — déduplication inter-keywords garantie par la BDD.
> Scopes disponibles : `pending()`, `forScan(int $id)`.

---

## Pièges critiques

### 1. `opportunityScore` est une RELATION, pas une colonne
```php
// ✅ Correct
$company->opportunityScore->score
$company->opportunityScore->level

// ❌ Faux — company n'a pas de colonne opportunity_score
$company->opportunity_score
Company::select('opportunity_score')  // erreur SQL
```

### 2. Soft deletes — cascade partielle intentionnelle
`Company`, `DifficultyReason` et `ProcedureTimeline` ont `SoftDeletes`. Sur `Company::delete()` :
- **Cascadé** : `difficultyReasons`, `procedureTimeline` (soft-deleted avec l'entreprise)
- **Non cascadé** : `financialData`, `officers`, `bodaccAnnouncements` (conservés pour audit)

Sur `restore()` : `difficultyReasons` et `procedureTimeline` sont restaurés automatiquement.

### 3. Upsert — toujours `withTrashed()`
```php
// Dans CompanyRepository::upsertFromDto() — ne jamais changer ce pattern :
Company::withTrashed()->updateOrCreate(['siren' => $siren], [...]);
// puis : if ($company->trashed()) { $company->restore(); }
```

### 4. `DB::table('companies')` — ajouter le filtre soft-delete manuellement
```php
// Eloquent l'exclut automatiquement. DB::table() ne le fait PAS :
DB::table('companies')->whereNull('deleted_at')->...
```

### 5. `BodaccScan` vs `BodaccScan2025` — même table, scopes différents
```php
BodaccScan::query()      // toutes les années — pour comparaisons N vs N-1
BodaccScan2025::query()  // WHERE scan_year = 2025 automatique — pour stats courantes
```
⚠️ **Ne pas utiliser `BodaccScan` pour les stats 2025** : le global scope de `BodaccScan2025` est là pour éviter des oublis de filtre.

---

## Champs clés de `Company`

| Champ | Type PHP | Valeurs possibles |
|-------|----------|------------------|
| `siren` | string(9) | Identifiant unique légal |
| `health_status` | string | `liquidation` `judicial_recovery` `collective_procedure` `in_difficulty` `healthy` `unknown` |
| `is_target` | bool | `true` = procédure collective → éligible au scoring |
| `naf_code` | string | Format `"47.11Z"` (avec point — source SIRENE) |
| `inpi_raw` | array | JSON brut INPI — cast automatique |

---

## Scopes disponibles sur `OpportunityScore`

```php
OpportunityScore::byLevel('excellent')->get()
OpportunityScore::minScore(60)->get()
// Accesseurs : $score->level_label, $score->confidence_label (en français)
```

---

## Eager loading recommandé

```php
// Page opportunités
Company::with(['opportunityScore', 'valuation'])->...

// Fiche entreprise complète
Company::with([
    'opportunityScore', 'valuation', 'financialData',
    'officers', 'difficultyReasons', 'procedureTimeline',
    'bodaccAnnouncements'
])->findOrFail($id)
```

---

---

## Factories disponibles (`database/factories/`)

6 factories créées pour le développement local (`DevDataSeeder`) :

| Factory | Modèle | States disponibles |
|---------|--------|--------------------|
| `CompanyFactory` | `Company` | `liquidation()`, `redressement()`, `healthy()`, `withInpi()` |
| `OpportunityScoreFactory` | `OpportunityScore` | `excellent()`, `good()`, `low()` |
| `CompanyValuationFactory` | `CompanyValuation` | _(aucun state)_ |
| `FinancialDataFactory` | `FinancialData` | `forYear(int)`, `fromInfogreffe()`, `fromInpi()`, `deficitaire()` |
| `CompanyOfficerFactory` | `CompanyOfficer` | `ageSenior()`, `liquidateur()` |
| `BodaccScanFactory` | `BodaccScan` | `cession()`, `forYear(int)`, `withInpi()` |

Les modèles `Company`, `OpportunityScore`, `CompanyValuation` et `BodaccScan` ont le trait `HasFactory`.

⚠️ **`cession_type`** sur `BodaccScan` est `NOT NULL` — utiliser `'unknown'` pour les non-cessions (pas `null`).
⚠️ **`recommendation`** sur `OpportunityScore` est `NOT NULL` — toujours fournir une valeur.

---

## Ce que Claude NE doit PAS faire ici

- Ajouter une colonne `opportunity_score` ou `valuation` sur `companies` — ce sont des relations
- Mettre de la logique métier dans un modèle — utiliser les Services
- Oublier `withTrashed()` dans `upsertFromDto()` (réactive les soft-deleted au lieu de créer un doublon)
- Utiliser `BodaccScan` pour des requêtes 2025 seules sans ajouter `where('scan_year', 2025)`

> Dernière mise à jour : 2026-06-01 — `CronRun` ajouté (Infrastructure, table `cron_runs`) — monitoring des exécutions de crons, alimenté par `RecordCronRun`, lu par `monitor:cron-digest`.
>
> 2026-05-21 — `PublicContract` ajouté dans Module Cessions (table `public_contracts`, clé `uid`, jointure via `siren`).
>
> 2026-05-02 — Section "Factories disponibles" ajoutée : 6 factories créées pour `DevDataSeeder` (Company, OpportunityScore, CompanyValuation, FinancialData, CompanyOfficer, BodaccScan). `HasFactory` ajouté sur `Company`, `OpportunityScore`, `CompanyValuation`, `BodaccScan`. Pièges `cession_type NOT NULL` et `recommendation NOT NULL` documentés.
