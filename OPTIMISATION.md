# OPTIMISATION.md — Plan d'optimisation des temps de chargement

> Objectif : éliminer les pages lentes au premier chargement, alors que le volume de données
> ne cesse de croître (companies 230k, bodacc_scan 1,12M, vendeur_scores 178k…).
>
> Ce document est un **backlog exécutable** : un agent prend une tâche (§7) et l'implémente via sa fiche.
> Il décrit le **mode d'emploi** (§0), **la méthode** (§2), **les deux stratégies de fond** (réchauffage
> de cache et précalcul, §3), des **templates copiables** (§5), le **backlog priorisé** (§7) et une
> **fiche d'exécution par tâche** (§10+).

---

## 0. Mode d'emploi — exécuter ce backlog

> Ce fichier n'est pas qu'une note : c'est une **file de tâches exécutables**. Un agent prend une tâche
> du backlog (§7) et l'implémente de bout en bout en suivant sa **fiche d'exécution** (§10+).

### Lancer une tâche
- **Via skill (recommandé)** : `/optimiser-page <page>` — le skill lit la fiche correspondante ci-dessous
  et la déroule (mesurer → indexer → sortir le calcul de la requête HTTP → vérifier → documenter).
- **Via agent libre** : « implémente la tâche `OPT-X` de OPTIMISATION.md » — l'agent suit la fiche liée.

### Deux types de tâches
- 🔬 **mesuré** : l'analyse est faite, la fiche contient le **plan d'implémentation prêt**. L'agent va
  directement à l'implémentation (il peut re-mesurer 1× pour confirmer le point de départ).
- ⬜ **à faire** : pas encore mesuré. L'agent **commence par l'étape 1** (profilage SQL, §2) avant A/B.

### Règles non négociables (la façon de dev du projet)
Tout agent qui exécute une tâche DOIT :
1. Respecter `PATTERNS.md` (Repository, ApiResponds, connecteurs Saloon, props Inertia, agrégation SQL §6).
2. Tout changement de schéma = **migration à gardes d'existence** (`information_schema`) + `down()`.
   Modèle : `2026_06_01_000001_add_vue_ensemble_covering_indexes_to_bodacc_scan.php`. **Jamais** d'index
   créé uniquement en base sans migration. Composite `(col, x)` → supprimer le mono-colonne redondant si sûr.
3. Nouvelle commande batch : `set_time_limit(0)`, `chunk(200)`, `DB::reconnect()`, try/catch par item.
   Cron planifié dans `bootstrap/app.php` (`->timezone('Europe/Paris')->withoutOverlapping()->runInBackground()`),
   **chaîné après** les crons d'enrichissement qui alimentent les données.
4. Caches lourds : driver `file` pour les gros blobs (> 64 Mo dépasse `max_allowed_packet`) ; clé via
   `CacheKeys` ou clé dynamique documentée ; suffixe `vN` si la structure change ; TTL ≥ 2× l'intervalle
   de réchauffage en Stratégie A.
5. **Mesurer cold + warm** avant/après et **confirmer l'identité des résultats** vs l'implémentation
   précédente — une optimisation ne change jamais les valeurs affichées.

### En fin de tâche (obligatoire)
- Cocher la **Definition of Done** (§8).
- Passer la ligne du backlog (§7) en ✅ + lien vers la fiche.
- Ajouter une ligne au **Journal** (§9) : avant / après / technique / migration.
- Mettre à jour les `CLAUDE.md` impactés (ou lancer `/update-claude-docs`).
- Supprimer les fichiers temporaires de profilage (hôte **et** conteneur).

---

## 1. Le problème, en une phrase

Nos pages de stats agrègent à la volée des tables de plusieurs centaines de milliers à
plusieurs millions de lignes. Le résultat est mis en cache, **mais le calcul du cache lui-même
est si lent qu'il s'exécute à l'intérieur de la requête HTTP de l'utilisateur** — qui subit donc
l'attente (voire un timeout). Le cache ne masque la lenteur que pour les visiteurs *suivants*,
jamais pour celui qui tombe sur un cache expiré.

**Principe directeur : aucune agrégation lourde ne doit jamais s'exécuter pendant une requête HTTP.**
Soit elle est assez rapide pour être négligeable (< ~300 ms), soit elle est calculée **hors requête**
(CLI / cron) et la requête HTTP ne fait que **lire** un résultat déjà prêt.

---

## 2. La méthode — 4 étapes, dans cet ordre

> Ne jamais sauter l'étape 1. On a perdu du temps par le passé en « optimisant » des requêtes
> déjà rapides. **Mesurer d'abord, optimiser le vrai coupable ensuite.**

### Étape 1 — MESURER (obligatoire)
Chronométrer **chaque requête individuellement**, pas la page globale. Outils :

```bash
# Profilage SQL natif (le plus fiable — donne le temps réel par requête)
docker-compose exec -T db sh -c 'mysql -uroot -proot laravel -t' <<'SQL'
SET profiling = 1;
-- coller ici les requêtes de la page, une par une
SHOW PROFILES;
SQL
```

Ou côté PHP, chronométrer la méthode du Repository/Service :
```php
$t = microtime(true);
$data = $repository->getHeavyStuff();
logger()->info('getHeavyStuff', ['ms' => (microtime(true) - $t) * 1000]);
```

Sortie attendue : un tableau « requête → ms » qui isole **le** goulot (souvent une seule requête
représente 95 % du temps).

### Étape 2 — INDEXER (gain immédiat, faible coût)
Avant tout précalcul, vérifier que la requête coupable utilise les bons index :

```sql
EXPLAIN <la requête lente>;
```

Pièges les plus fréquents sur ce projet (voir §6) :
- `COUNT(DISTINCT siren) WHERE col …` sans index **couvrant** `(col, siren)` → lookup PK aléatoire par ligne.
- `ORDER BY` sur une colonne non indexée → filesort sur des centaines de milliers de lignes.
- `whereExists` corrélé → sous-requête par ligne. Remplacer par `LEFT JOIN … IS NULL`.

Un index couvrant bien choisi transforme souvent une requête de plusieurs minutes en quelques
secondes (cas `/admin` : 263 s → 2,1 s). **Tester l'hypothèse en créant l'index et en re-mesurant**
avant de conclure.

### Étape 3 — SORTIR LE CALCUL DE LA REQUÊTE HTTP
Si, même bien indexée, l'agrégation reste > ~1 s, elle ne doit plus s'exécuter en ligne.
Deux stratégies, détaillées en §3 :
- **A. Réchauffage de cache** (simple, rapide à mettre en place) — pour les pages déjà cachées.
- **B. Table de stats précalculées** (plus robuste, scalable) — pour les pages très lourdes ou
  consultées en continu.

### Étape 4 — VÉRIFIER
Re-mesurer cold + warm après changement, et le noter dans ce fichier (section « Journal »).
Cible : **premier chargement < 300 ms** côté utilisateur.

---

## 3. Les deux stratégies

### Stratégie A — Réchauffage de cache (cache warming)

Le cache existe déjà ; on s'assure simplement qu'il est **toujours peuplé** par un job de fond,
pour que l'utilisateur ne tombe jamais sur un cache vide.

**Quand l'utiliser :** page déjà derrière `Cache::remember`, calcul < ~30 s (tient en CLI sans souci),
fraîcheur « quelques minutes » acceptable. C'est le cas de `/admin`, `Dashboard`, `Analytics`.

**Recette :**
1. Allonger le TTL du cache pour qu'il **ne puisse pas expirer entre deux réchauffages**
   (TTL ≥ 2 × intervalle du cron). Sinon le cold path réapparaît.
2. Une commande Artisan `*:warm` qui force le recalcul et réécrit le cache.
3. La planifier dans `bootstrap/app.php`.

> ⚠️ Le `Cache::remember` ne se recalcule QUE sur expiration. Pour réécrire de force, la commande
> doit `Cache::forget()` puis rappeler la méthode (ou utiliser `Cache::put` directement). Voir template §5.1.

### Stratégie B — Table de stats précalculées (« materialized stats »)

On calcule les compteurs/agrégats **une fois** (après les crons d'enrichissement qui modifient les
données), on les écrit dans une petite table dédiée (`dashboard_stats`, `coverage_stats`…), et la
page fait un simple `SELECT` sur cette table (quelques lignes → < 10 ms, toujours).

**Quand l'utiliser :**
- L'agrégation reste lourde même bien indexée (plusieurs secondes).
- Les données sous-jacentes ne changent que via les crons (1×/jour) — inutile de recalculer plus souvent.
- La page est consultée fréquemment / par plusieurs utilisateurs.
- On veut des données historisées (ex. évolution du nb d'opportunités dans le temps → graphe gratuit).

**Recette :**
1. Migration : table `xxx_stats` (clé = nom de métrique ou date, valeur = compteur/JSON).
   Le projet a déjà `data_coverage_stats` — réutiliser ou s'en inspirer.
2. Une commande `stats:rebuild` qui calcule tout et `upsert` dans la table.
3. La chaîner **après** les crons d'enrichissement concernés (ex. après `scoring:calculate`).
4. Le Repository de la page lit la table de stats au lieu d'agréger.

> Avantage décisif à grande échelle : le temps de lecture devient **indépendant du volume**.
> Que `bodacc_scan` fasse 1M ou 10M de lignes, lire une ligne de `coverage_stats` reste instantané.

### Comment choisir

| Critère | A — Warming | B — Table de stats |
|---|---|---|
| Effort de mise en place | Faible | Moyen (migration + commande + refacto repo) |
| Données changent toutes les… | minutes | jour (crons) |
| Calcul, même indexé | < 30 s | n'importe quel temps |
| Indépendant du volume futur | Non (recalcule tout) | **Oui** |
| Historisation possible | Non | Oui |

Règle simple : **commencer par A** (gain immédiat). Passer à **B** dès que le calcul dépasse ~30 s
ou que la page est critique / très consultée.

---

## 4. Cas de référence déjà traité — `/admin`

Sert de modèle pour toutes les autres pages.

- **Mesure** : `fetchBodaccScanAggregates` = ~700 s (le reste négligeable).
- **Cause** : `COUNT(DISTINCT siren) WHERE capital_social/nom_dirigeant IS NOT NULL` sans index
  couvrant `siren` → lookup PK aléatoire sur ~750k–895k lignes.
- **Fix index** (migration `2026_05_29_000001_add_covering_siren_indexes_to_bodacc_scan`) :
  index couvrants `(capital_social, siren)`, `(nom_dirigeant, siren)`, `(inpi_enriched_at, siren)`,
  suppression des mono-colonne redondants → **701 s → 8,3 s**.
- **Reste à faire (Stratégie A)** : `getStatus()` cold ≈ 13 s. Ajouter `admin:warm-status` + TTL 600 s
  pour ramener le premier chargement à ~13 ms. ⬅️ **prochaine action**

---

## 5. Templates copiables

### 5.1 Commande de réchauffage (Stratégie A)

`app/Console/Commands/WarmAdminStatusCommand.php` :
```php
<?php

namespace App\Console\Commands;

use App\Services\AdminStatusService;
use App\Support\CacheKeys;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class WarmAdminStatusCommand extends Command
{
    protected $signature   = 'admin:warm-status';
    protected $description = 'Recalcule et met en cache les stats /admin (hors requête HTTP)';

    public function handle(AdminStatusService $service): int
    {
        set_time_limit(0); // calcul long autorisé en CLI
        Cache::forget(CacheKeys::ADMIN_STATUS_AGGREGATES); // force le recalcul des agrégats
        $t = microtime(true);
        $service->getStatus(); // repeuple le cache via Cache::remember interne
        $this->info(sprintf('admin:warm-status OK en %.1f s', microtime(true) - $t));
        return self::SUCCESS;
    }
}
```

> Prérequis : porter le TTL `ADMIN_STATUS_AGGREGATES` de 300 s à **600 s** (`AdminStatusService`)
> pour qu'il ne puisse pas expirer entre deux réchauffages de 4 min.

Planification dans `bootstrap/app.php` (même style que l'existant) :
```php
// ========================
// RÉCHAUFFAGE CACHE /admin — toutes les 4 min
// ========================
$schedule->command('admin:warm-status')
    ->everyFourMinutes()
    ->timezone('Europe/Paris')
    ->withoutOverlapping()
    ->runInBackground()
    ->onFailure(fn() => \Log::error('🔴 admin:warm-status FAILED at ' . now()));
```

### 5.2 Table de stats précalculées (Stratégie B)

Migration :
```php
Schema::create('dashboard_stats', function (Blueprint $table) {
    $table->id();
    $table->string('metric_key')->unique(); // ex. 'reprise.scored_count'
    $table->json('value');                   // scalaire ou structure
    $table->timestamp('computed_at');
    $table->timestamps();
});
```

Commande `stats:rebuild` (chaînée après les crons d'enrichissement) :
```php
public function handle(): int
{
    set_time_limit(0);
    $stats = [
        'reprise.scored_count' => DB::table('opportunity_scores')->count(),
        // … toutes les agrégations lourdes, calculées UNE fois ici …
    ];
    foreach ($stats as $key => $value) {
        DB::table('dashboard_stats')->updateOrInsert(
            ['metric_key' => $key],
            ['value' => json_encode($value), 'computed_at' => now(), 'updated_at' => now()]
        );
    }
    return self::SUCCESS;
}
```

Le Repository de la page lit la table :
```php
$row = DB::table('dashboard_stats')->where('metric_key', 'reprise.scored_count')->value('value');
return json_decode($row, true);
```

---

## 6. Règles & pièges SQL spécifiques à ce projet

- **`COUNT(DISTINCT siren) WHERE col …` exige un index couvrant `(col, siren)`.** Sans `siren` dans
  l'index → lookup PK aléatoire par ligne matchée. Catastrophique sur `bodacc_scan` (1,12M lignes).
- **`COUNT(DISTINCT siren)` sans WHERE** est OK : loose index scan index-only (~1,4 s).
- **`whereExists` corrélé → `LEFT JOIN (SELECT DISTINCT …) … IS NULL`** (déjà appliqué dans `VendeurRepository`).
- **`ORDER BY col` non indexé sur grosse table → filesort.** Soit indexer, soit trier en PHP après un
  `LIMIT` par source (pattern `EntreprisesController` Module Cessions).
- **`JSON_EXTRACT` dans un `WHERE`/`GROUP BY` → non indexable, full scan.** Extraire la donnée dans une
  colonne dédiée lors de l'enrichissement (cf. `bodacc:backfill-fields`).
- **Driver de cache `file` obligatoire** pour les gros blobs sérialisés (acquéreurs, vendeurs) — un blob
  > 64 Mo dépasse `max_allowed_packet` MySQL si cache `database`. Voir `VendeurRepository`.
- **Toujours `Cache::remember` avec une clé via `CacheKeys`** ; incrémenter un suffixe `vN` si la
  structure du tableau caché change (évite un crash de destructuration sur cache périmé).

---

## 7. Backlog exécutable

> File de tâches. Statuts : ⬜ à faire (non mesuré) · 🔬 mesuré (plan prêt dans la fiche) · ✅ traité.
> **Exécuter** : `/optimiser-page <page>` ou « implémente `OPT-X` ». Détail = fiche liée (§10+).

### À faire / mesuré — par ordre d'exécution recommandé

| ID | Prio | Page / Endpoint | Cible (fichiers clés) | Stratégie | Statut | Fiche |
|----|------|-----------------|-----------------------|-----------|--------|-------|
| **OPT-V1** | 🔴 | Module Vendeur — `Vendeurs` | `VendeurController::vendeurs` + `VendeurRepository::getVendeursPotentiels` | **B** — table `vendeur_potentiels` | 🔬 | §10 |
| **OPT-V2** | 🔴 | Module Vendeur — `Analyse` | `VendeurController::analyse` + `getAnalyseAggregates`/`getVendeurGeographicData`/`getSignauxMensuel` | **B** — *même table* qu'OPT-V1 | 🔬 | §11 |
| **OPT-A1** | 🔴 | `/admin` — cold résiduel | `AdminStatusService::getStatus` | A — warm + TTL 600 s | 🔬 | §4 |
| **OPT-R1** | 🔴 | `Dashboard` (`/`) | `DashboardController` + `CompanyRepository` | A puis B si > 30 s | ⬜ | — |
| **OPT-R2** | 🔴 | `Analytics` | `AnalyticsController` + `AnalyticsRepository` | A/B | ⬜ | — |
| **OPT-V3** | 🟠 | Module Vendeur — `Dashboard` | `VendeurController::page` + `getStats`/`getTopVendeurs` | A (cache file existant) | ⬜ | — |
| **OPT-V4** | 🟠 | Module Vendeur — `Acquereurs` | `VendeurRepository::getAcquereurs` | A | ⬜ | — |
| **OPT-C2** | 🟡 | Module Cessions — `Synthese` / `Comparaison` | `SyntheseController` / `ComparaisonController` | A/B | ⬜ | — |

> ⚡ **OPT-V1 + OPT-V2 se traitent ENSEMBLE** : une seule table `vendeur_potentiels` débloque les deux pages.
> Faire OPT-V1 d'abord (crée la table), puis OPT-V2 (réécrit la page Analyse pour lire la table).

### ✅ Terminé

| ID | Page | Gain | Trace |
|----|------|------|-------|
| OPT-A0 | `/admin` — agrégats `bodacc_scan` | 701 s → 8,3 s | Journal §9 · migration `2026_05_29_000001` |
| OPT-VA | Module Vendeur — `Annonces` (BODACC) | ~10 s/req → 9 ms warm | Fiche §12 |
| OPT-CV | Module Cessions — `Vue d'ensemble` | ~74 s → ~12 s cold | Fiche §13 · migration `2026_06_01_000001` |
| OPT-C1 | Module Cessions — `AnalyseSectorielle` | ~97 s cold → ~2–37 ms warm | Fiche §14 · cmd `cessions:warm-analyse` (cron 11:45) |

---

## 8. Definition of Done (à cocher pour CHAQUE tâche avant ✅)

- [ ] **Étape 1** — chaque requête de la page profilée (cold + warm), goulot réel identifié
- [ ] **Étape 2** — `EXPLAIN` du goulot ; index couvrant ajouté **via migration à gardes** si pertinent ; re-mesuré pour confirmer le gain
- [ ] **Étape 3** — si calcul résiduel > ~1 s, sorti de la requête HTTP :
  - A : commande `*:warm` (`Cache::forget` + recalcul) + TTL ≥ 2× intervalle + cron `bootstrap/app.php`
  - B : migration table `*_stats` + commande `*:rebuild` chaînée après les crons d'enrichissement + refacto repo (lecture de la table)
- [ ] **Identité des résultats vérifiée** vs l'avant (mêmes valeurs / mêmes lignes / même tri par défaut)
- [ ] Cold + warm re-mesurés ; cible **premier chargement < 300 ms** (sinon justifier le résiduel dans la fiche)
- [ ] `PATTERNS.md` respecté (Repository / ApiResponds / connecteurs Saloon / agrégation SQL §6)
- [ ] **Doc** : `CLAUDE.md` impactés à jour + **ligne ajoutée au Journal §9** + ligne backlog §7 passée en ✅
- [ ] Fichiers temporaires de profilage supprimés (hôte **et** conteneur `laravel-inertia-app` / `-db`)

---

## 9. Journal des optimisations

| Date | Page | Avant | Après | Technique |
|------|------|-------|-------|-----------|
| 2026-05-29 | `/admin` — `fetchBodaccScanAggregates` | 701 s | 8,3 s | Index couvrants `(col, siren)` (migration `2026_05_29_000001`) |
| 2026-05-29 | `/admin` — `getStatus()` global | >700 s (timeout, jamais caché) | 13,3 s cold / 13 ms warm | + cache désormais peuplable |
| 2026-05-29 | Module Vendeur — `Annonces` (vue BODACC) | ~10 s **à chaque requête** (non caché) | ~3 s cold / **9 ms warm** | Cache du jeu de base (486 lignes) + filtres/pagination PHP |
| 2026-06-01 | Module Cessions — `Vue d'ensemble` (year=0) | ~74 s cold (buildVueEnsembleData 43 s + computeStats 32 s) | **~12 s cold / ~3 ms warm** | 3 index couvrants menés par `type_annonce` (migration `2026_06_01_000001`) — voir §13 |
| 2026-06-01 | Module Cessions — `AnalyseSectorielle` (year=0) | **~97 s cold** (getSecteurs 35 s + getAgeDirigeants 20 s + getCarte 14 s + getNafCodes 13 s + getAgeDistribution 9 s + getMensuel 6 s) | **~2–37 ms warm** | Stratégie A — cache des 6 panels centralisé dans `CessionsRepository::getAnalyseData()`, commande `cessions:warm-analyse` (cron 11:45) + TTL 26 h, bump cache v6→v7 — voir §14 |

---

> Référence transverse : `PATTERNS.md` §6 (agrégation SQL en une passe). Ce fichier en est le
> prolongement opérationnel : §6 dit *comment écrire la requête*, OPTIMISATION.md dit *où l'exécuter*
> (jamais dans la requête HTTP quand elle est lourde).

---

## 10. Fiche `OPT-V1` — Module Vendeur, page `Vendeurs`

> Mesuré le 2026-05-29 (skill `optimiser-page`). **Non implémenté** — stratégie consignée ici pour
> traitement ultérieur, en même temps que les autres chantiers OPTIMISATION.

### Mesures (étape 1)

Profilage des 3 appels de `VendeurController::vendeurs()`, cache vidé puis rejoué :

| Appel repo | COLD (cache vide) | WARM (cache chaud) | Cache actuel |
|------------|-------------------|--------------------|--------------|
| `getVendeursPotentiels` (vue par défaut) | **33 200 ms** | **1 568 ms** | file, TTL 1800 s |
| `getDistinctFamilles` | **13 200 ms** | 3 ms | TTL 3600 s |
| `getDistinctDepartements` | **13 400 ms** | 1 ms | TTL 3600 s |
| `listing_count` | 9 ms | — | TTL 1800 s |

**Total premier chargement à froid : ~60 s.** Cible du skill : < 300 ms.

### Pourquoi c'est lent

`getVendeursPotentiels` met en cache **177 k lignes agrégées** (`buildVendeurAggregation`), puis
**désérialise tout le blob, filtre et trie en PHP à chaque requête** — d'où les 1,5 s même cache chaud
(et les hacks `memory_limit 1024M` + cache `file` car le blob dépasse `max_allowed_packet` 64 Mo).
Le cold path de 33 s revient à chaque expiration (30 min) ou dès qu'un filtre change la clé de cache.
Les vues filtrées (famille/département/recherche) ont chacune leur propre cold path de 33 s.

Cache warming (stratégie A) seul ne suffit pas : il garde la vue *par défaut* chaude mais laisse les
~1,5 s de désérialisation et n'aide pas les combinaisons de filtres (impossibles à toutes préchauffer).

### Stratégie recommandée : B — table précalculée `vendeur_potentiels`

Une table dénormalisée **1 ligne par vendeur potentiel** (même population que `vendeur_scores`,
177 k lignes), reconstruite par les crons et lue par un `SELECT` paginé indexé. Le temps de lecture
devient indépendant du volume → cold ET warm < ~150 ms, et les hacks mémoire/cache file disparaissent.

**Ancrage existant :** la table `vendeur_scores` (177 849 lignes, clé `siren`, reconstruite par le cron
`vendeur:calculate-scores` à 00h30) couvre déjà exactement cette population. La nouvelle table peut être
remplie dans la foulée du même cron.

**Colonnes à matérialiser** (issues de `buildVendeurAggregation` + post-query) : `siren`,
`raison_sociale`, `code_naf`, `famille` (précalculée via `NafService::buildFamilleSQL`), `departement`
(`LEFT(code_postal,2)`), `date_naissance_dirigeant`, `nom_dirigeant`, `fonction_dirigeant`,
`nb_signaux`, `dernier_signal`, `company_id`, `health_status`, `effectifs`, `opportunity_score`,
`opportunity_level`, `vendeur_score`, `vendeur_level`, `vendeur_confidence`, `has_active_listing`,
`types_signaux` (le `GROUP_CONCAT` est figé au rebuild, plus en post-query). `age_dirigeant` peut être
stocké en colonne entière dérivée pour indexer le filtre d'âge (sinon HAVING sur `date_naissance`).

**Index** à poser selon les tris/filtres exposés : `(famille)`, `(departement)`, `(nb_signaux)`,
`(vendeur_score)`, `(opportunity_score)`, `(age_dirigeant)`, `(has_active_listing)` + un index plein
texte/`LIKE` sur `raison_sociale`/`siren` pour la recherche.

**Plan d'implémentation :**
1. Migration : table `vendeur_potentiels` (clé unique `siren`) avec les colonnes + index ci-dessus.
2. Commande `vendeur:rebuild-potentiels` : exécute `buildVendeurAggregation` (toutes familles) +
   les enrichissements post-query (valuation, types_signaux), `upsert` dans la table, `truncate`/replace.
   `set_time_limit(0)`, chunk 200, `DB::reconnect()` — pattern commandes batch du projet.
3. Chaîner le cron **après** `vendeur:calculate-scores` (00h30) dans `bootstrap/app.php`.
4. Réécrire `VendeurRepository::getVendeursPotentiels()` : `SELECT … WHERE … ORDER BY … LIMIT` paginé
   sur `vendeur_potentiels` (filtres famille/département/has_score/search/has_listing/age/nb_signaux en
   SQL). Supprimer le cache file 177 k, le `memory_limit 1024M`, le tri/filtre PHP, le post-query.
5. `getDistinctFamilles` / `getDistinctDepartements` : lire les valeurs distinctes depuis
   `vendeur_potentiels` (colonnes `famille`/`departement` déjà calculées) → < 10 ms, supprime les 13 s.
6. Vérifier cold + warm (cible < 300 ms), confirmer l'identité des résultats vs l'ancienne implémentation
   (mêmes lignes, même tri par défaut nb_signaux DESC), mettre à jour `app/CLAUDE.md` (§9 VendeurRepository)
   et le Journal §9 ci-dessous.

**Gain attendu :** ~60 s → < 150 ms (cold compris), sur la vue par défaut **et** toutes les vues filtrées.

**Terminé quand :** Definition of Done §8 cochée — table créée + cron chaîné + `getVendeursPotentiels`/
`getDistinctFamilles`/`getDistinctDepartements` réécrits, hacks mémoire supprimés, identité des résultats
confirmée, cold + warm < 300 ms, doc + Journal à jour. ⚠️ Enchaîner avec **OPT-V2** (§11) qui réutilise la table.

---

## 11. Fiche `OPT-V2` — Module Vendeur, page `Analyse`

> Mesuré le 2026-05-29 (skill `optimiser-page`). **Non implémenté** — consigné pour traitement ultérieur.
> ⚡ **À traiter en même temps que §10 : la même table `vendeur_potentiels` résout les deux pages.**

### Mesures (étape 1)

Profilage des 6 appels de `VendeurController::analyse()` (vue par défaut, `famille=''`, `months=12`) :

| Appel repo | COLD | WARM | Cache actuel |
|------------|------|------|--------------|
| `getAnalyseAggregates` | **95 800 ms** | 2 ms | v3, TTL 1800 s |
| `getVendeurGeographicData` | **28 300 ms** | 2 ms | v2, TTL 1800 s |
| `getDistinctFamilles` | **17 400 ms** | 7 ms | TTL 3600 s |
| `getSignauxMensuel` | **17 200 ms** | 2 ms | TTL 1800 s |
| `getListingsStats` | 26 ms | 2 ms | TTL 3600 s |
| `maNewsRepository::getStats` | 12 ms | 3 ms | **non caché** |

**Total premier chargement à froid : ~158 s** (2,6 min). Warm ~15 ms (excellent). Le problème est
**uniquement le cold path** : à chaque expiration de cache (30 min) ou changement de famille, l'utilisateur
attend ~2,6 min.

### Décomposition de `getAnalyseAggregates` (96 s → 7 sous-requêtes)

| Sous-requête | Temps | Cause |
|--------------|-------|-------|
| Q1 distribution (`vendeur_scores` seule) | 184 ms | OK |
| **Q2 score_by_famille** | **58 500 ms** | JOIN `bodacc_scan` modif × `vendeur_scores` + `GROUP BY siren, {familleSql}` sur des millions de lignes ; `CASE WHEN` famille non indexable |
| **Q6 signal_types** | **44 600 ms** | `JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.modificationsgenerales'))` sur **toutes** les lignes modif (pas de fenêtre 24 mois) — **non indexable** |
| **Q3 age_dirigeant** | **16 700 ms** | JOIN modif × `vendeur_scores` + `REGEXP` + `STR_TO_DATE` par ligne |
| Q5 total_vendeurs | 2 600 ms | LEFT JOIN exclusion cédants |
| Q4 top_departements | 1 800 ms | JOIN + GROUP BY dept |
| Q7 annonce_officielle | 144 ms | OK (listings = table légère) |

`getVendeurGeographicData` (28 s) et `getSignauxMensuel` (17 s) refont le **même** JOIN
`bodacc_scan` modif × `vendeur_scores` agrégé par SIREN/département/mois.

### Pourquoi un index ne suffit pas

Q2, Q3, Q6 recalculent des **attributs statiques par SIREN** (famille issue de `code_naf`, types de
signaux issus du JSON `bodacc_raw`, âge issu de `date_naissance_dirigeant`) en re-scannant des millions
de lignes `bodacc_scan` à chaque cold. Q6 lit et parse du JSON ligne par ligne → **aucun index possible**.
La seule vraie solution est de **figer ces attributs une fois par jour** dans une table par SIREN.

### Stratégie recommandée : B — réutiliser la table `vendeur_potentiels` du §10

La table `vendeur_potentiels` proposée au §10 (1 ligne/vendeur potentiel, reconstruite après
`vendeur:calculate-scores`) contient **déjà** tous les attributs nécessaires : `famille`, `departement`,
`date_naissance_dirigeant` (ou `age_dirigeant`), `vendeur_score`, `vendeur_level`, `types_signaux`,
`has_active_listing`, `company_id`. La page Analyse devient alors une série de `GROUP BY` triviaux sur
177 k lignes (< 50 ms chacun) :

- **Q2 score_by_famille** → `SELECT famille, AVG(vendeur_score), COUNT(*) FROM vendeur_potentiels GROUP BY famille`
- **Q3 age_dirigeant** → `GROUP BY` tranche d'âge (colonne `age_dirigeant` précalculée)
- **Q4 top_departements** → `GROUP BY departement WHERE vendeur_level='tres_probable'`
- **Q6 signal_types / en_dissolution** → comptage sur la colonne `types_signaux` déjà classifiée (plus aucun JSON_EXTRACT)
- **Q5 total_vendeurs** → `COUNT(*)`
- **Q7 avec_annonce_officielle** → `COUNT WHERE has_active_listing = 1`
- `getVendeurGeographicData` → `GROUP BY departement`
- `getDistinctFamilles` / `getDistinctDepartements` → `SELECT DISTINCT` sur les colonnes précalculées (supprime les 13–17 s)

Le filtre `famille` devient un simple `WHERE famille = ?` → les vues filtrées passent aussi sous la barre.

**Plan :** une fois `vendeur_potentiels` créée (§10), réécrire `getAnalyseAggregates`,
`getVendeurGeographicData`, `getSignauxMensuel`, `getDistinctFamilles`, `getDistinctDepartements` pour
lire cette table. `getSignauxMensuel` (évolution mensuelle) a besoin de la granularité par mois : soit
conserver `dernier_signal`/dates dans une table d'événements légère, soit garder cette seule requête en
cache warming (17 s en cron de fond, acceptable). `maNewsRepository::getStats` (12 ms, non caché) peut
rester tel quel ou recevoir un petit `Cache::remember`.

**Option intermédiaire (si on ne fait pas B tout de suite) : A — cache warming.** Le warm path est déjà
< 15 ms ; une commande `vendeur:warm-analyse` (forget + recalcul de la vue par défaut `famille=''`)
chaînée après `vendeur:calculate-scores` (00h30) + TTL porté à ≥ 26 h éviterait le cold path de 158 s
sur la vue par défaut. Limite : ne couvre pas les vues filtrées par famille (chacune garde son cold de ~158 s).

**Gain attendu (B) :** ~158 s → < 200 ms (cold compris), vue par défaut **et** filtrée par famille.

**Terminé quand :** Definition of Done §8 cochée — 5 méthodes repo réécrites pour lire `vendeur_potentiels`
(créée par OPT-V1), `getSignauxMensuel` traité (table d'événements légère **ou** warming), identité des
résultats confirmée, cold + warm < 300 ms, doc + Journal à jour. **Dépend d'OPT-V1 (§10).**

---

## 12. Fiche `OPT-VA` ✅ Traité — Module Vendeur, page `Annonces` (vue BODACC)

> Mesuré + optimisé le 2026-05-29 (skill `optimiser-page`). **Implémenté** (≠ §10/§11 différés).

### Mesures (étape 1)

`VendeurController::annonces()` vue par défaut `source=bodacc` :

| Appel repo | Avant | Après |
|------------|-------|-------|
| `getAnnonces` (vue bodacc) | **7 457 ms** (5 142 ms au 2e appel) | **3 s cold / 5 ms warm** |
| `getAnnoncesDepartements` | **2 584 ms** | dérivé du même cache (≈ 4 ms) |
| `getDistinctFamilles` | 7 ms warm (déjà caché) | inchangé |

La vue « Annonces légales » (`source=annonces-legales`, table `listings`) était déjà rapide
(`getListings` 523 ms, `getListingsMap*` cachés 1 h) — non touchée.

### Cause

`getAnnonces` **et** `getAnnoncesDepartements` étaient **non cachés** et faisaient chacun
`WHERE ba.content LIKE '%plan de cession%'` — wildcard en tête, **non-indexable**, full scan de
`bodacc_announcements` (1,12M lignes). Donc ~10 s **à chaque requête** (pas seulement à froid).

### Correctif appliqué (stratégie A)

Seules **486 annonces** matchent : le jeu complet tient en mémoire.
- Nouveau privé `buildAnnoncesBaseSet()` : exécute le scan LIKE **une fois**, enrichit (company +
  `vendeur_scores` + `nature` parsée + **`famille` calculée en SQL** au build), `Cache::remember`
  `vendeur.annonces_base.v1` 30 min.
- `getAnnonces()` : lit le cache, applique search/département/famille **en PHP** (sémantique préservée —
  famille comparée par égalité sur la colonne pré-calculée) + pagination `array_slice`. Suppression de
  la requête `COUNT(*)` séparée (compte le tableau).
- `getAnnoncesDepartements()` : dérive les départements distincts du même cache → supprime le 2e scan.

Vérifié : `total=486` et `78` départements identiques à l'avant ; filtres famille/dept/search et
pagination page 2 produisent des sous-ensembles corrects.

### Follow-up durable possible (non fait)

Le cold path reste ~3 s (le scan LIKE au remplissage du cache). Si besoin de le supprimer aussi :
colonne booléenne indexée `is_plan_cession` sur `bodacc_announcements` (posée au scan/backfill BODACC)
→ remplace `content LIKE '%plan de cession%'` par un filtre indexé → cold instantané. Migration +
backfill + maj `BodaccScanner`. Non prioritaire (warm déjà à 5 ms).

---

## 13. Fiche `OPT-CV` ✅ Traité — Module Cessions, page `Vue d'ensemble`

> Mesuré + optimisé le 2026-06-01 (skill `optimiser-page`). **Implémenté** (index couvrants).
> Cas d'école PATTERNS.md §6 Technique 5 (index couvrant mené par la colonne de filtre).

### Mesures (étape 1)

`StatsController::page()` (route `/module-cessions`) calcule 2 blocs cachés : `buildVueEnsembleData($year)`
(cache `module_cessions_vue_ensemble_{year}`, 600 s) **et** `SyntheseController::computeStats($year)`
(cache `module_cessions_synthese_{year}`, 3600 s). Vue par défaut `year=0` (toutes années) :

| Bloc | Avant | Après |
|------|-------|-------|
| `buildVueEnsembleData` | **42 800 ms** | **3 037 ms** |
| `computeStats` | **31 600 ms** | **9 184 ms** |
| **Total page cold** | **~74 s** | **~12 s** (warm ~3 ms) |

### Cause

Pour `year=0`, les deux blocs agrègent **sans filtre `scan_year`**. Or **tous** les index composites de
`bodacc_scan` commencent par `scan_year` → aucun n'est utilisable quand le seul filtre est `type_annonce`.
MySQL faisait donc un **FULL TABLE SCAN** de `bodacc_scan` (1,12M lignes, dont la grosse colonne JSON
`bodacc_raw`) à chaque reconstruction de cache. EXPLAIN : `type=ALL`, aucun index.

Sous-requêtes coupables (profilées) : agrégat `SUM(type_annonce=… AND cession_type=…)` sans WHERE (25 s) ;
`COUNT … WHERE type_annonce='cession_fonds' AND sous_type …` (7 s) ; `COUNT/SUM … prix_cession>0` (6 s) ;
`DISTINCT siren WHERE type_annonce='cession_fonds' AND sous_type …` (8 s).

### Correctif appliqué (étape 2 — index couvrants)

Migration `2026_06_01_000001_add_vue_ensemble_covering_indexes_to_bodacc_scan` — 3 index **menés par
`type_annonce`**, chacun couvrant les colonnes de sa requête → scan index-only (`Using index`), plus de
lecture des lignes JSON :

| Index | Sert | Gain isolé |
|-------|------|-----------|
| `(type_annonce, cession_type)` | agrégat `buildVueEnsembleData` | 25 s → **0,7 s** |
| `(type_annonce, sous_type, siren)` | `COUNT` + `DISTINCT siren` de `computeStats` | index-only |
| `(type_annonce, prix_cession)` | `COUNT/SUM prix_cession` de `computeStats` | index-only |

L'index mono-colonne existant `(type_annonce)` est **conservé** (le plus étroit pour les lookups non
couverts ; surcoût d'écriture d'un index enum négligeable). Résultats identiques (un index ne change pas
les valeurs). Migration idempotente (gardes `information_schema.statistics`) + `down()`.

### Reste possible (non fait)

`computeStats` cold ≈ 9 s : dominé par les **jointures** intersection (`COUNT(DISTINCT c.id)` companies ×
cessions × `company_valuations`) et top-secteurs, désormais bornées. Absorbé par le cache (warm ~ms).
Si un jour insuffisant : passer ce bloc en Stratégie A (warming `cessions:warm-vue-ensemble`) ou B
(table de stats). Non prioritaire.

---

## 14. Fiche `OPT-C1` ✅ Traité (Étape A) — Module Cessions, page `AnalyseSectorielle`

> Mesuré le 2026-05-29, **Étape A implémentée le 2026-06-01** (skill `optimiser-page`).
> Cold ~97 s → warm ~2–37 ms sur la vue par défaut (year=0) + chaque année. Étape B (table de
> stats pour les vues filtrées famille/dépt) **non faite** — voir « Reste possible » en fin de fiche.

### Mesures (étape 1)

`AnalyseSectorielleController::page()` enveloppe 6 méthodes `CessionsRepository` dans un seul
`Cache::remember` (clé `analyse_sectorielle.v6.{md5(filters)}`, TTL 1800 s). Vue par défaut `year=0` :

| Méthode | COLD | WARM |
|---------|------|------|
| **getSecteurs** | **43 700 ms** | cache global |
| getNafCodes (top 30) | 12 645 ms | — |
| getAgeDirigeants | 12 855 ms | — |
| getAgeDistribution | 8 722 ms | — |
| getCarte | 8 546 ms | — |
| getMensuel | 6 771 ms | — |

**Total cold ~93 s**, warm = 1 lecture de cache (~ms). Jumeau structurel d'OPT-V2 : tout caché ensemble →
warm parfait, **seul le cold path est en cause** (expiration 30 min ou changement de filtre année/famille/dépt).

### Cause / pourquoi un index ne suffit pas

`getSecteurs` lance ~6 passes d'agrégation (`clone $base`) sur toutes les lignes `cession_fonds`
(`year=0` = 4 années, ~280k lignes), recalculant le `CASE WHEN` famille (`$familleSql` sur `code_naf`).
Coûts dominants — `$familleSql` et `JSON_EXTRACT(bodacc_raw,'$.fields.acte')` (filtre `type_acte`) —
**non-indexables**. La base scan utilise déjà `bodacc_scan_year_type_idx`. Pas de quick-win in-place
(contrairement à OPT-VA / 486 lignes) : dataset volumineux et multi-dimensionnel → sortir le calcul.

### Correctif appliqué (Étape A — cache warming) — 2026-06-01

1. **Cache + calcul centralisés dans le repository.** La closure inline de `page()` est remplacée par
   `CessionsRepository::getAnalyseData(array $filters): array` (Cache::remember des 6 panels). La clé est
   produite par `analyseCacheKey()` et les filtres normalisés par `normalizeAnalyseFilters()` — **source de
   vérité unique** partagée par le controller et la commande de warm (sinon le md5 divergerait et le warm
   préchaufferait une autre clé). `extractFilters()` du controller délègue à `normalizeAnalyseFilters()`.
2. **Commande `cessions:warm-analyse`** (`WarmAnalyseSectorielleCommand`) : pour chaque jeu standard
   (`year=0` + `2022..2025`), `Cache::forget(analyseCacheKey)` + `getAnalyseData()` (`set_time_limit(0)`).
   Mesuré : **5 jeux en ~94 s** en arrière-plan, sans impact utilisateur.
3. **Cron `bootstrap/app.php` à 11:45** (après `bodacc:scan` 11:00 + enrichissements INPI/NAF du matin),
   `withoutOverlapping(1800)->runInBackground()`. **TTL porté à 26 h** (`ANALYSE_CACHE_TTL = 93600`) → le
   cold path ne réapparaît jamais entre deux warms. **Bump cache `v6` → `v7`** (la valeur cachée passe de
   liste positionnelle à tableau associatif — évite un crash de destructuration sur cache périmé).

**Résultat vérifié :** cold confirmé ~97 s ; warm `getAnalyseData` 2–3 ms (37 ms via `page()` end-to-end,
1ère désérialisation du blob). Clé md5 identique à l'ancienne (seul le préfixe version change) → identité des
données préservée ; props Inertia identiques (7 props, secteurs=14, naf=30). **Vue par défaut + par année
jamais à froid.** Limite assumée : les vues filtrées interactivement (famille/dépt) gardent leur cold ~97 s.

**Étape B — Table de stats (NON faite, optionnel).** Si les vues filtrées doivent aussi être rapides :
table `cessions_analyse_stats` (clé = `year` + dimension), reconstruite par `stats:rebuild` après les crons
cessions ; le repository lit la table. Migration + commande + refacto repo. Non prioritaire (warm déjà à ~ms
sur les vues standards).
