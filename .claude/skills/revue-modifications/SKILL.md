---
name: revue-modifications
description: >
  Revue des modifications en cours dans le working tree git (fichiers modifiés + non suivis) du projet
  Cimeo — auto-review avant un commit / une PR. À utiliser quand l'utilisateur demande de « revoir mes
  modifs », « vérifier ce qui a été fait », « si tout est fonctionnel », « relire le diff avant de
  commit », « auditer mes changements en cours ». Scopée AU DIFF (≠ codebase-review qui audite toute la
  codebase) : vérifie ce qui a changé, que ça compile/tourne (php -l + tsc), la conformité aux patterns,
  et la cohérence des changements entre eux. Workflow en 4 phases : cadrage du diff → vérification →
  rapport priorisé (validation) → corrections pertinentes + doc.
allowed-tools: Read, Grep, Glob, Edit, Bash
---

# Revue des modifications en cours — Cimeo

> Auto-review des changements **non encore committés** (working tree git), avant un commit ou une PR.
> Tu connais déjà l'architecture du projet via les `CLAUDE.md`. **Ne re-cartographie PAS toute la codebase** —
> reste strictement scopé au diff.

**Distinction avec `codebase-review`** : `codebase-review` audite *toute* la codebase (ou une zone) à la
recherche de bugs/perf/sécurité dans l'absolu. **Ici, le périmètre = uniquement ce qui a changé** : vérifier
que les modifications sont correctes, fonctionnelles, conformes aux patterns, et cohérentes entre elles.

Avant de commencer, lis **`PATTERNS.md`** et **`DECISIONS.md`** (un `fetch()` ou un choix déjà acté en ADR
ne doit PAS être signalé comme un problème).

---

## Phase 1 — Cadrage du diff (ne rien corriger encore)

1. **Lister le périmètre exact :**
   ```bash
   git diff --stat HEAD                 # fichiers modifiés/suivis
   git status --porcelain | grep '^??'  # fichiers non suivis (nouveaux)
   ```
2. **Lire les règles applicables :** `PATTERNS.md`, `DECISIONS.md`, et le `CLAUDE.md` de **chaque dossier
   touché** (racine + sous-dossiers : `app/`, `app/Http/Controllers/`, `app/Services/`,
   `app/Repository/`, `database/migrations/`, `resources/`, `resources/js/types/`…). Les conventions locales
   y sont décrites — c'est la grille de lecture.
3. **Lire les changements :**
   - `git diff HEAD -- <fichiers back>` et `git diff HEAD -- <fichiers front>` séparément.
   - Lire **intégralement** chaque fichier **non suivi** (le diff ne le montre pas) avec `Read`.
4. **Comprendre l'intention** : reformule en 2-3 lignes *ce que les changements cherchent à faire* (la
   feature / le fix). Sans ça, impossible de juger si « c'est bien fait ».

---

## Phase 2 — Vérification

Pour chaque changement, passer ces 4 filtres.

### 2.1 Fonctionnel (exécuter, pas seulement relire)
- **PHP** : `php -l` sur **chaque** `.php` modifié ou nouveau.
  ```bash
  for f in <liste des .php>; do php -l "$f" | grep -v "No syntax errors"; done
  ```
- **Frontend** : typecheck dans le conteneur node (node_modules absent/incohérent sur l'hôte) :
  ```bash
  docker compose exec -T node sh -lc 'npm run types'   # tsc --noEmit
  ```
- Si une commande Artisan / migration a changé : envisager un `--dry-run` ou `migrate --pretend` pour
  confirmer le comportement sans muter la BDD.

### 2.2 Intégrité des dépendances introduites
Vérifier que **tout ce que le code nouveau référence existe réellement** :
- Nouvelle lib front → présente dans `package.json`.
- Migration `after('col')` / colonne lue par du code → la colonne existe (autre migration ou la même).
- Signature de méthode/connecteur **modifiée** → tous les **callers existants** restent valides
  (`grep -rn "new XxxRequest\|->methodName("`).
- Composant React / clé de cache / route / prop Inertia référencé → existe et est cohérent des deux côtés
  (controller ↔ page, `types/index.ts`).

### 2.3 Conformité aux patterns (référence : `PATTERNS.md` + `DECISIONS.md`)
- Requête SQL (join / whereHas / tri par relation) dans un Controller → doit être dans un **Repository** (§1).
- Logique métier / appel HTTP dans un Controller → doit être dans un **Service** (§2).
- Connecteur Saloon sans `defaultConfig()` (timeout) ; `Http::` hors `getToken()` (§3).
- `response()->json()` direct au lieu de `ApiResponds` (§4) — sauf exceptions documentées (paginator brut).
- `fetch()` côté React **sans** justification dans `DECISIONS.md` / ADR-001 (§5).
- Plusieurs comptages sur la même table en N requêtes au lieu d'une passe agrégée + cache (§6).

### 2.4 Bugs & cohérence des changements entre eux
- Edge cases : null non vérifié, division par zéro, tableau non borné, `$search` non échappé dans un LIKE.
- **Incohérences internes au diff** : une logique appliquée d'un côté mais pas de l'autre (ex. déduplication
  présente dans une méthode mais absente dans une méthode sœur qui alimente le même écran ; deux compteurs
  censés correspondre mais calculés sur des populations différentes — lignes vs entités distinctes).
- Migration : `down()` présent et correct ; types cohérents avec les colonnes voisines.
- **Cache** : si la **valeur calculée change**, la clé de cache doit être **bumpée** (`v1→v2`) — sinon
  l'ancienne valeur (fausse) survit jusqu'au TTL. Vérifier qu'aucune référence à l'ancienne clé ne traîne.
- Jobs / commandes : gestion d'exception par item, `set_time_limit(0)`, `DB::reconnect()` en boucle longue.
- Race conditions sur les endpoints d'enrichissement / mutation.

---

## Phase 3 — Rapport priorisé

Présenter :

1. **Ce qui a été fait** — résumé en quelques puces des chantiers identifiés.
2. **Verdict de conformité** — ✅/⚠️ par pattern majeur (Repository, Service, ApiResponds, ADR-001…),
   et résultat des vérifs fonctionnelles (lint / typecheck).
3. **Tableau des anomalies** :

| Fichier | Ligne | Problème | Sévérité | Effort |
|---------|-------|----------|----------|--------|

Sévérités : 🔴 Critique · 🟠 Majeur · 🟡 Mineur · 🔵 Amélioration.
Chaque ligne pointe un `fichier:ligne` cliquable et estime l'effort.

**S'il n'y a aucun problème critique/majeur, le dire clairement.** Ne pas inventer de findings pour
« remplir ». Puis **attendre la validation de l'utilisateur** avant de corriger.

---

## Phase 4 — Corrections (après validation)

Traiter par **sévérité décroissante**, avec **jugement** :

- **Ne corriger que les points pertinents.** Pour chaque point écarté, **justifier** : typiquement quand le
  code suit une **convention déjà établie** dans le projet (ex. un comportement aligné sur une commande
  existante), ou quand le coût/risque dépasse le bénéfice (accuracy marginale, cas non atteignable).
  Distinguer une *vraie incohérence* d'un *choix de convention* avant de toucher quoi que ce soit.
- Pour chaque correction : montrer le code avant → appliquer (`Edit`) → montrer le diff.
- **Bumper la version de cache** si la valeur calculée change ; vérifier l'absence de référence résiduelle à
  l'ancienne clé (`grep`).
- **Re-vérifier** après coup : `php -l` / `tsc` selon ce qui a été touché.
- **Synchroniser la doc** : mettre à jour les `CLAUDE.md` impactés (numéros de version de cache, nouveau
  comportement). Si le périmètre est large, enchaîner le skill `update-claude-docs`. Si un nouveau pattern
  ou une décision émerge → `PATTERNS.md` / `DECISIONS.md`.

---

## Ce que Claude NE doit PAS faire ici

- Re-cartographier toute la codebase — rester scopé au diff (`git diff --stat HEAD` + non suivis).
- Signaler comme bug un `fetch()` ou un choix déjà acté dans `DECISIONS.md` (lire les ADR d'abord).
- Conclure « fonctionnel » sans avoir **exécuté** `php -l` et `tsc` — pas seulement relu.
- Corriger un comportement qui respecte une convention établie du projet sans le justifier.
- Modifier une migration déjà exécutée — créer une nouvelle migration.
- Laisser la valeur d'un cache changer sans bumper la clé.
- Oublier de remettre les `CLAUDE.md` en phase avec le code corrigé.
