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
- **✅ Résiduel traité (OPT-A1, 2026-06-01, Stratégie A)** : `getStatus()` cold ≈ 9,5 s (les 3 agrégations
  lourdes restantes — companies + bodacc_scan + UNION ALL table counts — s'exécutaient encore dans la
  requête HTTP au premier chargement / expiration de cache). Fix : commande `admin:warm-status`
  (`Cache::forget` + recalcul, ~8,8 s en CLI), TTL agrégats porté de 300 s à **600 s**
  (`AdminStatusService::AGGREGATES_TTL`, ≥ 2× l'intervalle), cron `everyFourMinutes()` dans
  `bootstrap/app.php`. **Premier chargement 9 504 ms → ~10–39 ms** (warm garanti). Fingerprint des valeurs
  affichées identique avant/après (db_stats + coverage des 3 modules). Voir fiche §15.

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
- **Driver de cache `database` (défaut) tant que le blob tient dans `cache.value` (MEDIUMTEXT 16 Mo) et sous
  `max_allowed_packet` (64 Mo).** ⚠️ Ne basculer sur `file` que si un blob dépasse réellement ces limites — et
  seulement en sachant que `file` réintroduit le piège permissions `root`/`www-data` (dette §9 Infra, cron ≠
  web) qui casse tout réchauffage par cron. Cas `getAcquereurs` : blob sérialisé 9,57 Mo → reste en `database`
  (OPT-V4 §19), ce qui rend le warming `vendeur:warm-acquereurs` sûr.
- **Toujours `Cache::remember` avec une clé via `CacheKeys`** ; incrémenter un suffixe `vN` si la
  structure du tableau caché change (évite un crash de destructuration sur cache périmé).

---

## 7. Backlog exécutable

> File de tâches. Statuts : ⬜ à faire (non mesuré) · 🔬 mesuré (plan prêt dans la fiche) · ✅ traité.
> **Exécuter** : `/optimiser-page <page>` ou « implémente `OPT-X` ». Détail = fiche liée (§10+).

### À faire / mesuré — par ordre d'exécution recommandé

| ID | Prio | Page / Endpoint | Cible (fichiers clés) | Stratégie | Statut | Fiche |
|----|------|-----------------|-----------------------|-----------|--------|-------|
| — | — | _(backlog vide — toutes les pages lentes identifiées sont traitées)_ | — | — | — | — |

### ✅ Terminé

| ID | Page | Gain | Trace |
|----|------|------|-------|
| OPT-EA1 | Module « Entreprises actives » — tris, filtres, recherche | tris 4,5–6,2 s → **1–2 ms** · catégorie 2,3 s → **15 ms** · NAF 2,0 s → **15 ms** | Fiche §22 · migration `2026_08_14_000004` (index seuls, aucun cron) |
| OPT-Carte | Carte d'accueil (`/`) — couches opportunités + vendeurs (dept × famille) | ~500 ms cold → **~16 ms warm** | Fiche §21 · cmd `carte:warm` (cron 30 min) + TTL 90 min |
| OPT-C2 | Module Cessions — `Synthese` + `Comparaison` | Synthèse ~26 s + getCarte ~12 s/req → **~4–80 ms warm** · Comparaison ~13 s/req → **~2 ms warm** | Fiche §20 · cmd `cessions:warm-marche` (cron 11:50) + TTL 26 h |
| OPT-A0 | `/admin` — agrégats `bodacc_scan` | 701 s → 8,3 s | Journal §9 · migration `2026_05_29_000001` |
| OPT-A1 | `/admin` — cold résiduel `getStatus()` | 9 504 ms → ~10–39 ms warm | Fiche §15 · cmd `admin:warm-status` (cron 4 min) + TTL 600 s |
| OPT-R1 | `Dashboard` (`/`) — cold `getDashboardStats` + top opps | ~1,4 s cold → **~26 ms warm** | Fiche §16 · cmd `dashboard:warm` (cron 30 min) + TTL 90 min |
| OPT-R2 | `Analytics` (`/analytics`) — `getGeographicData` + `getTimelineData` (hors cache) | ~2,3 s/req → **~3–17 ms warm** | Fiche §17 · index `bodacc_announcements.date` (migration `2026_06_01_000004`) + cmd `analytics:warm` (cron 30 min) + TTL 90 min |
| OPT-VA | Module Vendeur — `Annonces` (BODACC) | ~10 s/req → 9 ms warm | Fiche §12 |
| OPT-CV | Module Cessions — `Vue d'ensemble` | ~74 s → ~12 s cold | Fiche §13 · migration `2026_06_01_000001` |
| OPT-C1 | Module Cessions — `AnalyseSectorielle` | ~97 s cold → ~2–37 ms warm | Fiche §14 · cmd `cessions:warm-analyse` (cron 11:45) |
| OPT-C3 | Module Cessions — `AnalyseSectorielle` **filtrée par secteur** | ~26,4 s → **~7,8 s** cold (médiane, 3 passes entrelacées) · ~30 ms warm | Fiche §24 · cache partagé `CacheKeys::cessionsSecteurs()` (aucun index, aucun cron nouveau) |
| OPT-V1 | Module Vendeur — `Vendeurs` | ~60 s cold → **26–46 ms** | Fiche §10 · table `vendeur_potentiels` (migration `2026_06_01_000002`/`000003`) |
| OPT-V2 | Module Vendeur — `Analyse` | ~158 s cold → **~2 ms warm** | Fiche §11 · *même table* · cmd `vendeur:rebuild-potentiels` (cron 00:45) |
| OPT-V3 | Module Vendeur — `Dashboard` | ~37 s cold → **~25 ms warm** | Fiche §18 · *même table* · réchauffé par `vendeur:rebuild-potentiels` |
| OPT-V4 | Module Vendeur — `Acquereurs` | ~12 s/an cold → **~150–220 ms warm** | Fiche §19 · cmd `vendeur:warm-acquereurs` (cron 30 min) + cache `file`→`database` + TTL 90 min |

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
| 2026-06-01 | Module Vendeur — `Vendeurs` (`getVendeursPotentiels` + `getDistinctFamilles`/`getDistinctDepartements`) | **~60 s cold** (33 s liste + 13 s + 13 s) / 1,5 s warm | **26–46 ms** (cold = warm, plus de cache) | Stratégie B — table `vendeur_potentiels` (1 ligne/SIREN, 169 374), migrations `2026_06_01_000002` (table+10 index) + `000003` (index `(nb_signaux, siren)` pour le tri par défaut), commande `vendeur:rebuild-potentiels` (INSERT…SELECT server-side + swap atomique, cron 00:45). Filtres/tri/pagination 100 % SQL-level. Hacks supprimés : cache file 177k, `memory_limit 1024M`, tri/post-query PHP. Voir §10 |
| 2026-06-01 | Module Vendeur — `Analyse` (`getAnalyseAggregates` + `getVendeurGeographicData`) | **~158 s cold** (Q2 score/famille 58 s + Q6 JSON 45 s + Q3 âge 17 s + carte 28 s + getDistinct 17 s) | **~2 ms warm** (cold ~2,5 s, jamais subi) | Stratégie B — *même table* `vendeur_potentiels` (GROUP BY triviaux, plus de `JSON_EXTRACT`/`REGEXP`). `getSignauxMensuel` (granularité mensuelle, reste sur `bodacc_scan`) → Stratégie A : TTL 26 h + réchauffage par le rebuild. Réchauffage des vues par défaut dans `vendeur:rebuild-potentiels`. Voir §11 |
| 2026-06-01 | `/admin` — cold résiduel `getStatus()` | **9 504 ms cold** (3 agrégations companies + bodacc_scan + UNION ALL table counts dans la requête HTTP) | **~10–39 ms warm** (warm garanti) | Stratégie A — cmd `admin:warm-status` (`Cache::forget` + recalcul ~8,8 s CLI), TTL agrégats 300 s → 600 s (`AdminStatusService::AGGREGATES_TTL`), cron `everyFourMinutes()`. Fingerprint des valeurs identique avant/après. Voir §15 |
| 2026-06-01 | `Dashboard` (`/`) — `getDashboardStats` + top opportunités | **~1,4 s cold** (Q1 agrégation companies 230k ~700 ms + Q2 stats score ~210–555 ms + top opps ~100 ms — dans la requête HTTP à l'expiration du cache) | **~26 ms warm** (warm garanti) | Stratégie A — agrégation déplacée du controller vers `CompanyRepository::getDashboardStats()`/`getDashboardTopOpportunities()`, cmd `dashboard:warm` (`Cache::forget` + recalcul ~0,9 s CLI), TTL 1800 s → **90 min** (`CacheKeys::DASHBOARD_TTL`), cron `everyThirtyMinutes()`. EXPLAIN : index couvrant testé sur Q1 → `Using index` mais aucun gain (coût = agrégation 237k + 2 join probes, pas la lecture de ligne) → pas d'index ajouté. Fingerprint identique. Voir §16 |
| 2026-06-01 | Module Vendeur — `Dashboard` (`getStats` + `getTopVendeurs`) | **~37 s cold** (getStats 19 s : agrégation `bodacc_scan` 24 mois + JSON_EXTRACT + LEFT JOIN cédants 16,7 s ; getTopVendeurs 18,3 s : même agrégation GROUP BY + `attachOpportunityData` + `attachVendeurScoreData`) | **~25 ms warm** (cold fallback ~2,6 s) | **Stratégie B — réutilise la table `vendeur_potentiels`** (OPT-V1/V2, aucune nouvelle table/migration). getStats : les 4 agrégats lourds → `COUNT(*)`/`SUM(signal_*)` sur la table (~320 ms), reste (acquéreurs/scores/listings/presse) inchangé, byte-identique. getTopVendeurs : `ORDER BY nb_signaux DESC, siren DESC LIMIT 10` via index `(nb_signaux, siren)` (backward scan, `Using index`, 19 ms), supprime `attachOpportunityData`/`attachVendeurScoreData` (devenues mortes → supprimées). Caches `vendeur.stats.v4→v5` + `vendeur.top_10.v2→v3`, TTL 1800 s → **26 h**, réchauffés par `vendeur:rebuild-potentiels` (cron 00:45). Voir §18 |
| 2026-06-01 | Module Vendeur — `Acquereurs` (`getAcquereurs`) | **~12 s/an cold à chaque expiration** (build du blob : scan JSON `bodacc_raw` de ~44k annonces `cession_fonds`/an + `json_decode` PHP par ligne — non-indexable ; warm ~150–230 ms) | **~150–220 ms warm** (warm garanti) | Stratégie A — réchauffage. (1) Cache migré du driver **`file` → `database`** (blob sérialisé 9,57 Mo < `cache.value` MEDIUMTEXT 16 Mo < `max_allowed_packet` 64 Mo) → store partagé scheduler↔web, **élimine le piège de permissions `root`/`www-data`** du driver `file` (dette §9 Infra) qui rendait le warming non trivial. Clé `vendeur.acquereurs_all_v2_*` → **`v3`**. (2) Helper `acquereursCacheKey()` (clé partagée lecture/warm) + `warmAcquereurs()` (forget + recalcul des vues par défaut `famille=''` 2024+2025). cmd `vendeur:warm-acquereurs` (`WarmAcquereursCommand`, ~18,7 s CLI), cron `everyThirtyMinutes()`, TTL 1800 s → **90 min** (`VendeurRepository::ACQUEREURS_TTL` ≥ 3× l'intervalle). EXPLAIN : filtre déjà sur `bodacc_scan_year_type_idx` (`type=ref`) — le coût est la lecture du JSON `bodacc_raw`, **aucun index ne le réduit** → pas d'index ajouté. Fingerprint byte-identique (2024 ET 2025, 3 tris). Vues filtrées par famille (interactives) gardent leur cold — limite assumée (cf. OPT-C1/V2). Voir §19 |
| 2026-06-01 | `Analytics` (`/analytics`) — `getGeographicData` (bloc caché) + `getTimelineData` (HORS cache, chaque requête) | **~2,3 s/req** (cold bloc ~1,5 s : getGeographicData ~850 ms + getTopNafCodes ~400 ms ; **+ getTimelineData ~780 ms à CHAQUE requête**, hors cache car dépend de `?timeline_months`) | **~3–17 ms warm** (warm garanti) | **Index + Stratégie A**. (1) Index simple `bodacc_announcements.date` (migration `2026_06_01_000004`) : `getTimelineData` full scan 285k → **range scan index-only** — 6 mois 780 ms → **47 ms**, 24 mois 880 ms → **96 ms**. (2) Calcul + cache déplacés du controller vers `AnalyticsRepository::getAnalyticsIndexData()`/`getTopOpportunitiesData()` ; `getTimelineData` cachée **par valeur de months** (6/12/24, clé `analytics.timeline.v1.{months}`). cmd `analytics:warm` (`Cache::forget` + recalcul ~1,8 s CLI, préchauffe les 3 vues timeline comme OPT-V2 pour getSignauxMensuel), TTL 3600 s → **90 min** (`CacheKeys::ANALYTICS_TTL`), cron `everyThirtyMinutes()`. EXPLAIN : index couvrant testé sur `getGeographicData` (`opportunity_scores(company_id, level, score)`) → `Using index` mais **aucun gain** (787 ms — coût = 35k probes PK dans `companies` pour `postal_code`, pas la lecture des scores) → pas ajouté. Fingerprint byte-identique. Voir §17 |
| 2026-06-02 | Carte d'accueil (`/`) — couches opportunités + vendeurs (dept × famille) | **~500 ms cold** (CARTE_OPPORTUNITES ~357 ms + CARTE_VENDEURS ~133 ms — agrégations `dept × famille` dans la requête HTTP à l'expiration du cache ; couche annonces ~9 ms négligeable) | **~16 ms warm** (warm garanti) | **Stratégie A — réchauffage.** cmd `carte:warm` (`Cache::forget` des 2 clés `CARTE_OPPORTUNITES` + `CARTE_VENDEURS` + recalcul `AnalyticsRepository::getCarteOpportunites()` + `VendeurRepository::getVendeursByDeptFamille()`, ~0,5 s CLI), cron `everyThirtyMinutes()` dans `bootstrap/app.php`, TTL caches 90 min (`CacheKeys::CARTE_TTL`, ≥ 3× l'intervalle). Prop `tableData` (toggle Tableau) en `Inertia::optional()` → calculée uniquement au partial reload `only:['tableData']`, jamais au chargement initial (réutilise `getPaginatedOpportunities`/`getVendeursPotentiels`/`getListings`). Fingerprint identique. Voir §21 |
| 2026-06-01 | Module Cessions — `Synthese` + `Comparaison` | **Synthèse ~26 s cold** (computeStats 13 s **cachée** + `getCarte` ~12 s **NON cachée → à CHAQUE requête** + acquéreurs cachés) · **Comparaison ~13 s à CHAQUE requête** (tout non caché : computeSecteurs 6 s + computeAllYearsMensuel 5 s + computeAllYearsKpis/Kpis/Mensuel) | **Synthèse ~4–80 ms warm · Comparaison ~2 ms warm** (warm garanti) | **Stratégie A — réchauffage** (jumeau d'OPT-C1). Calcul + `Cache::remember` déplacés des contrôleurs vers `CessionsRepository` (PATTERNS.md §1/§2) : `getSyntheseData`/`getSyntheseStats`/`getSyntheseCarte` + `getComparaisonAllYearsData`/`getComparaisonPairData`/`getComparaisonAvailableYears`. `getCarte` (non caché, ~12 s/req year=0) enveloppé dans `getSyntheseCarte`. Comparaison entièrement non cachée → 2 caches (vue globale indépendante de la paire + 1 cache/paire). cmd `cessions:warm-marche` (`Cache::forget` + recalcul ~71 s CLI : Synthèse year=0+2022..2025 + Comparaison global+paire récente), cron `dailyAt('11:50')` (après bodacc:scan 11:00 + valuation 01:00), TTL 3600 s → **26 h** (`CessionsRepository::MARCHE_CACHE_TTL`, ≥ 2× l'intervalle). **EXPLAIN : index couvrant `(type_annonce, code_postal, code_naf)` testé sur `getCarte` → `Using index` (index-only) mais aucun gain (~12 s — coût = CASE WHEN famille non-indexable + `Using temporary` GROUP BY sur 289k lignes, pas la lecture de ligne ; jumeau OPT-R1/R2/V4) → pas ajouté.** Fingerprint byte-identique (year=0, 2025, all-years, paires 2024/2025 + 2022/2023). Quirk `withDot:false` du CASE WHEN famille (préexistant, classe une partie en « Autres ») préservé tel quel pour l'identité. Vues filtrées interactives (Synthèse autre année déjà couverte ; Comparaison autre paire) gardent leur cold (limite assumée, cf. OPT-C1). Voir §20 |
| 2026-08-14 | **Module « Entreprises actives »** (`/entreprises-actives`) — tris, filtres et recherche sur 4,3 M de lignes | **tri secteur 6 206 ms · tri nom 5 665 ms · tri ville 5 417 ms · tri effectif 4 524 ms · catégorie 2 288 ms · NAF 2 034 ms · page 10 000 → 28 250 ms** | **tris nom/secteur/effectif 1–2 ms · catégorie 15 ms · NAF 15 ms · dept 82 ms · page max (2 000) 55 ms** | **Index seuls — aucune stratégie de cache nécessaire, la page n'agrège rien.** (1) **Le départage des ex-aequo portait sur `siren` alors que la clé primaire est `id`.** InnoDB glisse la PK dans chaque index secondaire : `ORDER BY col, id` est servi par le simple index `(col)`, `ORDER BY col, siren` ne l'est pas — MySQL retombe en `type=ALL` + filesort sur 4,3 M de lignes. Mesuré isolément (tri effectif, index déjà présent) : **2 793 ms → 1 ms**. Nouvelle **Technique 8** de `PATTERNS.md` §6. (2) Gardes « valeurs manquantes en fin » retirées sur `raison_sociale` et `famille`, **remplies à 100,00 %** : elles ne protégeaient de rien et annulaient tout index (Technique 6). (3) Migration `2026_08_14_000004` : `(date_creation, siren)` → `(date_creation)`, + `(raison_sociale)`, `(famille)`, `(categorie_entreprise, date_creation)` — **52 s de construction, ~280 Mo**. (4) Filtre NAF : **normalisation de la SAISIE** (`6201` → `62.01`) au lieu de `REPLACE(code_naf,'.','')` dans le `WHERE` — la branche non indexable faisait renoncer MySQL à l'index. **2 034 → 15 ms**. (5) Plafond de pagination 10 000 → **2 000 pages**, mesuré : page 1 000 = 25 ms, page 2 000 = 55 ms, page 10 000 = 3 449 ms. **Index testé puis REJETÉ** : `(effectif_approx, date_creation)` — l'optimiseur continue de préférer l'index de date (856 ms), et ne devient utile qu'avec un `FORCE INDEX` (340 ms) : fragilité refusée, index supprimé. Limites assumées : recherche texte `LIKE '%…%'` 1,8 s (non indexable, comme le Module Vendeur), tri par ville 4,9 s (21,9 % de valeurs manquantes → garde obligatoire), filtre effectif 1,2 s (filtre et tri par défaut anti-corrélés). Voir §22 |

---

> Référence transverse : `PATTERNS.md` §6 (agrégation SQL en une passe). Ce fichier en est le
> prolongement opérationnel : §6 dit *comment écrire la requête*, OPTIMISATION.md dit *où l'exécuter*
> (jamais dans la requête HTTP quand elle est lourde).

---

## 10. Fiche `OPT-V1` ✅ Traité — Module Vendeur, page `Vendeurs`

> Mesuré le 2026-05-29, **implémenté le 2026-06-01** (skill `optimiser-page`). Stratégie B — table
> précalculée `vendeur_potentiels`. Traité **ensemble avec OPT-V2 (§11)** : la même table débloque les deux pages.

### Mesures (étape 1)

| Appel repo | COLD avant | APRÈS (cold = warm) |
|------------|-----------:|--------------------:|
| `getVendeursPotentiels` (vue par défaut) | 33 200 ms | **26–46 ms** |
| `getDistinctFamilles` | 13 200 ms | **8 ms** |
| `getDistinctDepartements` | 13 400 ms | **38 ms** |
| **Total premier chargement** | **~60 s** | **< 100 ms** |

### Correctif appliqué (Stratégie B — table `vendeur_potentiels`)

Table dénormalisée **1 ligne / vendeur potentiel** (169 374 lignes — population des annonces
`modification` des 24 mois hors cédants, identique à `vendeur_scores`). Tous les attributs statiques par
SIREN sont figés au rebuild : `famille` (NafService), `code_postal` (2 ch.) + `departement_carte`
(DOM-TOM), `age_dirigeant` (entier dérivé, indexable), `types_signaux`, flags `signal_direction/capital/
siege/en_dissolution`, `has_active_listing`/`has_official_listing`, `vendeur_score`/`opportunity_score`/
`valuation_median`, etc.

1. **Migration `2026_06_01_000002`** — table + 10 index ; **`2026_06_01_000003`** — index composite
   `(nb_signaux, siren)` pour le tri par défaut (backward scan, pas de filesort → 390 ms → < 50 ms).
2. **Commande `vendeur:rebuild-potentiels`** — UNE requête `INSERT … SELECT` **server-side** (aucune
   mémoire PHP, ~39 s) construite dans `vendeur_potentiels_new` puis **swap atomique** (`RENAME TABLE`)
   → aucune fenêtre de table vide. `set_time_limit(0)`, `SET group_concat_max_len/sort_buffer_size`.
   Réchauffe ensuite les caches des vues par défaut (familles, départements, analyse, carte, signaux mensuels).
3. **Cron `bootstrap/app.php` à 00:45** — chaîné **après** `vendeur:calculate-scores` (00:30) pour figer
   les scores frais. `withoutOverlapping(1800)->runInBackground()`.
4. **`getVendeursPotentiels`** réécrit : filtres (famille/département/has_score/has_listing/search/
   nb_signaux_min/age_min/age_max) + tri + pagination **100 % SQL-level** sur la table. `through()` normalise
   la shape des lignes. Hacks supprimés : cache file 177k, `memory_limit 1024M`, `array_multisort`, post-query.
5. **`getDistinctFamilles`/`getDistinctDepartements`/`searchVendeurs`** lisent la table (colonnes précalculées).

### Identité des résultats (vérifiée vs l'ancienne implémentation)

**Exact** : total 169 374 (vue par défaut **et** vues filtrées), séquence `nb_signaux DESC`, listes
`familles` (14) et `departements` (96), page filtrée (famille + has_score, tri score) — mêmes lignes/totaux.
**Écarts cosmétiques assumés** : `raison_sociale` peut retenir une variante équivalente du même nom
(MAX(COALESCE(raison_sociale, JSON commercant, JSON denomination)) figé au rebuild) ; ordre interne de
`types_signaux` (GROUP_CONCAT figé) ; ordre des SIRENs à `nb_signaux` égal (l'ancien tri PHP était aussi
non déterministe sur les égalités). Aucun impact fonctionnel.

**Terminé** : DoD §8 cochée — table + 2 migrations + cron chaîné + 4 méthodes réécrites, hacks mémoire
supprimés, identité confirmée, cold = warm < 100 ms, doc + Journal à jour.

---

## 11. Fiche `OPT-V2` ✅ Traité — Module Vendeur, page `Analyse`

> Mesuré le 2026-05-29, **implémenté le 2026-06-01** (skill `optimiser-page`). Stratégie B — **réutilise la
> table `vendeur_potentiels` créée par OPT-V1 (§10)**.

### Mesures (étape 1)

| Appel repo | COLD avant | APRÈS |
|------------|-----------:|------:|
| `getAnalyseAggregates` | 95 800 ms | cold ~2,5 s / **warm 2 ms** |
| `getVendeurGeographicData` | 28 300 ms | cold ~0,5 s / **warm ~ms** |
| `getDistinctFamilles` | 17 400 ms | **8 ms** |
| `getSignauxMensuel` | 17 200 ms | cold ~12 s (réchauffé) / **warm ~ms** |
| **Total premier chargement** | **~158 s** | **~2 ms warm** |

### Correctif appliqué (Stratégie B — même table `vendeur_potentiels`)

Les 7 sous-requêtes de `getAnalyseAggregates` deviennent des `GROUP BY`/`SUM` triviaux sur la table
(plus aucun `JSON_EXTRACT`/`REGEXP`/`CASE WHEN` famille re-scannés sur des millions de lignes `bodacc_scan`) :

- `distribution`/`confidence`/`total_scores`/`avg_score` : lus sur `vendeur_scores` (GLOBAL, inchangé) ;
- `score_by_famille`/`age_dirigeant`/`top_departements` : GROUP BY sur la table ;
- `total_vendeurs` + `signal_types` + `en_dissolution` + `avec_annonce_officielle` : **une seule passe**
  (`COUNT(*)` + `SUM(flag)` conditionnels) sur la table ;
- `getVendeurGeographicData` : GROUP BY `departement_carte` (DOM-TOM précalculé) ;
- `getDistinctFamilles`/`getDistinctDepartements` : `SELECT DISTINCT` sur la table.

Cache `vendeur.analyse.v4` / `vendeur.carte_geo.v3`, **TTL 26 h**, **réchauffés par `vendeur:rebuild-potentiels`**
→ le cold (~2,5 s) n'est jamais subi par l'utilisateur.

**`getSignauxMensuel`** est la seule méthode qui **reste sur `bodacc_scan`** : sa granularité par mois
(un SIREN ↔ N annonces réparties sur N mois) ne tient pas dans une table 1 ligne/SIREN. Traitée en
**Stratégie A** : cache `v2`, TTL 26 h, vues par défaut (months 6/12/24, famille='') réchauffées par le
rebuild. Les vues mensuelles filtrées par famille gardent leur cold (limite assumée, idem OPT-C1).

### Identité des résultats (vérifiée vs l'ancienne implémentation)

**Exact** : `total_scores` (177 849), `total_vendeurs` (169 374, défaut **et** par famille), `distribution`
(les 4 niveaux), `confidence`, `avg_score`, `avec_annonce_officielle` (9), `getSignauxMensuel` (identique au
mois près), nb de départements de la carte (100).

**Écarts assumés — consistance accrue** (documentés, ~0,5–5 %, toujours dans le sens « un SIREN compté une
fois ») :
- `score_by_famille` : 1 famille/SIREN (`MAX(code_naf)`) au lieu d'un comptage **par-ligne** → ne double plus
  les SIRENs multi-NAF (ex. Commerce & Distribution 11 769 → 11 188).
- `signal_types`/`en_dissolution`/`age_dirigeant` : fenêtre **24 mois glissante stricte** (table) au lieu de
  `scan_year IN (…)` qui laissait fuiter ~5 mois hors fenêtre + les SIRENs dont la modification a vieilli
  (direction 93 635 → 88 521 ; en_dissolution 29 779 → 28 439).
- carte : `count` par département ~0,5 % plus bas — l'ancien comptait un SIREN dans chaque département de ses
  annonces (`DISTINCT siren, code_postal`), la table le compte une fois (`departement_carte` = MAX postal).

Ces écarts rendent la page **cohérente** (chaque vendeur potentiel compté une seule fois, fenêtre 24 mois
unique) — les figures de tête vues par l'utilisateur (totaux, distribution, niveaux) sont **identiques**.

**Terminé** : DoD §8 cochée — 5 méthodes réécrites (4 lisent la table, `getSignauxMensuel` en warming),
identité confirmée, warm 2 ms, doc + Journal à jour. **Dépend d'OPT-V1 (§10).**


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

---

## 15. Fiche `OPT-A1` ✅ Traité — `/admin`, cold résiduel de `getStatus()`

> Mesuré le 2026-05-29 (🔬), **implémenté le 2026-06-01** (skill `optimiser-page`). Stratégie A — réchauffage
> de cache. Fait suite à **OPT-A0 (§4)** qui avait déjà indexé/caché les agrégats `bodacc_scan` (701 s → 8,3 s).

### Mesures (étape 1)

`AdminController::status()` → `AdminStatusService::getStatus()`. Les 3 agrégations lourdes sont déjà en
`Cache::remember(CacheKeys::ADMIN_STATUS_AGGREGATES, …)` (companies JOIN + bodacc_scan UNION ALL + table
counts UNION ALL — cf. OPT-A0). Mais le cache, à TTL 300 s, **expirait à l'intérieur de la requête HTTP** :
le visiteur qui tombait sur un cache vide subissait le recalcul complet.

| Chemin | Avant | Après |
|--------|------:|------:|
| `getStatus()` **cold** (cache vide) | **9 504 ms** | — (jamais subi : cache toujours peuplé par le cron) |
| `getStatus()` **warm** (cache peuplé) | 9,8 ms | **~10–39 ms** |
| `admin:warm-status` (recalcul CLI hors requête) | — | **8,8 s** |

### Cause

Pure question de *où* tourne le calcul (pas de requête à ré-indexer — OPT-A0 l'avait déjà fait). À 300 s de
TTL, le cache pouvait expirer entre deux visites → le prochain visiteur payait les ~9,5 s d'agrégation en
ligne. Jumeau structurel d'OPT-C1 (§14) : tout est déjà caché ensemble, **seul le cold path est en cause**.

### Correctif appliqué (Stratégie A — cache warming)

1. **TTL porté de 300 s à 600 s** — constante `AdminStatusService::AGGREGATES_TTL = 600`
   (≥ 2× l'intervalle du cron de 4 min = 240 s → le cache ne peut plus expirer entre deux warms).
   Commentaire `CacheKeys::ADMIN_STATUS_AGGREGATES` mis à jour.
2. **Commande `admin:warm-status`** (`WarmAdminStatusCommand`) : `set_time_limit(0)` +
   `Cache::forget(CacheKeys::ADMIN_STATUS_AGGREGATES)` + `getStatus()` (repeuple le cache). ~8,8 s en CLI.
3. **Cron `bootstrap/app.php`** : `->everyFourMinutes()->timezone('Europe/Paris')->withoutOverlapping()
   ->runInBackground()->onFailure(...)`. Pas de `onSuccess` (un cron de 4 min inonderait les logs).

### Identité des résultats (vérifiée vs l'ancienne implémentation)

**Exact / byte-identique** — fingerprint capturé avant et après sur les valeurs réellement affichées dans
`/admin` : les 18 lignes `db_stats`, les `coverage` des 3 modules (reprise 8 items, cessions 6, vendeur 4) et
les totaux des modules sont **identiques**. La Stratégie A ne touche ni les requêtes ni les builders — elle
déplace seulement le moment du calcul (cron au lieu de requête HTTP). Aucun écart possible par construction.

**Résultat vérifié :** cold confirmé 9 504 ms ; warm 38,8 ms (1ère désérialisation du blob caché, ~10 ms
ensuite). Premier chargement utilisateur < 300 ms garanti tant que le cron tourne. Aucune limite résiduelle
(contrairement à OPT-C1, il n'y a pas de vue filtrée par paramètre — `/admin` est une vue unique).

### Prod / déploiement (vérifié 2026-06-01)

Le réchauffage par cron ne profite au web **que si le conteneur qui écrit le cache (scheduler) et celui qui
le lit (web/php-fpm) partagent le même magasin de cache**. C'est garanti ici :

- **Driver `CACHE_STORE=database`** (`.env` + `.env.example`, défaut Laravel 12 si absent) → le cache vit dans
  la table `cache` de MySQL, partagée par tous les conteneurs (scheduler + app pointent sur le même `db`).
  → le cache réchauffé par le cron est **immédiatement visible par le web**, sans volume partagé.
- **Pas de souci de permissions `root` / `www-data`** : ce piège (dette §9 *Infra* du CLAUDE.md) ne concerne
  que le driver **`file`** (dossiers de cache créés en `root:root` par le cron, illisibles par `www-data`).
  Avec le driver `database`, il ne s'applique pas. ⚠️ Si un jour `CACHE_STORE` passe à `file` en prod, ce
  réchauffage devra utiliser un volume de cache partagé **et** le scheduler devra tourner en `www-data`.
- **Scheduler prod** : `laravel-inertia-scheduler-prod` lance `php artisan schedule:work` → le cron
  `everyFourMinutes()` est déclenché en prod exactement comme en local. Aucune action de déploiement
  spécifique : le cron est défini dans `bootstrap/app.php` (versionné), pas dans une crontab système.
- **Volumétrie du blob caché** : quelques compteurs (3 `stdClass` + tableaux de comptages) → bien sous
  `max_allowed_packet`, donc `database` convient (contrairement au blob 9,57 Mo d'OPT-V1 qui imposait `file`).

**Terminé** : DoD §8 cochée — TTL 600 s + commande `admin:warm-status` + cron 4 min, fingerprint identique,
warm < 40 ms, prod vérifiée (driver `database` partagé), doc + Journal à jour.

---

## 16. Fiche `OPT-R1` ✅ Traité — `Dashboard` (`/`)

> Mesuré **et** implémenté le 2026-06-01 (skill `optimiser-page`). Stratégie A — réchauffage de cache.
> Jumeau structurel d'**OPT-A1 (§15)** : page déjà entièrement cachée, calcul < 30 s, seul le cold path
> est en cause.

### Mesures (étape 1)

`DashboardController::index()` (route `/`) calcule 2 blocs cachés (TTL 1800 s à l'origine) + une injection
`is_favorite` per-visiteur (hors cache, légère). Chaque requête profilée séparément (PHP, 2 passes) :

| Requête | COLD (run 1) | WARM (run 2) | Rôle |
|---------|-------------:|-------------:|------|
| **Q1 — agrégation `companies`** (`getDashboardStats`) | **685 ms** | 781 ms | total_companies/targets/scored/valuations/liquidations — `companies` 230k + 2 LEFT JOIN DISTINCT (opportunity_scores, company_valuations) |
| **Q2 — stats de score** | **555 ms** | 210 ms | avg_score + excellent/good — `opportunity_scores` 33k INNER JOIN companies |
| Q3 — derniers scans | 19 ms | 2 ms | `ScanHistory` 5 lignes (négligeable) |
| Q4 — `getTopOpportunities(10)` | 100 ms | 9 ms | top 10 par score (négligeable) |
| **Total premier chargement** | **~1,4 s** | — | warm read end-to-end de `index()` mesuré à **26 ms** |

Les deux goulots sont Q1 (~700 ms, **stable** — ne profite pas du buffer pool) et Q2 (~210 ms warm).
Q3/Q4 sont négligeables (la passe Pattern 6 antérieure les avait déjà optimisés).

### Cause / pourquoi un index ne suffit pas

EXPLAIN Q1 : `type=ALL` sur `companies` (237k lignes), pas de WHERE → MySQL agrège **toute** la table.
Hypothèse testée : index couvrant `(deleted_at, source, is_target, health_status)` (le PK `id` est inclus
implicitement par InnoDB pour le JOIN). Résultat : EXPLAIN passe à `type=index` + `Using index` (scan
index-only) **mais le temps ne bouge pas** (639 ms / 694 ms). Le coût n'est pas la lecture des lignes de
base — c'est l'agrégation sur 237k lignes **plus les 2 probes par ligne** dans les tables dérivées
matérialisées (`<auto_key0>`). **→ pas d'index ajouté** (guard-rail §0 : ne pas ajouter d'index « au cas
où » ; un index inutilisé n'alourdirait que les écritures sur `companies`, table chaude des crons).

La requête est intrinsèquement une agrégation 237k + 2 joins (~700 ms) ; Stratégie B (table de stats)
serait surdimensionnée pour ~1,4 s. → Stratégie A.

### Correctif appliqué (Stratégie A — cache warming) — 2026-06-01

1. **Calcul + cache déplacés du controller vers le repository** (PATTERNS.md §1/§6 : l'agrégation multi-JOIN
   n'a plus sa place dans le controller). `CompanyRepository::getDashboardStats(): array` et
   `getDashboardTopOpportunities(): array` encapsulent chacun leur `Cache::remember` (clés inchangées
   `CacheKeys::DASHBOARD_STATS` / `DASHBOARD_TOP_OPPORTUNITIES`). Le controller délègue en 2 lignes ;
   l'injection `is_favorite` per-visiteur reste dans le controller (donnée per-user, hors cache).
2. **Commande `dashboard:warm`** (`WarmDashboardCommand`) : `set_time_limit(0)` + `Cache::forget` des 2 clés
   + rappel des 2 méthodes (repeuplent via le `Cache::remember` interne). Mesuré **~0,9 s** en CLI.
3. **Cron `bootstrap/app.php` — `everyThirtyMinutes()`** (`withoutOverlapping()->runInBackground()`).
   Cadence = contrat de fraîcheur **existant** (l'ancien TTL était déjà 30 min) → le Dashboard reste aussi
   frais qu'avant, sans le cold path. Reflète les crons d'enrichissement (scoring 00:00, valuation 01:00,
   scan 11:00, enrichissements 12:00–14:00) dans les 30 min suivant leur fin. **TTL porté de 1800 s à 90 min**
   (`CacheKeys::DASHBOARD_TTL = 5400`, ≥ **3×** l'intervalle) → survit à un cycle de warm manqué sans
   réexposer le cold path.

> Cadence 30 min (vs `everyFourMinutes()` d'OPT-A1) : les données du Dashboard ne changent qu'à quelques
> heures fixes via les crons (≠ `/admin`, page de monitoring dev consultée en continu). 30 min suffit et
> évite 360 recalculs/jour d'une requête de ~1 s pour une donnée quasi-quotidienne.

### Identité des résultats (vérifiée vs l'ancienne implémentation)

**Byte-identique** — fingerprint capturé avant/après (forget + recompute des 2 blocs) : `stats` (8 KPIs +
`avg_score` `"62.3410"` + 5 `recent_scans`) et les 10 `top_ids` (id/siren/score) sont **identiques**. La
Stratégie A ne touche ni les requêtes ni le mapping — code déplacé tel quel du controller au repository,
clés de cache inchangées (pas de bump `vN` nécessaire : la structure cachée ne change pas). `diff` = IDENTICAL.

**Résultat vérifié :** cold confirmé ~1,4 s ; warm read de `index()` **26 ms** (1ère désérialisation du blob,
~ms ensuite). Premier chargement utilisateur < 300 ms garanti tant que le cron tourne.

### Note — invalidation `ALL_SCORE_DEPENDENT`

`CacheKeys::ALL_SCORE_DEPENDENT` (forgé après `scoring:calculate` 00:00 / `valuation:calculate` 01:00) inclut
les 2 clés Dashboard. Après ces crons de nuit, le cache est vide jusqu'au prochain `dashboard:warm` (≤ 30 min).
Fenêtre cold de nuit, trafic ≈ nul → acceptable (non chaîné explicitement après scoring/valuation pour
garder un seul cron périodique simple).

### Prod / déploiement (même garantie qu'OPT-A1 §15)

- **Driver `CACHE_STORE=database`** : le cache vit dans la table MySQL `cache`, partagée par les conteneurs
  scheduler + web → le cache réchauffé par le cron est immédiatement visible par le web, sans volume partagé.
  Le piège permissions `root`/`www-data` (dette §9 Infra) ne concerne que le driver **`file`** — inapplicable ici.
- **Scheduler prod** (`php artisan schedule:work`) déclenche `everyThirtyMinutes()` exactement comme en local.
  Aucune action de déploiement : le cron est versionné dans `bootstrap/app.php`.
- **Volumétrie** : 2 petits blobs (8 KPIs + 10 lignes top opps) ≪ `max_allowed_packet` → `database` convient.

**Terminé** : DoD §8 cochée — 2 méthodes repository + commande `dashboard:warm` + cron 30 min, TTL 90 min,
fingerprint identique, cold ~1,4 s → warm 26 ms, prod vérifiée (driver `database` partagé), doc + Journal à jour.

---

## 17. Fiche `OPT-R2` ✅ Traité — `Analytics` (`/analytics`)

> Mesuré **et** implémenté le 2026-06-01 (skill `optimiser-page`). **Index + Stratégie A** (réchauffage de
> cache). Combinaison des deux outils : un index simple supprime le seul goulot vraiment réductible
> (getTimelineData), le warming sort le reste du chemin HTTP. Tâche partie en ⬜ (non mesuré) → étape 1 d'abord.

### Mesures (étape 1) — chaque requête profilée séparément (PHP, cold + warm)

`AnalyticsController::index()` (route `/analytics`) calcule 3 ensembles : un **bloc caché**
(`CacheKeys::ANALYTICS_INDEX`, 6 méthodes repo + stats), le **top 10** (`ANALYTICS_TOP_OPPORTUNITIES`), et
**getTimelineData HORS cache** (dépend de `?timeline_months=6|12|24`).

| Méthode | COLD | WARM | Emplacement |
|---------|-----:|-----:|-------------|
| **getGeographicData** | **931 ms** | **851 ms** | bloc caché — le plus lourd |
| **getTopNafCodes(30)** | 371 ms | 411 ms | bloc caché (a son propre cache interne 1 h) |
| getTopSectors | 102 ms | 77 ms | bloc caché |
| getTopRegions | 56 ms | 59 ms | bloc caché |
| getScoreDistribution / Ranges / Confidence | ~100 ms cumul | ~105 ms | bloc caché |
| stats (3 COUNT/AVG) | ~64 ms | ~64 ms | bloc caché |
| **getTimelineData(6)** | **1 333 ms** | **782 ms** | **HORS cache — à CHAQUE requête** |
| getTimelineData(12) | 1 079 ms | 724 ms | idem |
| getTimelineData(24) | 854 ms | 886 ms | idem |
| getTopOpportunities(10) | 63 ms | 40 ms | top 10 caché |

**Lecture du goulot :** sur une requête *warm* (bloc caché lu en cache), le seul coût résiduel est
**getTimelineData ~0,8 s, payé à CHAQUE chargement** parce qu'il est hors `Cache::remember`. Sur une requête
*cold* (cache expiré, TTL 1 h), l'utilisateur paie en plus le bloc caché ~1,5 s (dominé par getGeographicData
850 ms + getTopNafCodes 400 ms). **Total cold ~2,3 s.**

### Étape 2 — INDEXER le coupable réductible (getTimelineData)

`getTimelineData` : `SELECT DATE_FORMAT(date,'%Y-%m'), COUNT(*) FROM bodacc_announcements WHERE date >= … GROUP BY month`.
EXPLAIN avant : `type=ALL` (full scan ~285k lignes, dont les colonnes TEXT `content`/`bodacc_raw`) +
`Using temporary; Using filesort`. **Aucun index sur `date`.** Or la fenêtre 6 mois = ~54k lignes / 301k.

→ **Migration `2026_06_01_000004` : index simple `bodacc_announcements_date_index (date)`.** EXPLAIN après :
`type=range`, `key=bodacc_announcements_date_index`, **`Using where; Using index`** (range scan index-only,
ne lit que la colonne date). Mesuré : **6 mois 780 ms → 47 ms · 24 mois 880 ms → 96 ms.**

**getGeographicData (850 ms) — index testé, NON ajouté.** EXPLAIN : full scan de `opportunity_scores` (35k) +
`eq_ref` PK probe dans `companies` + `Using temporary` (GROUP BY `SUBSTRING(postal_code,1,2)`). Index couvrant
testé `opportunity_scores(company_id, level, score)` → EXPLAIN passe à `Using index` pour le scan des scores,
**mais le temps ne bouge pas (787 ms)** : le coût est les **35k probes PK aléatoires dans `companies`** pour
lire `postal_code` (clé = PK `id`), non couvrables. Jumeau d'OPT-R1 Q1. → **pas d'index ajouté** (guard-rail §0).
getGeographicData reste ~850 ms mais sort du chemin HTTP via le warming.

### Étape 3 — SORTIR LE CALCUL DE LA REQUÊTE HTTP (Stratégie A — cache warming)

1. **Calcul + cache déplacés du controller vers le repository** (PATTERNS.md §1/§6) :
   - `AnalyticsRepository::getAnalyticsIndexData(): array` — `Cache::remember(ANALYTICS_INDEX)` des 6 méthodes
     + stats (déplacé tel quel depuis la closure inline du controller).
   - `AnalyticsRepository::getTopOpportunitiesData(): array` — `Cache::remember(ANALYTICS_TOP_OPPORTUNITIES)`,
     mapping top 10 (sans `is_favorite`). `AnalyticsRepository` injecte désormais `CompanyRepository`.
   - `getTimelineData(int $months)` — body enveloppé dans `Cache::remember('analytics.timeline.v1.'.$months)`.
     **Le paramètre dynamique est géré en cachant chaque vue séparément** (6/12/24) — exactement le pattern
     OPT-V2 pour `getSignauxMensuel`. Le controller reste mince (délègue, garde l'injection `is_favorite` per-user).
2. **Commande `analytics:warm`** (`WarmAnalyticsCommand`) : `set_time_limit(0)` + `Cache::forget` des 5 clés
   (index, top opps, `analytics.top_naf_codes.v1`, timeline 6/12/24) + rappel des 3 méthodes (les 3 vues
   timeline incluses). Mesuré **~1,8 s en CLI**.
3. **Cron `bootstrap/app.php` — `everyThirtyMinutes()`** (`withoutOverlapping()->runInBackground()`), même
   cadence/justification qu'OPT-R1 (données Analytics ne changent qu'aux crons d'enrichissement nocturnes +
   `bodacc:scan` 11:00). **TTL porté de 3600 s (1 h) à 90 min** (`CacheKeys::ANALYTICS_TTL = 5400`, ≥ 3× l'intervalle)
   → survit à un cycle manqué sans réexposer le cold path.

> Pas de bump de version de clé : la structure cachée d'`ANALYTICS_INDEX` est inchangée (mêmes clés).
> `analytics.timeline.v1.*` est une **nouvelle** clé (v1 d'emblée) — aucun risque de crash sur cache stale.

### Identité des résultats (vérifiée vs l'ancienne implémentation)

**Byte-identique** — fingerprint capturé avant/après (forget + recompute) sur les 3 sous-ensembles réellement
rendus : bloc agrégé (stats + scoreDistribution/Ranges + topSectors/Regions + geographicData + topNafCodes),
les 3 vues timeline (6/12/24), le top 10. `FP_BLOCK`/`FP_TIMELINE`/`FP_TOP`/`FP_ALL` **identiques au md5 près**
(`51fb0ee2…`). Le code agrégé a été déplacé tel quel ; l'index ne change pas les valeurs (il change le plan).

**Résultat vérifié :** cold confirmé ~2,3 s ; warm read des 3 méthodes (vue par défaut) **17,5 ms** (1ère
désérialisation des blobs) puis **3,7 ms**. Premier chargement utilisateur < 300 ms garanti tant que le cron
tourne. Les 3 vues timeline (6/12/24) sont toutes préchauffées → aucune n'est jamais à froid (≠ OPT-C1 où les
vues filtrées famille/dépt restaient cold ; ici `timeline_months` n'a que 3 valeurs, toutes warmées).

### Prod / déploiement (même garantie qu'OPT-R1 §16 / OPT-A1 §15)

- **Driver `CACHE_STORE=database`** (vérifié dans `.env`) : le cache vit dans la table MySQL `cache`, partagée
  par les conteneurs scheduler + web → le cache réchauffé par le cron est immédiatement visible par le web,
  sans volume partagé. Le piège permissions `root`/`www-data` (dette §9 Infra) ne concerne que le driver
  **`file`** — inapplicable ici. ⚠️ Si `CACHE_STORE` passe un jour à `file` en prod, prévoir volume de cache
  partagé + scheduler en `www-data`.
- **Scheduler prod** (`laravel-inertia-scheduler-prod`, `php artisan schedule:work`) déclenche
  `everyThirtyMinutes()` exactement comme en local. Aucune action de déploiement : le cron est versionné dans
  `bootstrap/app.php`. La migration de l'index part avec `php artisan migrate` du déploiement.
- **Volumétrie** : petits blobs (bloc agrégé + 10 lignes top + 3 séries de ~6–24 points) ≪ `max_allowed_packet`
  → `database` convient.
- **Invalidation `ALL_SCORE_DEPENDENT`** : inclut `ANALYTICS_INDEX` + `ANALYTICS_TOP_OPPORTUNITIES` (forgés après
  `scoring:calculate`/`valuation:calculate` de nuit) → vides jusqu'au prochain `analytics:warm` (≤ 30 min),
  trafic de nuit ≈ nul → acceptable. Les clés timeline ne sont pas score-dependent (comptages BODACC).

**Terminé** : DoD §8 cochée — index `date` (migration `2026_06_01_000004`) + 2 méthodes repo + `getTimelineData`
caché par months + commande `analytics:warm` + cron 30 min + TTL 90 min, fingerprint byte-identique, cold ~2,3 s
→ warm 3–17 ms, prod vérifiée (driver `database` partagé), doc + Journal à jour.

---

## 18. Fiche `OPT-V3` ✅ Traité — Module Vendeur, page `Dashboard`

> Mesuré **et** implémenté le 2026-06-01 (skill `optimiser-page`). Tâche partie en ⬜ (non mesuré) →
> étape 1 d'abord. **Stratégie B — réutilise la table `vendeur_potentiels`** créée par OPT-V1/V2 (§10/§11) :
> aucune nouvelle table, aucune migration, aucun nouveau cron. Le « gain gratuit » anticipé par le backlog.

### Mesures (étape 1) — chaque requête profilée séparément (PHP, cold + warm)

`VendeurController::page()` (route `/module-vendeur`) charge 2 props synchrones : `getStats()` et
`getTopVendeurs(10)` (les deux en `Cache::remember` TTL 1800 s). Le `VendeurSearchWidget` interroge
l'endpoint async `/api/module-vendeur/search` (hors chargement de page — déjà sur `vendeur_potentiels`).

| Appel repo | COLD (cache vide) | WARM | Rôle |
|------------|------------------:|-----:|------|
| **getStats** | **19 021 ms** | 4 ms | sous-requête `bodacc_scan` 24 mois (modif. hors cédants) = **16,7 s** ; reste : acquéreurs 230 ms + scores 75 ms + listings/presse léger |
| **getTopVendeurs(10)** | **18 341 ms** | 2 ms | même agrégation GROUP BY (16,7 s) + `attachOpportunityData` + `attachVendeurScoreData` |
| **Total premier chargement** | **~37 s** | — | les deux s'exécutent dans la requête HTTP à l'expiration du cache (TTL 1800 s) |

**Goulot isolé (profilage SQL) :** la sous-requête `bodacc_scan` (1,12M lignes) — `type_annonce='modification'`
sur 24 mois, `JSON_EXTRACT(bodacc_raw.…modificationsgenerales)` + `LEFT JOIN` d'exclusion des cédants —
représente **16,7 s** (Query profilée). Les autres requêtes de `getStats` sont négligeables (acquéreurs
`COUNT(DISTINCT siren) WHERE cession_fonds` 230 ms, `vendeur_scores` 75 ms, UNION listings/ma_news léger).

### Étape 2 — INDEXER : rien à ajouter, la donnée est déjà précalculée

`getStats` et `getTopVendeurs` agrègent **exactement la population de `vendeur_potentiels`** (1 ligne/SIREN,
169 374 = `modification` 24 mois hors cédants, reconstruite par `vendeur:rebuild-potentiels`). La table porte
déjà les flags `signal_direction/capital/siege` (mêmes patterns LIKE que l'ancienne requête, figés au rebuild)
et toutes les colonnes du top (raison_sociale, code_naf, dirigeant, nb_signaux, dernier_signal, scores M&A +
vendeur, niveaux). **Vérifié** : `SELECT COUNT(*), SUM(signal_*) FROM vendeur_potentiels` = 169 374 / 88 521 /
19 358 / 27 555 — **identique aux valeurs de getStats**. Le top-10 via `ORDER BY nb_signaux DESC LIMIT 10`
utilise l'index couvrant `(nb_signaux, siren)` (migration `2026_06_01_000003`) → EXPLAIN **`Backward index
scan; Using index`** (19 ms). Aucun index spéculatif ajouté (guard-rail §0).

### Étape 3 — SORTIR LE CALCUL DE LA REQUÊTE HTTP (Stratégie B — lecture de la table)

1. **`getStats()`** : la sous-requête `bodacc_scan` 16,7 s remplacée par une passe
   `COUNT(*)` + `SUM(signal_direction/capital/siege)` sur `vendeur_potentiels` (~320 ms). Le reste
   (`nb_acquereurs`, `nb_scores`/`nb_tres_probable`, `nb_annonces_actives`/`nb_en_vente`/`nb_presse_ma`)
   reste inchangé (requêtes légères sur cession_fonds / vendeur_scores / listings / ma_news). Cache `v4→v5`.
2. **`getTopVendeurs($limit)`** : tout le corps (GROUP BY + post-query JSON fallback + `attachOpportunityData`
   + `attachVendeurScoreData`) remplacé par `DB::table('vendeur_potentiels')->orderByDesc('nb_signaux')
   ->orderByDesc('siren')->limit($limit)` + `map()` de normalisation des types (mêmes casts que
   `getVendeursPotentiels::through()`). `attachOpportunityData`/`attachVendeurScoreData` devenues mortes →
   **supprimées** (zéro code mort, cf. OPT-V1 qui avait supprimé `buildVendeurAggregation`). Cache `v2→v3`.
3. **TTL 1800 s → 26 h** (93 600 s, ≥ 2× l'intervalle du rebuild quotidien) + **réchauffage par
   `vendeur:rebuild-potentiels`** (cron 00:45) : `warmCaches()` `forget` les 2 nouvelles clés puis rappelle
   `getStats()` + `getTopVendeurs(10)` **après** le swap atomique de la table → l'utilisateur ne subit jamais
   le cold path. Aucun nouveau cron/commande — même mécanisme que les caches Vendeurs/Analyse (OPT-V2).

### Identité des résultats (vérifiée vs l'ancienne implémentation)

- **`getStats` — byte-identique.** Fingerprint md5 du `json_encode` de la sortie **identique** avant/après
  (`eea9939b…`) : les 13 champs (total_vendeurs 169 374, direction 88 521, capital 19 358, siège 27 555,
  pourcentages, acquéreurs 79 015, scores 177 849, très probables 2 205, annonces 430, en vente 233, presse 96).
  Les flags `signal_*` de la table utilisent la **même classification** (mêmes `LIKE`) et la **même fenêtre
  24 mois stricte** que l'ancienne requête → aucun écart possible.
- **`getTopVendeurs` — fonctionnellement identique, désormais déterministe.** Le critère de tri (`nb_signaux
  DESC`) et toutes les valeurs par ligne (nb_signaux, scores M&A et vendeur, niveaux, naf, code_postal,
  dernier_signal) sont identiques. **Positions 1–5 identiques** (les entreprises à 8/7/7/7/6 signaux — les
  vrais « top »). Écarts assumés, du même type que ceux documentés en OPT-V1 :
  - **Tie-break à la frontière du LIMIT** : 8 SIRENs sont à égalité à `nb_signaux=5` pour 5 places (positions
    6–10) ; l'ancien tri (`ORDER BY COUNT(...)` sans tie-break) en choisissait 5 de façon **non déterministe**,
    le nouveau choisit les 5 plus grands `siren` (backward index scan) — **déterministe et stable**. Le sous-
    ensemble affiché change donc, mais c'était déjà arbitraire avant. Aucun impact fonctionnel (un « top 10 par
    nb de signaux » reste exact).
  - **`raison_sociale`** : variante équivalente du même nom (`MAX(COALESCE(raison_sociale, JSON commercant,
    JSON denomination))` figé au rebuild — souvent plus complet, ex. « SERVAIR »).
  - **`company_id`** : désormais peuplé pour toute company (`MAX(c.id)` au rebuild) au lieu de `null` pour les
    non-`is_target` (l'ancien `attachOpportunityData` filtrait `is_target=true`). **Champ non utilisé par le
    front** (`Dashboard.tsx` navigue par `siren`, le badge opportunité lit `opportunity_score`/`_level`) →
    invisible pour l'utilisateur, et plus correct.

**Résultat vérifié :** getStats cold 19 s → ~2,6 s / warm ~22 ms ; getTopVendeurs cold 18,3 s → 77 ms / warm
~3,5 ms ; **total page warm ~25 ms**. Top-10 déterministe (2 runs cold identiques). Premier chargement < 300 ms
garanti tant que le rebuild tourne.

### Limite assumée — fraîcheur des compteurs « signaux explicites »

Comme toute la stratégie Module Vendeur (OPT-V2), le cache (TTL 26 h) est réchauffé **une fois par jour** par
`vendeur:rebuild-potentiels` (00:45). Les compteurs alimentés par des tables mises à jour plus tard dans la
journée (`nb_annonces_actives`/`nb_en_vente` ← `listings` scrapés 07:00/08:00 ; `nb_presse_ma` ← `ma_news`
06:30 ; `nb_acquereurs` ← `bodacc:scan` 11:00) accusent donc un retard ≤ ~24 h (contre ≤ 30 min avec l'ancien
TTL). Ces KPIs d'aperçu croissent de quelques unités/jour → impact négligeable, cohérent avec le modèle « un
rebuild quotidien réchauffe tout le Module Vendeur ». Les 4 figures de tête (total_vendeurs + signaux) ne
changent de toute façon qu'au rebuild.

### Prod / déploiement (même garantie qu'OPT-V1/V2 §10/§11 et OPT-R1 §16)

- **Driver `CACHE_STORE=database`** : le cache vit dans la table MySQL `cache`, partagée par les conteneurs
  scheduler + web → le cache réchauffé par le cron 00:45 est immédiatement visible par le web, sans volume
  partagé. Le piège permissions `root`/`www-data` (dette §9 Infra) ne concerne que le driver **`file`** —
  inapplicable. Volumétrie des 2 blobs (13 KPIs + 10 lignes top) ≪ `max_allowed_packet` → `database` convient
  (le blob acquéreurs 9,57 Mo passe lui aussi en `database` depuis OPT-V4 §19 — tient en MEDIUMTEXT 16 Mo).
- **Scheduler prod** (`laravel-inertia-scheduler-prod`, `php artisan schedule:work`) : `vendeur:rebuild-
  potentiels` (00:45, chaîné après `vendeur:calculate-scores` 00:30) réchauffe les 2 clés exactement comme en
  local. Aucune action de déploiement : cron versionné dans `bootstrap/app.php`, aucune migration.

**Terminé** : DoD §8 cochée — 2 méthodes repository réécrites (lecture `vendeur_potentiels`), `attach*`
supprimées, caches `v5`/`top_10.v3` + TTL 26 h + réchauffage dans `vendeur:rebuild-potentiels`, `getStats`
byte-identique + `getTopVendeurs` déterministe (top-5 identiques), cold ~37 s → warm ~25 ms, prod vérifiée
(driver `database` partagé), doc + Journal à jour.

---

## 19. Fiche `OPT-V4` ✅ Traité — Module Vendeur, page `Acquereurs`

> Mesuré **et** implémenté le 2026-06-01 (skill `optimiser-page`). Stratégie A — réchauffage de cache.
> Jumeau structurel d'**OPT-VA (§12)** : le warm path (cache du jeu de base + filtres/pagination PHP) était
> déjà en place ; le résiduel à traiter était **uniquement le cold path** (build du blob). Tâche partie en
> ⬜ (non mesuré) → étape 1 d'abord.

### Mesures (étape 1) — chaque requête profilée séparément (PHP, cold + warm)

`VendeurController::acquereurs()` appelle `getAcquereurs($filters)` + `getDistinctFamilles()`. Vue par
défaut `year=2025`, `famille=''`, tri `count desc` (et `year=2024`, 2e vue par défaut sélectionnable) :

| Appel repo | COLD (build du blob) | WARM (lecture cache + tri/pagination PHP) |
|------------|---------------------:|------------------------------------------:|
| **`getAcquereurs`** (year 2025, défaut) | **12 174 ms** | **177 ms** (autres tris : 167–220 ms) |
| **`getAcquereurs`** (year 2024, défaut) | **12 312 ms** | **227 ms** (autres tris : 262–397 ms) |
| `getDistinctFamilles` | 61 ms | 2 ms (déjà caché sur `vendeur_potentiels` — OPT-V1) |

Le goulot est **exclusivement le COLD path de `getAcquereurs` (~12 s/an)**, subi à chaque expiration du
cache (TTL d'origine 1800 s) ou premier chargement. `getDistinctFamilles` est négligeable.

### Cause / pourquoi un index ne suffit pas

Le build agrège les acquéreurs en scannant **toutes les annonces `cession_fonds`** de l'année
(~43 972 lignes 2025 / 43 740 lignes 2024) : il lit `JSON_EXTRACT(bodacc_raw, '$.fields.listepersonnes')`
puis `json_decode` **par ligne en PHP** (le champ `listepersonnes` est une chaîne JSON **double-encodée** —
`JSON_EXTRACT` MySQL ne traverse pas ce boundary, d'où l'agrégation côté PHP). EXPLAIN : le filtre
`WHERE scan_year=2025 AND type_annonce='cession_fonds'` utilise déjà `bodacc_scan_year_type_idx`
(`type=ref`, ~81k lignes estimées) — **le coût n'est pas le filtre mais la lecture de la grosse colonne
JSON `bodacc_raw` pour 44k lignes + le `json_decode` PHP**. Aucun index ne réduit ce coût (on doit lire la
charge utile elle-même). Même profil qu'OPT-VA (LIKE non-indexable) → sortir le calcul (Stratégie A).

### Correctif appliqué (Stratégie A — cache warming) — 2026-06-01

1. **Migration du driver de cache `file` → `database`** (défaut). Le blob sérialisé fait **9,57 Mo**
   (37 614 acquéreurs) : il **tient** dans `cache.value` (MEDIUMTEXT 16 Mo) et reste sous
   `max_allowed_packet` (64 Mo) — vérifié. Cela **élimine la dette §9 Infra** (driver `file` = dossiers de
   cache créés en `root:root` par le scheduler, illisibles/non-écrasables par le web `www-data`) qui rendait
   le warming d'un cache `file` non trivial. Avec `database`, le store est partagé scheduler↔web → le cache
   réchauffé est immédiatement visible par le web (même garantie qu'OPT-R1/A1/R2). Clé `v2 → v3`.
   > **Note** : la doc antérieure (`PATTERNS.md §6`, `app/CLAUDE.md`, fiche §18) affirmait « driver `file`
   > obligatoire car blob > `max_allowed_packet` 64 Mo ». C'était **inexact** : 9,57 Mo < 16 Mo (MEDIUMTEXT)
   > < 64 Mo. La taille est par-année (≈ stable d'une année sur l'autre), pas cumulative → pas de dérive vers
   > 16 Mo. Doc corrigée en conséquence.
2. **Helper `acquereursCacheKey(int $year, string $famille, ?string $cessionType)`** — source de vérité unique
   de la clé, partagée par `getAcquereurs()` (lecture) et `warmAcquereurs()` (réchauffage). Évite que le warm
   préchauffe une autre clé que celle lue par le visiteur (même principe qu'OPT-C1 `normalizeAnalyseFilters`).
3. **`warmAcquereurs()`** (public, repo) : `Cache::forget` + recalcul des **vues par défaut** (`famille=''`)
   pour 2024 + 2025. **Commande `vendeur:warm-acquereurs`** (`WarmAcquereursCommand`, `set_time_limit(0)`,
   **~18,7 s en CLI** = 9,2 s + 9,3 s). Cron `bootstrap/app.php` **`everyThirtyMinutes()`**
   (`withoutOverlapping()->runInBackground()->onFailure(...)`). **TTL porté de 1800 s à 90 min**
   (`VendeurRepository::ACQUEREURS_TTL = 5400`, ≥ 3× l'intervalle) → le cold path ne réapparaît jamais entre
   deux warms, même si un cycle est manqué.
4. **Warm path inchangé** (cf. OPT-VA) : `getAcquereurs` lit le cache, applique les filtres runtime
   (`type_personne`/`departement`/`min_count`) + tri (`array_multisort`) + pagination (`array_slice`) en PHP,
   `in_db` lookup sur la page courante uniquement. Aucune régression — code identique, seul le **store** change.

> Cadence 30 min (comme OPT-R1/R2) : les acquéreurs (`cession_fonds` de `bodacc_scan`) ne changent qu'au
> `bodacc:scan` quotidien (11:00) + enrichissements → fraîcheur quasi-quotidienne. 30 min suffit largement et
> évite de recomputer un build de ~12 s/an trop souvent. L'année 2024 est de facto figée (pas de nouvelles
> annonces 2024) ; on la réchauffe quand même (coût ~9 s, vue sélectionnable).

### Limite assumée — vues filtrées par famille

Seules les **vues par défaut** (`famille=''`, 2024 + 2025) sont réchauffées. Sélectionner une famille NAF
dans le filtre déclenche une clé de cache distincte (`md5($famille)`) → cold ~12 s au premier accès, puis warm
30 min. Limite identique à OPT-C1/V2 (vues filtrées interactives non préchauffées). Le filtre `famille` est
l'unique dimension qui change la clé (`type_personne`/`departement`/`min_count` sont post-cache, en PHP) →
surface de cold restreinte.

### Identité des résultats (vérifiée vs l'ancienne implémentation)

**Byte-identique** — fingerprints capturés AVANT (driver `file`, clé `v2`) puis APRÈS (driver `database`,
clé `v3`) : pour **2024 ET 2025** × **3 tris** (`count desc`, `nom asc`, `derniere_acquisition desc`), `total`
(37 614 / 37 201) **et** `md5` de la page 1 sont **identiques**. La Stratégie A ne touche ni la requête ni
l'agrégation PHP — seul le store de cache change.

**Résultat vérifié :** cold confirmé ~12 s/an ; warm read en process frais (simulant le web) **~150–220 ms**
(year 2025, blob 9,57 Mo ; year 2024 ~77–155 ms). Premier chargement utilisateur < 300 ms garanti tant que le
cron tourne (cible §8 atteinte). Le warm reste du même ordre que l'ancien driver `file` (177–227 ms).

### Prod / déploiement (même garantie qu'OPT-R1 §16 / OPT-A1 §15)

- **Driver `CACHE_STORE=database`** : le cache vit dans la table MySQL `cache`, partagée par les conteneurs
  scheduler + web → le cache réchauffé par le cron 30 min est immédiatement visible par le web, sans volume
  partagé. **C'est précisément ce qui rendait Stratégie A délicate avec l'ancien driver `file`** (cron `root`
  vs web `www-data`, dette §9 Infra) ; la migration `file → database` résout ce risque à la racine.
- **Volumétrie** : blob 9,57 Mo/an (vues par défaut) en MEDIUMTEXT 16 Mo → ~60 % d'utilisation, marge stable
  (taille par-année, non cumulative). Lecture web du blob ~150–220 ms (transfert socket + `unserialize`),
  acceptable (< 300 ms). Si la volumétrie devait un jour approcher 16 Mo : passer en Stratégie B (table
  `acquereurs_stats`, lecture SQL filtrée → ~10 ms, indépendant du volume).
- **Scheduler prod** (`php artisan schedule:work`) déclenche `everyThirtyMinutes()` exactement comme en local.
  Aucune action de déploiement : cron versionné dans `bootstrap/app.php`, **aucune migration de schéma**.

**Terminé** : DoD §8 cochée — cache `file`→`database` + helper `acquereursCacheKey()` + `warmAcquereurs()`,
commande `vendeur:warm-acquereurs` + cron 30 min, TTL 90 min, clé `v2→v3`, fingerprint identique (2024+2025),
cold ~12 s/an → warm ~150–220 ms, prod vérifiée (driver `database` partagé, risque permissions `file`
éliminé), doc + Journal à jour.

---

## 20. Fiche `OPT-C2` ✅ Traité — Module Cessions, pages `Synthèse Marché` + `Comparaison`

> Mesuré **et** implémenté le 2026-06-01 (skill `optimiser-page`). Tâche partie en ⬜ (non mesuré) →
> étape 1 d'abord. **Stratégie A — réchauffage de cache** (jumeau structurel d'OPT-C1 §14 : même domaine
> Module Cessions, mêmes goulots `bodacc_scan` cession_fonds + CASE WHEN famille non-indexable, daily warm).

### Mesures (étape 1) — chaque méthode profilée séparément (PHP, cold + warm)

**Page Synthèse Marché** (`SyntheseController::index` → `getSyntheseData`), vue par défaut `year=0` :

| Appel repo | COLD | WARM | Cache d'origine |
|------------|-----:|-----:|-----------------|
| `computeStats(0)` | **13 274 ms** | 2–5 ms | cachée `module_cessions_synthese_0` (TTL 3600 s) |
| **`getCarte(year=0)`** | **~12 000 ms à CHAQUE requête** | — | **NON cachée** |
| `getTopAcquereursByVolume(0)` | 69 ms | 2 ms | cachée (TTL 3600 s) |
| `computeStats(2025)` | 11 266 ms | 1 ms | idem |
| `getCarte(year=2025)` | ~1 100 ms/req | — | NON cachée |

**Page Comparaison** (`ComparaisonController::page`), vue par défaut mode global, paire 2024/2025 — **tout non caché** :

| Appel | run1 | run2 |
|-------|-----:|-----:|
| `getAvailableYears` | 2 ms | 3 ms |
| `computeAllYearsKpis` | 244 ms | 142 ms |
| **`computeAllYearsMensuel`** | **4 584 ms** | **5 794 ms** |
| `computeKpis` | 121 ms | 75 ms |
| `computeMensuel` | 244 ms | 113 ms |
| **`computeSecteurs`** | **6 048 ms** | **6 760 ms** |
| **Total page** | **~11–13 s à CHAQUE requête** | |

**Lecture des goulots :** Synthèse subissait ~12 s/req via `getCarte` **non caché** (même quand `computeStats`
était warm) + ~26 s au premier chargement. Comparaison était **intégralement non cachée** → ~11–13 s à chaque
requête (dominée par `computeSecteurs` 6 s + `computeAllYearsMensuel` 5 s).

### Étape 2 — INDEXER : testé, rejeté (comme OPT-C1/R1/R2/V4)

EXPLAIN des 4 agrégations : toutes choisissent un index mono-colonne `type_annonce` (`bodacc_scan_2025_type_annonce_index`)
+ lookup PK + `Using where; Using temporary` (jamais index-only). Le plus lourd, `getCarte` (year=0, ~12 s),
lit `code_postal` + `code_naf`.

**Hypothèse testée** — index couvrant `(type_annonce, code_postal, code_naf)` : EXPLAIN passe à `range` +
**`Using index`** (index-only, plus de lookup PK). **Mais le temps ne bouge pas (~12 s).** Le coût dominant
n'est pas la lecture des lignes mais le **CASE WHEN famille** (`$familleSql`, non-indexable) évalué par ligne
+ la **table temporaire** du `GROUP BY LEFT(code_postal,2)`/famille sur 289 k lignes. → **index non ajouté**
(guard-rail §0 : ne pas alourdir les écritures de `bodacc_scan`, table chaude des crons, pour 0 gain).
Conclusion identique à OPT-C1 : dataset volumineux + multi-dimensionnel + expression non-indexable → sortir le calcul.

### Étape 3 — SORTIR LE CALCUL (Stratégie A — réchauffage de cache)

1. **Calcul + cache déplacés des contrôleurs vers `CessionsRepository`** (PATTERNS.md §1/§2 — zéro agrégation
   dans le controller) :
   - **Synthèse** — `getSyntheseData(int $year)` compose `getSyntheseStats` (= ex-`computeStats`, clé inchangée
     `module_cessions_synthese_{year}`, **partagée avec `StatsController::page`/`vueEnsemble`**), `getSyntheseCarte`
     (enveloppe `getCarte(['year'=>…])` non caché dans un `Cache::remember` `module_cessions_synthese_carte.v1.{year}`)
     et `getTopAcquereursByVolume` (déjà caché). `SyntheseController::index()`/`stats()` délèguent ;
     `StatsController::page()` appelle `getSyntheseStats` (injection `CessionsRepository`).
   - **Comparaison** — `getComparaisonAvailableYears()` (cache léger), `getComparaisonAllYearsData($years)`
     (vue globale **indépendante de la paire** → cache propre `module_cessions_comparaison_allyears.v1`, réutilisé
     pour toute paire → pas de recalcul des 5 s `computeAllYearsMensuel` à chaque switch de paire) et
     `getComparaisonPairData($a,$b)` (cache **par paire** `module_cessions_comparaison_pair.v1.{a}_{b}`).
     `page()` + endpoints JSON `kpis()`/`mensuel()`/`secteurs()` délèguent (les endpoints gagnent le cache au passage).
     Les méthodes `computeKpis/Mensuel/Secteurs/AllYears*`/`isPartialYear`/`getAvailableYears` **déplacées dans le
     repo** ; `NafService`/`$familleSql` retirés du controller. Les endpoints de réconciliation (`stats`/`sousTypes`/
     `export` + `buildFilteredQuery`) **restent** dans le controller (interactifs, filtrés, hors chargement de page).
2. **Commande `cessions:warm-marche`** (`WarmMarcheCommand`, `set_time_limit(0)`) : `Cache::forget` + recalcul
   de Synthèse (`year=0` + `2022..2025`) + Comparaison (vue globale + paire des 2 années récentes). **~71 s en CLI.**
3. **Cron `bootstrap/app.php` — `dailyAt('11:50')`** (juste après `cessions:warm-analyse` 11:45 ; après `bodacc:scan`
   11:00 + `valuation` 01:00), `withoutOverlapping(1800)->runInBackground()`. **TTL porté de 3600 s à 26 h**
   (`CessionsRepository::MARCHE_CACHE_TTL = 93600`, ≥ 2× l'intervalle quotidien) → le cold path ne réapparaît
   jamais entre deux warms. Même cadence/justification qu'OPT-C1 (données = `cession_fonds`, changent une fois/jour).

### Identité des résultats (vérifiée vs l'ancienne implémentation)

**Byte-identique** — fingerprints md5 comparés entre l'**ancien code récupéré depuis git HEAD** (classes
`SyntheseControllerOLD`/`ComparaisonControllerOLD` renommées, méthodes privées appelées par réflexion) et le
nouveau repo : `synthese stats` (year=0 **et** 2025), `available_years`, `all_years_kpis`, `all_years_mensuel`,
et les paires **2024/2025** (défaut) **+ 2022/2023** (≥1 année, couvre mode compare) — `kpis`/`mensuel`/`secteurs` —
**toutes IDENTIQUES**. `getSyntheseCarte` == `getCarte` direct (simple wrapping). Le code agrégé a été déplacé
**verbatim** ; seul changement : `$this->familleSql`/`$familleSqlJoin` (withDot:false) des contrôleurs → variantes
`$this->familleSqlNoDot`/`$familleSqlJoinNoDot` du repo (= **mêmes** `buildFamilleSQL(..., withDot:false)`).

> ⚠️ **Quirk préexistant préservé.** Les deux contrôleurs construisaient leur CASE WHEN famille avec `withDot:false`
> (≠ AnalyseSectorielle qui utilise `withDot:true` depuis le fix 2026-05-04). `withDot:false` classe une partie des
> codes NAF (point dans `bodacc_scan.code_naf`, ex. `56.10A`) en « Autres / Non classé ». C'est le comportement
> **affiché actuellement** par Synthèse top_secteurs/valeur_par_secteur et Comparaison secteurs. Il est **conservé
> tel quel** (variantes `*NoDot` dédiées) pour préserver l'identité — le « corriger » changerait les répartitions
> sectorielles, ce qui sort du périmètre d'une optimisation. À traiter séparément si souhaité.

**Résultat vérifié :** cold confirmé (warm CLI ~71 s) ; warm read `getSyntheseData(0)` 4–80 ms (1ère désérialisation
du blob carte), `getSyntheseData(2025)` 3–6 ms, Comparaison (global + paire) ~2 ms. Props Inertia inchangées
(Synthèse : stats/carte/acquereurs/year ; Comparaison : 9 props ; Dashboard StatsController : vue_ensemble/synthese/year).
Premier chargement utilisateur < 300 ms garanti tant que le cron tourne.

### Limite assumée — vues filtrées interactives

Seules les **vues par défaut** sont réchauffées : Synthèse `year=0` + chaque année (toutes couvertes) ; Comparaison
mode global + paire des 2 années récentes. Sélectionner une **autre paire** sur Comparaison déclenche une clé de
cache distincte (`module_cessions_comparaison_pair.v1.{a}_{b}`) → cold ~6 s au premier accès, puis warm 26 h
(la vue globale `all_years_*`, identique pour toute paire, reste warm). Limite identique à OPT-C1/V4.

### Prod / déploiement (même garantie qu'OPT-C1 §14 / OPT-R1 §16)

- **Driver `CACHE_STORE=database`** : cache dans la table MySQL `cache`, partagée scheduler↔web → le cache réchauffé
  par le cron 11:50 est immédiatement visible par le web. Le piège permissions `root`/`www-data` (dette §9 Infra) ne
  concerne que le driver `file` — inapplicable. Volumétrie : petits blobs (stats + carte ~100 dépts + séries mensuelles)
  ≪ `max_allowed_packet` → `database` convient.
- **Scheduler prod** (`php artisan schedule:work`) déclenche `dailyAt('11:50')` exactement comme en local. Aucune
  action de déploiement : cron versionné dans `bootstrap/app.php`, **aucune migration de schéma** (index rejeté).
- **Invalidation après scoring/valuation de nuit** : `module_cessions_synthese_*` dépend de `company_valuations`
  (valeur_marche). Non inclus dans `ALL_SCORE_DEPENDENT` → reste sur l'ancienne valeur jusqu'au warm de 11:50
  (≤ ~24 h). Les figures valuation croissent lentement → impact négligeable (cohérent OPT-V3 §18).

**Terminé** : DoD §8 cochée — 6 méthodes repo (Synthèse) + 6 (Comparaison) + commande `cessions:warm-marche` + cron
11:50 + TTL 26 h, index testé & rejeté (0 gain), fingerprint byte-identique (year=0/2025/all-years/2 paires), quirk
`withDot:false` préservé, cold ~26 s/~13 s → warm ~2–80 ms, prod vérifiée (driver `database`), doc + Journal à jour.

---

## 21. Fiche `OPT-Carte` ✅ Traité — Carte d'accueil (`/`)

> Mesuré **et** implémenté le 2026-06-02. **Stratégie A — réchauffage de cache** (jumeau structurel d'OPT-R1 §16 /
> OPT-R2 §17 : page d'accueil, agrégations déjà cachées, calcul < 1 s en CLI, fraîcheur « quelques minutes » OK).

### Contexte

Nouvelle page d'accueil cartographique (`CarteController` → page Inertia `Carte`). Assemble **3 couches** agrégées
par `(département × famille)` :
- **opportunités scorées** — `AnalyticsRepository::getCarteOpportunites()` (cache `CARTE_OPPORTUNITES`) ;
- **vendeurs** — `VendeurRepository::getVendeursByDeptFamille()` (cache `CARTE_VENDEURS`) ;
- **annonces** — couche légère (~9 ms), non réchauffée.

La prop `tableData` (toggle « Tableau ») est en **`Inertia::optional()`** : calculée uniquement lors d'un partial
reload explicite `only:['tableData']` (ouverture du tableau / changement de couche / filtre / pagination), **jamais
au chargement initial**. Elle réutilise `CompanyRepository::getPaginatedOpportunities()` /
`VendeurRepository::getVendeursPotentiels()` / `VendeurRepository::getListings()` selon la couche active, mappées en
shape uniforme `{siren, name, location, score, level, url, external?, badge?}`. → hors périmètre du chargement de page,
non concernée par le warming.

### Mesures (étape 1)

| Couche (cache) | COLD | WARM |
|----------------|-----:|-----:|
| `getCarteOpportunites` (`CARTE_OPPORTUNITES`) | **~357 ms** | ~ms |
| `getVendeursByDeptFamille` (`CARTE_VENDEURS`) | **~133 ms** | ~ms |
| annonces | ~9 ms | ~9 ms |
| **Total premier chargement** | **~500 ms** | **~16 ms** |

Les deux couches lourdes sont des **agrégations `dept × famille`** déjà derrière `Cache::remember` ; seul le **cold
path** (premier chargement / expiration de cache) s'exécutait dans la requête HTTP de l'utilisateur.

### Étape 2 — INDEXER

Non requis : le cold (~500 ms) est déjà sous le seuil critique, et le calcul rentre largement en CLI. Pas de goulot
intrinsèque justifiant un index supplémentaire (cf. guard-rail §0 : ne pas alourdir les écritures sans gain mesuré).

### Étape 3 — SORTIR LE CALCUL (Stratégie A — réchauffage de cache)

1. **Commande `carte:warm`** (`WarmCarteCommand`, `set_time_limit(0)`) : `Cache::forget` des 2 clés
   (`CARTE_OPPORTUNITES` + `CARTE_VENDEURS`) + recalcul `getCarteOpportunites()` + `getVendeursByDeptFamille()`
   (repeuplent via le `Cache::remember` interne). **~0,5 s en CLI.** Aucune option. La couche annonces (~9 ms) n'est
   pas réchauffée (négligeable).
2. **Cron `bootstrap/app.php` — `everyThirtyMinutes()`** (`->timezone('Europe/Paris')->withoutOverlapping()->runInBackground()`).
   **TTL porté à 90 min** (`CacheKeys::CARTE_TTL`, ≥ 3× l'intervalle) → le cold path ne réapparaît jamais entre deux
   warms. Même cadence/justification qu'OPT-R1/R2 (page d'accueil, données changent en continu).

### Identité des résultats

Le warming ne change que le **moment** du calcul, pas son résultat — fingerprint identique avant/après (les caches
sont repeuplés par les **mêmes** méthodes). `tableData` (`Inertia::optional()`) est inchangée : elle n'est ni cachée
ni réchauffée (calcul à la demande sur partial reload).

### Prod / déploiement (même garantie qu'OPT-R1 §16 / OPT-R2 §17)

- **Driver `CACHE_STORE=database`** : caches dans la table MySQL `cache`, partagée scheduler↔web → le cache réchauffé
  par le cron 30 min est immédiatement visible par le web. Petits blobs (agrégats `dept × famille`) ≪ `max_allowed_packet`
  → `database` convient ; le piège permissions `root`/`www-data` du driver `file` (dette §9 Infra) ne s'applique pas.
- **Scheduler prod** (`php artisan schedule:work`) déclenche `everyThirtyMinutes()` exactement comme en local. Aucune
  action de déploiement : cron versionné dans `bootstrap/app.php`, **aucune migration de schéma**.

**Terminé** : DoD §8 cochée — commande `carte:warm` + cron 30 min + TTL 90 min, fingerprint identique, cold ~500 ms →
warm ~16 ms, `tableData` en `Inertia::optional()` (hors chargement initial), doc + Journal à jour.

---

## 22. Fiche `OPT-EA1` ✅ Traité — Module « Entreprises actives » (`/entreprises-actives`)

Page de référence du marché INSEE : **4 318 205 lignes**, filtres secteur / département / taille /
catégorie / code NAF, recherche texte, 6 colonnes triables, pagination.

⚠️ **Particularité : aucune stratégie de cache n'était pertinente.** Cette page n'agrège rien —
elle lit, filtre et trie. Ni la Stratégie A (réchauffage) ni la B (table précalculée) ne
s'appliquent : il n'y avait rien à précalculer, seulement des index à rendre *utilisables*.
C'est un cas d'**étape 2 pure**, le premier du backlog.

### Mesures (étape 1) — buffer pool 4 Go

| Cas | Avant | Après |
|-----|------:|------:|
| **Chargement de la page (HTTP complet)** | — | **47 ms** |
| Tri par secteur, sans filtre | 6 206 ms | **1 ms** |
| Tri par nom, sans filtre | 5 665 ms | **2 ms** |
| Tri par effectif, sans filtre | 4 524 ms | **2 ms** |
| Tri par nom + département | 1 341 ms | **75 ms** |
| Filtre catégorie (ETI) | 2 288 ms | **15 ms** |
| Filtre code NAF | 2 034 ms | **16 ms** |
| Filtre secteur | 323 ms | **93 ms** |
| Filtre département | 127 ms | **77 ms** |
| Dernière page atteignable | 28 250 ms (page 10 000) | **67 ms** (page 2 000) |

### Correctifs (étape 2 — index seuls)

1. **Départage sur la clé primaire.** `SireneRepository::applySort` : `orderBy('siren', $dir)` →
   `orderBy('id', $dir)`. InnoDB glisse la PK dans chaque index secondaire ; `siren`, lui, n'y est
   pas. Mesuré isolément, index déjà présent : **2 793 ms → 1 ms**.
   → nouvelle **Technique 8** dans `PATTERNS.md` §6.
2. **Gardes « valeurs manquantes en fin » retirées** sur `raison_sociale` et `famille`, mesurées
   **remplies à 100,00 %** : elles ne protégeaient de rien et annulaient tout index (Technique 6).
   `ville` (21,9 % de vides) et `forme_juridique` (0,48 %) les conservent.
3. **Migration `2026_08_14_000004`** — 52 s de construction, ~280 Mo :
   `(date_creation, siren)` → `(date_creation)` · `(raison_sociale)` · `(famille)` ·
   `(categorie_entreprise, date_creation)`.
4. **Filtre NAF : normaliser la SAISIE, pas la colonne.** `REPLACE(code_naf, '.', '') LIKE ?`
   n'est pas indexable et sa seule présence dans le `OR` faisait renoncer MySQL à l'index.
   `code_naf` étant toujours stocké `DD.DDX`, remettre le point dans la saisie (`6201` → `62.01`)
   suffit. **2 034 → 16 ms.** ⚠️ `CompanyRepository` et `VendeurRepository` portent encore l'ancien
   motif — même gain possible s'ils deviennent un jour un point chaud.
5. **Plafond de pagination 10 000 → 2 000 pages**, choisi sur mesure : page 1 000 = 25 ms,
   page 2 000 = 55 ms, page 10 000 = 3 449 ms. Même valeur que `CessionEntreprisesRequest`.

### Index testé puis REJETÉ

`(effectif_approx, date_creation)` pour le filtre par taille : l'optimiseur continue de préférer
l'index de date (856 ms), et l'index ne devient utile qu'avec un `FORCE INDEX` (340 ms).
Un indice figé dans la requête est fragile — index **supprimé**, filtre laissé à ~1,2 s.

### Limites assumées

| Cas | Coût | Pourquoi on n'y touche pas |
|-----|-----:|----------------------------|
| Recherche texte | 1,8 s | `LIKE '%…%'` n'est pas indexable. Un index `FULLTEXT` changerait la sémantique de recherche — décision de conception, pas d'optimisation |
| Tri par ville | 5,2 s | 21,9 % de valeurs manquantes → la garde est nécessaire, et elle annule l'index (Technique 6). ⚠️ Ce taux tombera à ~2 % après le réimport corrigé des sièges, mais la garde restera |
| Filtre par taille | 1,2 s | Le filtre et le tri par défaut sont **anti-corrélés** : les entreprises récentes n'ont presque jamais de salariés déclarés, MySQL descend donc très loin dans l'index de date avant de trouver 25 lignes |

**Terminé** : DoD §8 cochée — aucune commande ni cron ajoutés (inutiles ici), chargement HTTP
mesuré à **47 ms**, aucune régression fonctionnelle (mêmes totaux, le départage ne change que
l'ordre des ex-aequo), doc + Journal + `PATTERNS.md` Technique 8 à jour.

---

## 23. Fiche `OPT-V5` ✅ Traité — Module Vendeur > Analyse, courbe mensuelle filtrée

### Contexte

Le chantier « qualification patrimoniale » (ADR-006) a ajouté une jointure sur `vendeur_potentiels`
dans `VendeurRepository::getSignauxMensuel()`, pour que la courbe cesse de contredire les KPI
affichés au-dessus d'elle. L'audit de pré-production a signalé un ×10 sur cette méthode.

### Mesures (étape 1) — et la première leçon

⚠️ **Le ×10 annoncé n'existait pas : il avait été mesuré à FROID.** Reprise en profilage MySQL,
3 exécutions entrelacées, buffer pool chaud :

| Forme | Warm |
|-------|-----:|
| `JOIN vendeur_potentiels` (retenue) | **0,66–0,70 s** |
| `IN (SELECT siren …)` | 0,67–0,70 s |
| `EXISTS (…)` | 0,82 s |
| `STRAIGHT_JOIN` (forcer `bodacc_scan` en tête) | **1,31–1,38 s** — pire, l'optimiseur retombe sur `type_annonce` seul (511 383 lignes) |
| Témoin sans filtre patrimonial | 0,25 s |

Les trois premières formes rendent le **même plan** et le même résultat (54 038 annonces, 13 mois).
La première mesure à froid donnait 2,12 s pour le JOIN contre 0,74 s pour le `IN` — un écart
entièrement imputable au buffer pool. **Toujours mesurer trois fois, entrelacé.**

### La vraie trouvaille : un 500, pas une lenteur

Le profilage a fait apparaître ce que la mesure de la vue par défaut ne pouvait pas montrer :

```
SQLSTATE[23000]: Column 'code_naf' in where clause is ambiguous
```

`bodacc_scan` **et** `vendeur_potentiels` portent une colonne `code_naf`. Depuis que la seconde est
jointe, le `CASE WHEN` de `buildFamilleSQL('code_naf')` est ambigu : **la page Analyse filtrée par
famille renvoyait un 500**. Jamais vu, parce que la vue par défaut (`famille=''`) n'applique pas ce
filtre — et c'est la seule que le réchauffage nocturne exerce.

### Correctif (étape 2) — lire la famille au lieu de la recalculer

Qualifier la colonne (`bodacc_scan.code_naf`) corrigeait le 500. Mais `vp` est **déjà jointe** et
porte `famille` précalculée : la lire est meilleur sur les trois plans.

| | `CASE WHEN` sur `bodacc_scan.code_naf` | `vp.famille` |
|---|---:|---:|
| Temps (3 runs) | 0,398 / 0,421 / 0,471 s | **0,045 / 0,056 / 0,071 s** |
| Annonces (`btp_construction`) | 2 805 | **3 032** |

⚠️ **Les 227 annonces d'écart (8 %) ne sont pas un détail** : la famille d'une ANNONCE n'est pas
celle du SIREN (`vendeur_potentiels.famille` vient d'un `MAX(code_naf)` sur toutes ses annonces).
La courbe mesurait donc une population différente des KPI de la même page — le même défaut que le
taux de couverture corrigé dans le même chantier.

### Résultat (étape 4)

| Vue | Avant | Après |
|-----|------:|------:|
| `getSignauxMensuel` filtrée par famille | **500** (et ~455 ms une fois le 500 corrigé) | **35–88 ms** |
| Page Analyse complète, filtrée, à froid | — | **384 ms** |
| Vue par défaut (réchauffée par `vendeur:rebuild-potentiels`) | 0,70 s cold / 2 ms warm | inchangée |

### Étape 3 non nécessaire

Aucun réchauffage supplémentaire : à 35–88 ms, une vue filtrée n'a plus de cold path à masquer.
Réchauffer les 25 familles × 3 fenêtres (75 clés) aurait ajouté des minutes au cron de 00h45 pour
une vue rarement filtrée — et n'aurait rien réglé du 500.

**Terminé** : aucun index ajouté (aucun ne servait), aucune commande ni cron, résultats vérifiés
identiques sur la vue par défaut (54 038 annonces, 13 points).

---

## 24. Fiche `OPT-C3` ✅ Traité — Analyse Sectorielle **filtrée par secteur**

### Contexte

`OPT-C1` a réglé la vue par DÉFAUT (~97 s → ~2–37 ms warm) via `cessions:warm-analyse`. Mais ce
réchauffage ne couvre que les vues **sans filtre** — limite écrite en commentaire dans la commande,
jamais chiffrée. Découvert en vérifiant le chantier NAF : la première visite d'un secteur, quel
qu'il soit, coûtait **20 à 30 s**, une fois par (famille × année) et par fenêtre de TTL de 26 h.

### Mesures (étape 1)

Profilage panneau par panneau (`DB::listen`, buffer pool froid) sur `?famille=sante_pharmacie` :

| Panneau | Total | Requêtes |
|---------|------:|---------:|
| **`secteurs`** | **30 873 ms** | 7 |
| `age_dirigeants` | 5 726 ms | 5 |
| `naf_codes` | 3 812 ms | 4 |
| `carte` | 3 779 ms | 2 |
| `mensuel` | 2 746 ms | 1 |
| **TOTAL** | **46 936 ms** | 19 |

⚠️ Les 46,9 s du profil et les 20–30 s mesurées en HTTP décrivent la même page : l'écart est le
**buffer pool**. Ne pas comparer un profil CLI à froid avec un chronomètre HTTP.

### La trouvaille : le panneau le plus lourd ne dépend pas du filtre

`getSecteurs()` passe par `buildBaseQuery()`, qui lit `year`, `type_acte`, `departement`,
`date_min`, `date_max`, `cession_type` — **jamais `famille`**. Son résultat est donc identique pour
les 25 secteurs, vérifié par `md5` sur `logiciel_it`, `btp_construction` et l'absence de filtre :
**IDENTIQUE**, 25 lignes, 191 364 cessions.

Il était pourtant enfermé dans la clé de page, qui porte la famille : **recalculé 25 fois par
année pour le même tableau**, soit 66 % du coût de chaque vue filtrée.

### Étape 2 — INDEXER : écartée, mesures à l'appui

Les 19 requêtes lentes partagent le `LEFT JOIN` de déduplication
(`SELECT siren, prix_cession, MIN(id) … GROUP BY siren, prix_cession`). `EXPLAIN` montre
`Using temporary` sur 406 880 lignes — tentant. **Mais la sous-requête seule ne coûte que ~1 s**
(mesurée deux fois : 1,11 s puis 0,91 s) : le poids est dans la **jointure**, qu'un index sur la
dérivée ne réduit pas. Aucun index ajouté — `bodacc_scan` en porte déjà 24 et absorbe le scan
nocturne.

### Étape 3 — SORTIR LE CALCUL (cache partagé)

`CacheKeys::cessionsSecteurs()` retire délibérément `famille` de la clé. Conséquence gratuite :
`cessions:warm-analyse`, qui ne calculait que les vues sans filtre, **remplit désormais aussi le
panneau le plus lourd des vues filtrées**.

⚠️ **Le piège que la vérification a levé** : le warm ne vidait que la clé de page. Il aurait donc
servi un « Top secteurs » **périmé jusqu'à 26 h** tout en affichant « OK » chaque nuit — le motif
exact des `Cache::forget` pointant une clé morte, déjà documenté au `CLAUDE.md` racine. Les DEUX
clés sont maintenant purgées. Vérifié en empoisonnant volontairement le cache partagé : le warm
l'a bien purgé.

### Résultat (étape 4)

Trois passes **entrelacées** (clé partagée absente / présente), même famille, même buffer pool :

| Passe | Sans partage | Avec partage |
|-------|-------------:|-------------:|
| 1 | 38,85 s | **8,00 s** |
| 2 | 26,35 s | **7,78 s** |
| 3 | 22,47 s | **7,11 s** |

Médiane **26,4 s → 7,8 s** (~3,4×). Warm inchangé (~30 ms).

⚠️ **La cible de 300 ms n'est PAS atteinte** et ne l'est pas avec ce seul levier : les quatre
panneaux restants coûtent ~7 s à froid, chacun repayant la jointure de déduplication. Les
réchauffer supposerait 150 clés (6 années × 25 familles) — le warm passerait de ~167 s à des
dizaines de minutes. Limite assumée, à rouvrir si les vues filtrées deviennent un usage courant.

### Identité des résultats

25 lignes, **191 364 cessions**, valeurs inchangées avant/après.

⚠️ Chiffres dépendants du volume local (1,3 M lignes `bodacc_scan`) et du buffer pool de 4 Go.

