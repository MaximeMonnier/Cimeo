# CLAUDE.md — `database/migrations/` : Migrations

> ~55 migrations de nov 2025 à juin 2026. Ne jamais modifier une migration déjà exécutée en production.

## Chronologie des tables principales

| Période | Tables créées |
|---------|--------------|
| Nov 2025 | `companies`, `bodacc_announcements`, `scan_histories` |
| Déc 2025 | `financial_data`, `company_officers`, `difficulty_reasons`, `procedure_timelines`, `company_documents`, `opportunity_scores`, `company_valuations`, `enrichment_logs`, `favorites` |
| Fév 2026 | `bodacc_scan_jobs`, `data_coverage_stats` |
| Mar 2026 | `csv_imports`, `bodacc_scan` (multi-années), `rcs_changes_2025` |
| Mar-Avr 2026 | Index, soft-deletes, colonnes INPI, géocodage, UTF8MB4 |
| Avr 2026 | `bodacc_sync_queue` (staging scan→sync, ADR-003), indexes perf `bodacc_scan` (`year_naf`, `enriched_at`, `capital_social`, `nom_dirigeant`, `created_at`, `year_raison`), `date_naissance_dirigeant VARCHAR(10) nullable` sur `bodacc_scan`, `nb_etablissements` `tinyint` → `smallint unsigned` sur `companies` (max 255 → 65535), `categorie_vente VARCHAR(150) nullable` sur `bodacc_scan` (+ index `bodacc_scan_categorie_vente_idx`) |
| Mai 2026 | `public_contracts` (marchés publics DECP — `uid VARCHAR(100) UNIQUE`, `siren VARCHAR(9)`, `montant DECIMAL(15,2)`, `date_fin_estimee DATE`, index composé `pc_siren_fin_modif_idx`) · `vendeur_scores` (probabilité de cession — `siren VARCHAR(9) UNIQUE`, `score TINYINT UNSIGNED`, `level ENUM(tres_probable,probable,possible,faible)`, `confidence ENUM(high,medium,low)`, `details JSON`, `recommendation TEXT`, index sur `score` et `level`) · `ma_news` (presse M&A — `source VARCHAR(50)`, `external_id VARCHAR(255)`, `url TEXT`, `titre VARCHAR(500)`, `resume TEXT`, `date_publication DATE`, `type_operation VARCHAR(50)`, `montant_euros BIGINT UNSIGNED`, `acheteur/cible/ville`, `is_relevant BOOL`, `siren CHAR(9)`, `siren_confidence TINYINT UNSIGNED`, `claude_processed BOOL`, UNIQUE `uq_ma_news_source_ext(source,external_id)`) · `add_enrichment_fields_to_ma_news` (+3 colonnes Phase B — `secteur VARCHAR(100) NULL`, `is_pme BOOLEAN NULL`, `pays_acheteur VARCHAR(50) NULL`) |

---

## Conventions observées

**Nommage des fichiers :**
```
YYYY_MM_DD_HHMMSS_description_action_table.php
```
- `create_{table}` pour les créations
- `add_{colonnes}_to_{table}` pour les ajouts de colonnes
- `drop_{table}` ou `drop_{colonnes}_from_{table}` pour les suppressions

**Toujours implémenter `down()`** — même pour les migrations d'index ou de colonnes optionnelles.

**Classes anonymes** (`return new class extends Migration`) — pattern Laravel 10+ utilisé dans tout le projet.

---

## Points d'attention

**`bodacc_scan`** — table multi-années depuis mars 2026. Avant : `bodacc_scan_2025` (table séparée renommée via `rename_bodacc_scan_2025_add_scan_year`). La colonne `scan_year` discrimine les années. Voir `app/Models/CLAUDE.md` pour les modèles associés.

**Soft-deletes** — ajoutés en deux temps :
- `companies` : migration `2026_03_16_000001_add_soft_deletes_to_companies`
- `difficulty_reasons` + `procedure_timelines` : migration `2026_04_01_000000_add_soft_deletes_to_difficulty_reasons_and_procedure_timeline`

**`bodacc_sync_queue`** — table de staging créée en avr 2026 (ADR-003). Contrainte unique `(scan_history_id, siren)`. FK cascade vers `scan_histories`. Voir `app/Models/BodaccSyncQueue.php`.

**Index de performance `bodacc_scan` (avr 2026) :**
| Index | Colonnes | Utilisé par |
|-------|----------|-------------|
| `bodacc_scan_created_at_idx` | `created_at` | `StatsController::buildVueEnsembleData()` — requête "nouvelles cessions des 7 derniers jours" (évite full scan ~556k lignes) |
| `bodacc_scan_year_raison_idx` | `(scan_year, raison_sociale)` | `EntreprisesController` — ORDER BY `raison_sociale` sur la page Entreprises Module Cessions (évite filesort ~157k lignes → ~50ms) |
| `bodacc_scan_year_type_siren_idx` | `(scan_year, type_annonce, siren)` | `VendeurRepository` — index couvrant pour la sous-requête `SELECT DISTINCT siren WHERE type_annonce='cession_fonds'` (LEFT JOIN IS NULL, index-only scan) |
| `bodacc_scan_year_type_date_idx` | `(scan_year, type_annonce, date_publication)` | `VendeurRepository::getVendeursPotentiels()` — WHERE `scan_year IN(…) AND type_annonce='modification' AND date_publication >= …` |

**Index couvrants `(col, siren)` (mai 2026 — migration `2026_05_29_000001`) :**
| Index | Colonnes | Utilisé par |
|-------|----------|-------------|
| `bodacc_scan_capital_siren_idx`   | `(capital_social, siren)`   | `AdminStatusService::fetchBodaccScanAggregates()` — `COUNT(DISTINCT siren) WHERE capital_social IS NOT NULL` en index-only (263 s → 2,1 s) |
| `bodacc_scan_dirigeant_siren_idx` | `(nom_dirigeant, siren)`    | idem — `COUNT(DISTINCT siren) WHERE nom_dirigeant IS NOT NULL` (>220 s → ~2 s) |
| `bodacc_scan_inpi_siren_idx`      | `(inpi_enriched_at, siren)` | idem — `COUNT(DISTINCT siren) WHERE inpi_enriched_at IS NOT NULL` (12,9 s → ~1 s) |

⚠️ **Règle** : tout `COUNT(DISTINCT siren) WHERE col …` sur `bodacc_scan` exige un index **couvrant** `(col, siren)`. Sans `siren` dans l'index, MySQL fait un lookup PK aléatoire par ligne matchée — catastrophique sur ~1,1M lignes (la requête `/admin` dépassait 700 s et le timeout PHP empêchait le cache de se peupler).
Les anciens index mono-colonne `bodacc_scan_capital_social_idx`, `bodacc_scan_nom_dirigeant_idx`, `bodacc_scan_inpi_enriched_at_index` ont été **supprimés** par cette migration (couverts par préfixe gauche des composites — bilan net : 0 index ajouté).

**UTF8MB4** — migration `2026_03_25_000000_fix_utf8mb4_text_columns` corrige les colonnes `TEXT` pour supporter les emojis/caractères spéciaux BODACC. Toutes les nouvelles colonnes `TEXT`/`VARCHAR` doivent utiliser le charset par défaut du projet (utf8mb4).

**`valuation_inputs`** — table supprimée (`2026_03_06_000001_drop_valuation_inputs_table`). Ne pas la recréer — la valorisation est calculée à la volée par `ValuationCalculator`.

**`companies.nb_etablissements`** — migration `2026_04_20_193834_fix_nb_etablissements_column_type` : colonne passée de `tinyint unsigned` (max 255) à `smallint unsigned` (max 65535). Raison : CARREFOUR (1 470 établissements) provoquait un overflow SQLSTATE[22003] lors de l'enrichissement INPI.

---

## Commandes utiles

```bash
php artisan migrate                    # Appliquer les migrations en attente
php artisan migrate:status             # État de toutes les migrations
php artisan migrate:rollback           # Annuler la dernière migration
php artisan migrate --pretend          # Afficher le SQL sans exécuter
php artisan make:migration add_x_to_y  # Créer une nouvelle migration
```

---

## Ce que Claude NE doit PAS faire ici

- Modifier une migration déjà exécutée — toujours créer une nouvelle migration
- Créer une colonne `opportunity_score` sur `companies` — c'est une relation (table séparée)
- Oublier `->whereNull('deleted_at')` dans les requêtes `DB::table()` après ajout soft-delete
- Créer une migration sans `down()` implémenté

> Dernière mise à jour : 2026-06-07 — `2026_06_07_000001_add_geocoding_to_listings_table` : colonnes `latitude`/`longitude` `decimal(10,7)` + `geocoded_at` sur `listings`. Géocodage de la commune des annonces via la BAN (commande `listings:geocode`, cron 08h30) → markers individuels de la carte d'accueil (zoom ≥ 8). Total migrations : ~57.
>
> 2026-06-01 (v2) — `create_cron_runs_table` : table `cron_runs` (monitoring exécutions crons — `command`, `status` success/failed, `runtime_ms`, `ran_at` + index sur `command` et `ran_at`). Alimentée par `App\Listeners\RecordCronRun`, lue par `monitor:cron-digest` (récap ntfy quotidien). Total migrations : ~56.
>
> 2026-05-21 (v2) — `create_vendeur_scores_table` : table `vendeur_scores` (siren UNIQUE, score, level, confidence, details JSON, recommendation, index score+level). Migrations total : 51.
>
> 2026-05-21 — `create_public_contracts_table` : table `public_contracts` (uid UNIQUE, siren, montant, date_fin_estimee, index composé). Migrations total : 50.
>
> 2026-04-20 (v2) — `fix_nb_etablissements_column_type` : `companies.nb_etablissements` `tinyint` → `smallint unsigned` (débordement CARREFOUR 1470 établissements). Migrations total : 49.
>
> 2026-04-20 — 2 nouveaux index `bodacc_scan` pour le Module Vendeur : `bodacc_scan_year_type_siren_idx` (couvrant pour SELECT DISTINCT siren des cessions) et `bodacc_scan_year_type_date_idx` (requête modifications 24 mois). Migration : `2026_04_20_100000_add_vendeur_indexes_to_bodacc_scan`.

> 2026-04-19 — `add_date_naissance_dirigeant_to_bodacc_scan` : `VARCHAR(10) nullable after fonction_dirigeant`. Alimentée par `InpiEnrichmentService::enrichSiren()` (format `"YYYY-MM"`).

> 2026-04-17 — 2 nouveaux index bodacc_scan : bodacc_scan_created_at_idx (created_at, pour requête signaux 7j) et bodacc_scan_year_raison_idx (scan_year, raison_sociale, pour ORDER BY page Entreprises).

> 2026-06-01 (OPT-V1/V2) — `create_vendeur_potentiels_table` (`2026_06_01_000002`) : table de stats précalculées `vendeur_potentiels` (1 ligne/SIREN, 169 374) pour les pages Vendeurs + Analyse — `siren` UNIQUE + ~28 colonnes dénormalisées (famille, code_postal/departement_carte DOM-TOM, age_dirigeant, types_signaux + flags signal_*, scores, valuation, has_active/official_listing) + 10 index. `add_default_sort_index_to_vendeur_potentiels` (`2026_06_01_000003`) : index composite `(nb_signaux, siren)` pour le tri par défaut (backward scan, pas de filesort). Reconstruite par `vendeur:rebuild-potentiels` (cron 00h45) via INSERT…SELECT + swap atomique. Migrations idempotentes (gardes `information_schema`) + `down()`. Voir OPTIMISATION.md §10/§11. Total migrations : ~56.
>
> 2026-06-01 (OPT-R2) — `add_date_index_to_bodacc_announcements` (`2026_06_01_000004`) : index simple `bodacc_announcements_date_index (date)`. Optimise la page Analytics (`AnalyticsRepository::getTimelineData`, agrégation BODACC par mois sur fenêtre 6/12/24, exécutée hors cache à chaque requête). Avant : aucun index sur `date` → full scan ~285k lignes + temporary + filesort (~780 ms). Après : range scan index-only (`Using index`) sur la seule fenêtre (~54k lignes pour 6 mois) → 780 ms → 47 ms. Idempotente (garde `information_schema.statistics`) + `down()`. Voir OPTIMISATION.md §17.
>
> 2026-06-01 — `add_vue_ensemble_covering_indexes_to_bodacc_scan` : 3 index couvrants menés par `type_annonce` — `(type_annonce, cession_type)`, `(type_annonce, sous_type, siren)`, `(type_annonce, prix_cession)`. Optimisent la page Vue d'ensemble Module Cessions year=0 (agrégations sans `scan_year` → full scan évité, scan index-only). Page cold ~74 s → ~12 s. L'index mono-colonne `(type_annonce)` est conservé. Idempotente (gardes `information_schema`). Voir OPTIMISATION.md §13.
>
> Dernière mise à jour : 2026-05-26 (v3) — `add_enrichment_fields_to_ma_news` : +3 colonnes Phase B sur `ma_news` (`secteur VARCHAR(100) NULL`, `is_pme BOOLEAN NULL`, `pays_acheteur VARCHAR(50) NULL`). Alimentées par `ExtractMaEntitiesRequest` (prompt étendu, max_tokens 1024→1300). Articles existants = NULL (pas de re-traitement). Total migrations : ~54.
>
> 2026-05-26 (v2) — `ma_news` ajouté dans la ligne Mai 2026 : table presse M&A (source, external_id, is_relevant, claude_processed, siren, type_operation, montant_euros, acheteur, cible, ville). UNIQUE sur (source, external_id). Total migrations : ~53.
