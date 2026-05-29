# OPTIMISATION.md — Plan d'optimisation des temps de chargement

> Objectif : éliminer les pages lentes au premier chargement, alors que le volume de données
> ne cesse de croître (companies 230k, bodacc_scan 1,12M, vendeur_scores 178k…).
>
> Ce document décrit **la méthode**, **les deux stratégies de fond** (réchauffage de cache et
> précalcul), l'**inventaire priorisé des pages à traiter**, et des **templates copiables**.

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

## 7. Inventaire priorisé des pages à traiter

> À compléter au fur et à mesure. Pour chaque page : **mesurer d'abord** (étape 1), puis choisir A ou B.
> Statuts : ⬜ à faire · 🔬 mesuré · ✅ traité

| Prio | Page / Endpoint | Service/Repository | Stratégie probable | Statut |
|------|-----------------|--------------------|--------------------|--------|
| 🔴 1 | `/admin` (cold path résiduel ~13 s) | `AdminStatusService` | A (warm + TTL 600 s) | 🔬 indexé, warming à faire |
| 🔴 2 | `Dashboard` (`/`) | `DashboardController` + `CompanyRepository` | A puis B si > 30 s | ⬜ |
| 🔴 3 | `Analytics` | `AnalyticsController` + `AnalyticsRepository` | A/B (carte + distributions) | ⬜ |
| 🟠 4 | Module Vendeur — `Dashboard` | `VendeurController::page` + `VendeurRepository::getStats/getTopVendeurs` | A (cache file 30 min existant) | ⬜ |
| 🟠 5 | Module Vendeur — `Analyse` | `VendeurRepository::getAnalyseAggregates` | A (cache existant) / B | ⬜ |
| 🟠 6 | Module Vendeur — `Acquereurs` / `Vendeurs` | `VendeurRepository` (cache file) | A | ⬜ |
| 🟡 7 | Module Cessions — `AnalyseSectorielle` | `CessionsRepository` (cache `v5` par filtres) | A | ⬜ |
| 🟡 8 | Module Cessions — `Synthese` / `Comparaison` | `SyntheseController` / `ComparaisonController` | A/B | ⬜ |

**Méthode d'attaque recommandée :** descendre la liste par priorité. Pour chacune, lancer l'étape 1
(profilage SQL), reporter les temps dans le Journal ci-dessous, appliquer index → A → B selon le cas.

---

## 8. Checklist par page

- [ ] Profiler chaque requête de la page (étape 1) — identifier le goulot réel
- [ ] `EXPLAIN` le goulot → ajouter/corriger les index couvrants si besoin (étape 2), re-mesurer
- [ ] Si calcul résiduel > ~1 s : sortir le calcul de la requête HTTP (A ou B, §3)
- [ ] Stratégie A : commande `*:warm` + TTL ≥ 2× intervalle + planification `bootstrap/app.php`
- [ ] Stratégie B : migration table stats + commande `stats:rebuild` chaînée après les crons + refacto repo
- [ ] Vérifier cold + warm, viser premier chargement < 300 ms
- [ ] Mettre à jour la doc : `CLAUDE.md` concerné + Journal ci-dessous

---

## 9. Journal des optimisations

| Date | Page | Avant | Après | Technique |
|------|------|-------|-------|-----------|
| 2026-05-29 | `/admin` — `fetchBodaccScanAggregates` | 701 s | 8,3 s | Index couvrants `(col, siren)` (migration `2026_05_29_000001`) |
| 2026-05-29 | `/admin` — `getStatus()` global | >700 s (timeout, jamais caché) | 13,3 s cold / 13 ms warm | + cache désormais peuplable |

---

> Référence transverse : `PATTERNS.md` §6 (agrégation SQL en une passe). Ce fichier en est le
> prolongement opérationnel : §6 dit *comment écrire la requête*, OPTIMISATION.md dit *où l'exécuter*
> (jamais dans la requête HTTP quand elle est lourde).
