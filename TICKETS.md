# TICKETS — Audit Codebase M&A Platform

> Tickets générés suite à l'audit complet du 07/03/2026.
> Chaque ticket contient un prompt prêt à l'emploi pour un agent IA.

---

## Légende

- Criticité : CRITIQUE | MAJEUR | MOYEN | AMELIORATION
- Statut : `[ ]` À faire | `[x]` Terminé

## MAJEUR — T21 — Supprimer la table `data_coverage_stats` (zombie)

**Fichier :** `database/migrations/2025_12_07_120007_create_data_coverage_stats_table.php`
**Problème :** La table `data_coverage_stats` a été créée en décembre mais n'est jamais alimentée ni lue.
Aucun controller, aucun service, aucune commande ne fait référence au modèle `DataCoverageStat` en dehors
de sa propre définition. C'est du dead weight en BDD.

**Prompt agent :**

```
La table `data_coverage_stats` et son modèle associé sont des zombies : créés mais jamais utilisés.

1. Vérifie avec grep dans tout app/ et resources/ qu'aucun fichier (controller, service, vue, commande)
   n'importe ou n'utilise DataCoverageStat ou 'data_coverage_stats'.
   Si des usages sont trouvés, liste-les et ne supprime rien avant d'avoir analysé l'impact.

2. Si aucun usage n'est trouvé :
   a. Crée le fichier database/migrations/YYYY_MM_DD_HHMMSS_drop_data_coverage_stats_table.php
      (remplace YYYY_MM_DD_HHMMSS par la date et heure actuelles) avec :
      - up() : Schema::dropIfExists('data_coverage_stats');
      - down() : recrée la table avec les colonnes d'origine (copie depuis la migration de création)

   b. Supprime le fichier app/Models/DataCoverageStat.php

3. Exécute php artisan migrate pour appliquer la suppression.
4. Vérifie qu'aucune erreur ne subsiste.
```

**Statut :** [ ]

---

## MAJEUR — T22 — Supprimer la table `company_documents` (non implémentée)

**Fichier :** `database/migrations/2025_12_07_120004_create_company_documents_table.php`
**Problème :** La table `company_documents` est créée et la relation `Company::documents()` existe, mais
aucun `CompanyDocument::create()` n'existe dans le code. `LegifranceService` et `BoampService` importent
le modèle sans jamais l'utiliser. La table est vide en production. Elle était prévue pour stocker des URLs
de jugements mais n'a jamais été implémentée.

**Prompt agent :**

```
La table `company_documents` est définie mais jamais alimentée.

1. Vérifie avec grep dans tout app/ qu'aucun CompanyDocument::create(), ->documents()->create(), ou
   insert dans 'company_documents' n'existe.
   Vérifie également que CompanyEnrichmentController::show() retourne toujours un tableau vide pour
   la clé 'documents'.

2. Si aucune insertion n'est trouvée :
   a. Dans app/Models/Company.php, supprime la méthode documents() et l'import use App\Models\CompanyDocument;

   b. Dans app/Services/LegifranceService.php, supprime l'import use App\Models\CompanyDocument;
      (et tout code qui le référence, s'il y en a).

   c. Dans app/Services/BoampService.php, idem.

   d. Dans app/Http/Controllers/Company/CompanyEnrichmentController.php, supprime la ligne qui
      construit 'documents' => $company->documents()->...

   e. Supprime app/Models/CompanyDocument.php

   f. Crée une migration drop_company_documents_table avec :
      - up() : Schema::dropIfExists('company_documents');
      - down() : recrée la table (copie les colonnes depuis la migration d'origine)

3. Exécute php artisan migrate.
```

**Statut :** [ ]

---

## MOYEN — T23 — Vérifier et purger `companies.activity` et `companies.status`

**Fichier :** `database/migrations/2025_11_30_164001_companies.php` (migration originale)
**Problème :** Les colonnes `activity` (string) et `status` (string nullable) de la table `companies`
datent de la migration initiale. `health_status` (enum précis) a remplacé `status` pour la logique M&A,
et `ape_label` + `naf_code` couvrent déjà `activity`. Ces colonnes pourraient être des orphelines.

**Prompt agent :**

```
Deux colonnes de la table `companies` sont potentiellement inutiles : `activity` et `status`.

1. Analyse l'usage de `activity` :
   - grep -r "->activity" app/ resources/ --include="*.php" --include="*.tsx" --include="*.jsx"
   - grep -r "'activity'" app/ resources/ --include="*.php" --include="*.tsx" --include="*.jsx"
   - Vérifie si elle est dans le $fillable de Company.php
   - Vérifie si elle est alimentée dans CompanyRepository, AnnuaireEntreprisesService, BodaccScanService

2. Analyse l'usage de `status` :
   - Même commandes grep pour 'status' (attention aux faux positifs : 'health_status', 'status_code' etc.)
   - Distingue les usages de companies.status des autres statuts (HTTP, imports...)

3. Pour chaque colonne :
   - Si elle n'est jamais lue ni écrite dans le code applicatif :
     a. Crée une migration pour la supprimer avec dropColumn()
     b. Retire-la du $fillable de app/Models/Company.php
   - Si elle est encore utilisée quelque part :
     a. Documente l'usage trouvé dans ce ticket
     b. Ne supprime pas la colonne

4. Exécute php artisan migrate après chaque suppression validée.
```

**Statut :** [ ]

---

## MOYEN — T24 — Supprimer les index `company_id` redondants

**Fichiers :**

- `database/migrations/2025_12_07_120000_create_financial_data_table.php`
- `database/migrations/2025_12_12_175308_create_company_valuations_table.php`

**Problème :** Les deux migrations créent un `index('company_id')` manuel **en plus** d'une contrainte
qui rend déjà cet index superflu :

- `financial_data` : `unique(['company_id', 'fiscal_year_end'])` inclut déjà `company_id` comme préfixe
- `company_valuations` : `constrained()` sur la FK crée automatiquement un index sur `company_id`

Ces doublons consomment de l'espace disque et ralentissent les écritures inutilement.

**Prompt agent :**

```
Deux tables ont des index redondants sur company_id à supprimer.

1. Vérifie l'état réel des index en base :
   SHOW INDEX FROM financial_data WHERE Column_name = 'company_id';
   SHOW INDEX FROM company_valuations WHERE Column_name = 'company_id';
   (via php artisan tinker ou phpMyAdmin)

2. Si plusieurs index existent bien sur company_id dans ces tables, crée une migration :
   database/migrations/YYYY_MM_DD_drop_redundant_company_id_indexes.php

   public function up(): void
   {
       // financial_data : l'index solo est redondant avec l'unique (company_id, fiscal_year_end)
       Schema::table('financial_data', function (Blueprint $table) {
           $table->dropIndex(['company_id']); // supprime financial_data_company_id_index
       });

       // company_valuations : l'index solo est redondant avec la FK (constrained crée un index)
       Schema::table('company_valuations', function (Blueprint $table) {
           $table->dropIndex(['company_id']); // supprime company_valuations_company_id_index
       });
   }

   public function down(): void
   {
       Schema::table('financial_data', function (Blueprint $table) {
           $table->index('company_id');
       });
       Schema::table('company_valuations', function (Blueprint $table) {
           $table->index('company_id');
       });
   }

3. Exécute php artisan migrate.
4. Vérifie avec SHOW INDEX que les index FK et unique sont toujours présents.
```

**Statut :** [ ]

---

## MOYEN — T25 — Corriger `BodaccScan` : colonnes INPI absentes du `$fillable`

**Fichier :** `app/Models/BodaccScan.php`
**Problème :** Le modèle `BodaccScan` (multi-années, sans global scope) n'a pas les colonnes INPI dans
son `$fillable` ni dans ses `$casts`, contrairement à `BodaccScan2025`. Toute écriture INPI via ce modèle
serait silencieusement ignorée par Eloquent (mass assignment protection).

**Prompt agent :**

```
Dans app/Models/BodaccScan.php, les colonnes INPI ajoutées par la migration
2026_03_06_100001_add_inpi_columns_to_bodacc_scan.php sont absentes du $fillable et des $casts.

Compare le $fillable et les $casts de BodaccScan avec ceux de BodaccScan2025 (qui est à jour).

1. Ajoute dans $fillable de BodaccScan les colonnes manquantes :
   'capital_social',
   'devise_capital',
   'nom_dirigeant',
   'fonction_dirigeant',
   'forme_juridique_inpi',
   'nb_etablissements',
   'nb_representants',
   'inpi_has_bilans_pdf',
   'inpi_raw',
   'inpi_enriched_at',

2. Ajoute dans $casts de BodaccScan :
   'inpi_raw'            => 'array',
   'inpi_has_bilans_pdf' => 'boolean',
   'inpi_enriched_at'    => 'datetime',

3. Vérifie que BodaccScan2025 et BodaccScan ont désormais des $fillable et $casts identiques
   (à l'exception du global scope et du hook creating qui sont propres à BodaccScan2025).
```

**Statut :** [ ]

---

## AMELIORATION — T26 — Renommer `rcs_changes_2025` pour support multi-années

**Fichier :** `database/migrations/2026_03_03_100003_create_rcs_changes_2025_table.php`
**Problème :** La table `rcs_changes_2025` a l'année hardcodée dans son nom. Comme `bodacc_scan_2025`
a déjà été renommée en `bodacc_scan` + colonne `scan_year` pour gérer plusieurs années, la même logique
devrait s'appliquer ici pour maintenir la cohérence et éviter de créer `rcs_changes_2026` l'an prochain.

**Prompt agent :**

```
La table rcs_changes_2025 a l'année hardcodée dans son nom, ce qui est incohérent avec la table
bodacc_scan qui utilise une colonne scan_year pour le multi-années.

1. Crée une migration YYYY_MM_DD_rename_rcs_changes_2025_add_year.php qui :
   a. Renomme la table : Schema::rename('rcs_changes_2025', 'rcs_changes');
   b. Ajoute une colonne : $table->smallInteger('scan_year')->unsigned()->default(2025)->after('id')->index();
   c. Remplit les enregistrements existants : DB::table('rcs_changes')->update(['scan_year' => 2025]);
   d. Met à jour la contrainte unique pour intégrer scan_year :
      DROP INDEX rcs_changes_2025_siren_date_changement_type_changement_unique
      ADD UNIQUE KEY rcs_changes_siren_date_scan_year_unique (siren, date_changement, type_changement, scan_year)

2. Dans app/Models/RcsChange2025.php :
   - Renomme la classe en RcsChange (ou crée un alias de rétrocompatibilité)
   - Change protected $table = 'rcs_changes';
   - Ajoute un global scope WHERE scan_year = 2025 (comme BodaccScan2025) pour la rétrocompatibilité

3. Dans tous les fichiers qui utilisent RcsChange2025 :
   - Mets à jour les imports et les références

4. Exécute php artisan migrate et vérifie que les requêtes du module Cessions fonctionnent toujours.
```

**Statut :** [ ]
