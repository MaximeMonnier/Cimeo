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
| Août 2026 | `2026_08_13_000001_add_ville_to_vendeur_potentiels` — colonne `ville VARCHAR(255) NULL` sur `vendeur_potentiels` (après `code_postal`). ⚠️ **Sans index, volontairement** : le tri par ville place la garde « valeurs manquantes en fin » en tête du `ORDER BY`, ce qui rend tout index inutilisable (`EXPLAIN` : `key=NULL`, `Using filesort` — vérifié sur `raison_sociale`, cf. `PATTERNS.md` §6 Technique 6). Alimentée par `vendeur:rebuild-potentiels` (`MAX(NULLIF(c.city, ''))`), préservée au swap atomique via `CREATE TABLE … LIKE` |
| Août 2026 | `2026_08_20_000001_widen_companies_source_enum` — `companies.source` passe de `enum('bodacc','manual')` à 4 valeurs (+ `bodacc_sync`, `bodacc_sync_cession`), **ajoutées EN FIN** pour que les index internes des deux valeurs existantes ne bougent pas. Reprend les 182 267 lignes à `''` en `bodacc_sync`. ⚠️ Ces lignes portaient la **valeur d'erreur** de l'ENUM : `bodacc:sync-vendeurs` écrivait des valeurs non déclarées via `INSERT IGNORE`, ce qui dégrade le mode strict en avertissement. Toute comparaison à un littéral hors énumération les matchait (`source='xxxxx'` = `source='bodacc_sync_cession'`) — cf. `CLAUDE.md` racine §8.5. Aller-retour vérifié en réel : `up` 2 s, `down` 10 s vers l'état exact d'avant. ⚠️ Le `down()` réécrit `''`, ce qui **exige un `sql_mode` non strict** le temps de l'`UPDATE` — sans cette parenthèse le rollback lèverait, puis l'`ALTER` tronquerait en silence |
| Août 2026 | **Module « Entreprises actives »** — `2026_08_14_000001_create_sirene_entreprises_table` (table de référence `sirene_entreprises` + table de staging `sirene_sieges`) et `2026_08_14_000003_create_sirene_unites_stage_table` (staging des unités légales). ⚠️ **Nommage calé sur la SOURCE (`sirene_…`), pas sur le nom du module** : renommer le module ne doit pas toucher la base. Index de `sirene_entreprises` : `(date_creation, siren)` pour le tri par défaut, `(departement, famille)` et `(famille, departement)` pour les filtres (les deux sens, car les deux filtres sont indépendamment optionnels), `code_naf`, `effectif_approx`. ⚠️ **Aucun index sur `raison_sociale`** : il coûterait plusieurs centaines de Mo sur 4,3 M de lignes pour un tri déclenché au clic (cf. `PATTERNS.md` §6 Technique 6). ⚠️ **Le tie-break du tri porte sur `id` (la clé primaire) et suit le sens du tri principal.** InnoDB glisse la PK dans chaque index secondaire, `siren` n'y est pas : départager sur `siren` annule l'index (`type=ALL`, 4 270 244 lignes, 2 793 ms) là où `id` donne un `Backward index scan` sur 25 lignes (1 ms). Cf. `PATTERNS.md` §6 Techniques 7 et 8. **Migration `2026_08_14_000004` (OPT-EA1)** : `(date_creation, siren)` → `(date_creation)` (`siren` y est devenu inutile) + `(raison_sociale)`, `(famille)`, `(categorie_entreprise, date_creation)` — 52 s de construction, ~280 Mo, tris de 4,5–6,2 s → 1–2 ms. ⚠️ Index `(effectif_approx, date_creation)` **testé puis rejeté** : l'optimiseur garde l'index de date, il ne sert qu'avec un `FORCE INDEX` — ne pas le recréer. Les deux tables de staging sont purgeables après import |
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

**Ordre des colonnes d'un index couvrant — se calquer sur la requête.** Exemple de référence,
`2026_08_14_000002_add_birth_date_index_to_company_officers` : `(company_id, birth_date, is_active)`
sert `EXISTS (… company_id = ? AND is_active = 1 AND birth_date BETWEEN … )`. L'ordre suit
**corrélation → intervalle → égalité résiduelle**, cette dernière étant lue dans l'index donc sans
retour à la ligne. Sans l'index, MySQL passait par `(company_id, role_type)` puis faisait un
**lookup PK par ligne** (`PATTERNS.md` §6 Technique 5). Mesuré : **313 ms → 116 ms**, `EXPLAIN`
passant de `Using where` à `Using where; Using index`.
⚠️ La variante `(company_id, is_active, birth_date)` a été testée : **937 ms** — abandonnée.

⚠️ **Ne pas indexer une colonne dont le tri porte une garde « valeurs manquantes en fin »** —
`vendeur_potentiels.ville` est volontairement **sans index** : l'expression de tête dans `ORDER BY`
rend l'index mort-né (`PATTERNS.md` §6 Technique 6, vérifié puis index supprimé).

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

## `saved_searches` — recherches enregistrées de la carte d'accueil (août 2026)

Migration `2026_08_14_000101`. Une ligne = un jeu de filtres nommé, rejouable en un clic
depuis la barre de filtres de `/`.

| Colonne | Type | Rôle |
|---------|------|------|
| `session_id` | `string(64)` | Cookie visiteur `ma_visitor_id` — même mécanique que `favorites` |
| `name` | `string(60)` | Nom saisi (aligné sur `SavedSearchRequest` : `max:60`) |
| `query` | `text` | **Query string**, jamais une URL |

⚠️ **On stocke la query string, pas une URL.** Une URL fournie par le client puis re-naviguée
est un open-redirect (`https://ailleurs`, `javascript:`) ; la page est toujours reconstruite
côté front en `route('home') + '?' + query`. La colonne ne peut décrire qu'un état de la page
d'accueil, jamais une destination.

⚠️ **Aucune contrainte de forme sur `query`, délibérément.** Les valeurs sont revalidées au
REJEU par `CarteController` (whitelists `LAYERS` / `TABLE_PER_PAGE_OPTIONS` / `SORTABLE`,
bornes `positiveIntOrNull()` / `ageBoundOrNull()`). Recopier ces règles dans la migration ou
le FormRequest créerait une deuxième source de vérité qui divergerait au prochain filtre.

⚠️ **UN seul index : l'unique `(session_id, name)`.** Il assure l'unicité (ré-enregistrer sous
le même nom écrase au lieu d'empiler des homonymes) **et** sert la requête de la page
(`WHERE session_id = ? ORDER BY name`) — vérifié à l'`EXPLAIN` sur 8 000 lignes :
`key=saved_searches_session_id_name_unique`, `rows=20`, `Extra` vide (l'index fournit aussi
l'ordre, donc pas de filesort). Un index `(session_id)` seul a existé puis a été **retiré** :
préfixe gauche du composite, donc redondant, il n'alourdissait que les écritures
(`PATTERNS.md` §6 Technique 5). Ne pas le réintroduire.

⚠️ **Mesurer un index sur une table quasi vide ne prouve rien** : à 50 lignes, `EXPLAIN`
renvoyait `key=NULL` + `Using filesort` — l'optimiseur ignore tout index à ce volume. Le test
n'est probant qu'à quelques milliers de lignes.

⚠️ `session_id` est à remplacer par `user_id` quand l'auth multi-utilisateurs arrivera
(ADR-002) — la colonne se remplace, la table reste.

---

## Refonte NAF (août 2026) — 2 migrations, et une note de déploiement qui compte

| Migration | Ce qu'elle fait | Coût mesuré |
|---|---|---|
| `2026_08_17_000001_canonicalize_naf_code_format` | Format canonique **pointé** (`47.11Z`) sur `companies`, `bodacc_scan`, `vendeur_potentiels` — ~28 500 lignes | **47 s** · `down()` 19 s |
| `2026_08_17_000002_migrate_famille_labels_to_slugs` | `famille` : libellé → slug sur `vendeur_potentiels` (223 k) et `sirene_entreprises` (4,3 M) | **~5 min** |

⚠️ **La seconde RETIRE les 3 index de `sirene_entreprises.famille`, convertit, puis les recrée.**
Sans ce retrait la migration dure **2 h 23** : chaque ligne réécrite réindexe trois fois. Mesuré sur
50 000 lignes : **99,3 s avec les index, 1,87 s sans** (×53), plus **53 s** de reconstruction.

⚠️ **La restauration lit `INDEXES_SIRENE`, jamais l'état relevé avant le DROP.** Un `finally` ne
protège pas d'un SIGKILL : les index restaient absents, et rejouer la migration — ne trouvant rien à
dropper — n'en recréait aucun. **Les deux migrations sont désormais rejouables** : `up()` crée sa
table de backup **si absente** (`INSERT IGNORE` sur la PK, pour ne pas perdre les ids déjà relevés,
sans quoi le `down()` cesserait de restaurer les lignes déjà réécrites), pose son index `code_naf`
sous garde de présence, et `restaurerIndex()` recrée tout index déclaré et manquant puis **échoue si
l'un manque encore**.

⚠️ **`deploy.sh` migre SITE FERMÉ depuis août 2026** — nginx et le scheduler ne démarrent qu'après
`migrate --force` + `config:cache` (étape 7b). Avant ce correctif, nginx redémarrait **avant** les
migrations : le nouveau code interrogeait `vendeur_potentiels.is_patrimonial`, colonne créée par
`2026_08_17_000003`, et renvoyait des **500 sur tout le Module Vendeur et la carte d'accueil**
pendant les ~6 min de conversion. Ce n'était pas la lenteur d'index le problème, c'était le schéma.

ℹ️ Migrer **dans un creux, site ouvert**, resterait possible pour `000001` et `000002` seules : le
code accepte les deux formats (le `CASE WHEN` émet les préfixes pointés ET non pointés,
`resolveFamille()` accepte slugs ET libellés). `000003` n'a pas cette propriété — le code lit sa
colonne sans garde.

📖 Procédure de déploiement complète (reclassement, scores, caches, retour arrière) :
[`DEPLOY.md`](../../DEPLOY.md) § « Déploiement avec changement de classement NAF ».

⚠️ `sirene_unites_stage` est **volontairement hors périmètre** : tronquée à chaque import, la migrer
coûtait plusieurs minutes pour couvrir le seul cas d'un import à cheval sur le déploiement.

⚠️ La table `naf_format_migration_backup` (~28 500 ids) **persiste après `up()`** — c'est elle qui
rend le `down()` exact. Ne pas la supprimer tant qu'un retour arrière reste envisageable.

---

## Ce que Claude NE doit PAS faire ici

- Modifier une migration déjà exécutée — toujours créer une nouvelle migration
- Ajouter un index `(session_id)` sur `saved_searches` — redondant avec l'unique
  `(session_id, name)`, mesuré et retiré
- Créer une colonne `opportunity_score` sur `companies` — c'est une relation (table séparée)
- Oublier `->whereNull('deleted_at')` dans les requêtes `DB::table()` après ajout soft-delete
- Créer une migration sans `down()` implémenté
- Réécrire une colonne indexée sur une grande table sans retirer ses index d'abord — mesuré ×53
  sur `sirene_entreprises.famille` (2 h 23 → 5 min)
- Indexer seule une colonne-drapeau qui va servir de `WHERE` **devant un tri existant** — c'est
  l'index COMPOSITE `(drapeau, colonnes_du_tri)` qu'il faut, drapeau **en tête**. Cas
  `2026_08_17_000003` : `(is_patrimonial, nb_signaux, siren)` conserve le `Backward index scan` du
  tri par défaut de la page Vendeurs (2 ms) ; un index sur `is_patrimonial` seul l'aurait fait
  retomber en filesort. Toujours `EXPLAIN` avant (`PATTERNS.md` §6, Techniques 6 à 8)

---

> Historique des modifications : voir `git log`.

> Dernière mise à jour : 2026-08-20
