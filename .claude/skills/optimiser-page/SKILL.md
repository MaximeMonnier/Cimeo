---
name: optimiser-page
description: >
  Optimise les temps de chargement d'une page/endpoint lent de la plateforme M&A (Cimeo).
  À utiliser quand l'utilisateur signale qu'une page est lente, veut optimiser les requêtes SQL
  d'une page, réduire un temps de chargement, ou diagnostiquer un cache/agrégation lent.
  Exemples de déclenchement : "la page X est lente", "optimise les requêtes du Dashboard",
  "le premier chargement de /admin prend 10s", "pourquoi Analytics rame". Applique la méthode
  mesurer → indexer → sortir le calcul de la requête HTTP → vérifier, documentée dans OPTIMISATION.md.
---

# Optimiser une page lente — Cimeo

Méthode répétable pour rendre une page rapide **au premier chargement**, même quand les tables
grossissent. Principe directeur : **aucune agrégation lourde ne doit s'exécuter pendant une requête HTTP.**
Lire `OPTIMISATION.md` (méthode complète) et `PATTERNS.md §6` (écriture des requêtes) avant d'agir.

## Entrée attendue
Le nom d'une page React (`resources/js/pages/…`), une route, ou un endpoint. Si ambigu, demander
à l'utilisateur quelle page exactement et à quel point elle est lente (premier vs Nème chargement).

## Procédure — suivre les étapes DANS L'ORDRE

### Étape 0 — Localiser le code
1. Trouver la route → le Controller → la méthode appelée.
2. Lister les Services/Repositories appelés et **chaque requête SQL** qu'ils exécutent
   (méthodes du Repository, `Cache::remember`, requêtes live hors cache).
3. Repérer si la page est déjà cachée (clé `CacheKeys`, TTL) et ce qui est hors cache.

### Étape 1 — MESURER (jamais sauter)
Ne pas deviner. Chronométrer **chaque requête séparément**. Outil le plus fiable — profilage MySQL :

```bash
cat > /tmp/prof.sql <<'SQL'
SET profiling = 1;
SET profiling_history_size = 50;
-- coller ici chaque requête de la page, une par une (remplacer les binds par des valeurs)
SHOW PROFILES;
SQL
docker cp /tmp/prof.sql laravel-inertia-db:/tmp/prof.sql
docker-compose exec -T db sh -c 'mysql -uroot -proot laravel -t < /tmp/prof.sql' 2>&1 | grep -v "Using a password"
```

> ⚠️ Pièges vécus :
> - Les requêtes lentes peuvent dépasser plusieurs **minutes** : lancer en arrière-plan, et si une
>   requête bloque, `KILL QUERY <id>` (trouver l'id via `SELECT ID,TIME,INFO FROM information_schema.PROCESSLIST WHERE COMMAND='Query'`).
> - `tinker --execute` bufferise sa sortie — préférer le client MySQL pour les timings, ou écrire
>   dans un fichier de log côté PHP.
> - Premier run = buffer pool froid (surtout sur WSL2, I/O lent). Mesurer une 2e fois pour le « warm ».

Produire un tableau **requête → ms**. En général une seule requête = 90 %+ du temps. C'est LE coupable.

### Étape 2 — INDEXER le coupable
```bash
docker-compose exec -T db sh -c 'mysql -uroot -proot laravel -t -e "EXPLAIN <requête>"' 2>&1 | grep -v "Using a password"
```
Chercher : `type=ALL` (full scan), absence de `Using index`, lookups PK aléatoires.

Pièges Cimeo (voir OPTIMISATION.md §6) :
- **`COUNT(DISTINCT siren) WHERE col …` → index COUVRANT `(col, siren)` obligatoire** (sinon lookup PK
  par ligne). C'est le fix qui a fait passer `/admin` de 263 s à 2,1 s.
- `ORDER BY` non indexé → filesort. `whereExists` corrélé → `LEFT JOIN … IS NULL`.
- `JSON_EXTRACT` dans `WHERE`/`GROUP BY` → non indexable.

**Tester l'hypothèse** : créer l'index, re-mesurer, confirmer le gain AVANT de conclure.
Si on ajoute un composite `(col, x)`, supprimer l'index mono-colonne `(col)` devenu redondant
(préfixe gauche) pour ne pas alourdir les écritures. Rendre permanent via une **migration** :
`database/migrations/YYYY_MM_DD_000001_…php` avec gardes d'existence (`information_schema.statistics`)
et `down()` — voir `2026_05_29_000001_add_covering_siren_indexes_to_bodacc_scan.php` comme modèle.

### Étape 3 — SORTIR LE CALCUL DE LA REQUÊTE HTTP (si résiduel > ~1 s)
Choisir la stratégie (OPTIMISATION.md §3) :

- **A. Réchauffage de cache** (calcul < 30 s, déjà `Cache::remember`) :
  1. Porter le TTL à ≥ 2× l'intervalle du cron (sinon le cold path revient).
  2. Créer `app/Console/Commands/Warm…Command.php` qui `Cache::forget()` puis rappelle la méthode.
  3. Planifier dans `bootstrap/app.php` (style existant : `->everyFourMinutes()->timezone('Europe/Paris')->withoutOverlapping()->runInBackground()`).

- **B. Table de stats précalculées** (calcul lourd même indexé, ou page critique) :
  table `…_stats`, commande `stats:rebuild` chaînée APRÈS les crons d'enrichissement, le Repository
  lit la table. Temps de lecture indépendant du volume.

Templates complets dans OPTIMISATION.md §5.

### Étape 4 — VÉRIFIER
Re-mesurer cold ET warm. Cible : **premier chargement < 300 ms**. Pour le timing global d'un service :
```bash
# script PHP copié dans le conteneur, exécuté via tinker (forget cache puis chronométrer getX())
```
Confirmer aussi qu'aucune régression fonctionnelle (mêmes valeurs qu'avant l'optimisation).

### Étape 5 — DOCUMENTER
- Ajouter une ligne au **Journal** d'`OPTIMISATION.md` (avant/après/technique) et mettre à jour le
  tableau d'inventaire §7 (statut ✅).
- Mettre à jour le `CLAUDE.md` du dossier concerné (nouveaux index, commande de warm, table de stats).
- Nettoyer les fichiers temporaires (`/tmp/*.sql` dans l'hôte ET le conteneur).

## Garde-fous
- **Toujours mesurer avant d'optimiser.** Ne pas ajouter d'index « au cas où ».
- Les changements de schéma passent par une migration (jamais uniquement en base).
- Ne pas baisser un TTL sous l'intervalle de réchauffage.
- Si une requête tourne > quelques minutes pendant le diagnostic, la `KILL` pour libérer la DB.
- Identifiants DB locaux : `root`/`root`, base `laravel`, conteneur `laravel-inertia-db` (app : `laravel-inertia-app`).
