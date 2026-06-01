---
name: codebase-review
description: >
  Revue de code approfondie de la codebase Cimeo — détecte bugs, problèmes de performance,
  failles de sécurité et écarts aux patterns du projet. À utiliser quand l'utilisateur demande
  une revue de code, un audit, une analyse de la codebase, de chercher des bugs/régressions,
  des problèmes de perf ou de sécurité, ou de vérifier la cohérence avec PATTERNS.md.
  Workflow en 4 phases : analyse ciblée → rapport priorisé → corrections validées → mise à jour doc.
allowed-tools: Read, Grep, Glob, Edit, Bash
---

# Revue de code — Cimeo

Tu connais déjà l'architecture de ce projet via les CLAUDE.md.
Lis `PATTERNS.md` et `DECISIONS.md` avant de commencer.

NE refais PAS de cartographie générale — va directement à l'analyse.

## Phase 1 — Analyse ciblée (ne rien corriger encore)

### 1.1 Sécurité
- Endpoints sans `auth()->check()` ou middleware auth
- Inputs non validés avant requête SQL
- Arrays non bornés (risque DoS)
- Appels API qui exposent des clés ou données sensibles

### 1.2 Performance
- N+1 queries (relations chargées dans une boucle)
- Requêtes sans index sur les colonnes filtrées
- Données chargées en mémoire alors qu'un chunking suffirait
- Cache utilisé mais jamais invalidé après mutation
- Agrégation lourde exécutée dans une requête HTTP (cf. OPTIMISATION.md — utiliser le skill `optimiser-page`)

### 1.3 Cohérence des patterns (référence : PATTERNS.md)
- `response()->json()` direct au lieu de `ApiResponds`
- Logique métier dans un Controller au lieu d'un Service
- Requête SQL dans un Controller au lieu d'un Repository
- `fetch()` côté React sans justification dans DECISIONS.md

### 1.4 Bugs potentiels
- Edge cases non gérés (division par zéro, null non vérifié, etc.)
- Jobs sans gestion d'exception (un crash = failed_jobs silencieux)
- Migrations avec `down()` vide ou manquant
- Race conditions sur les endpoints d'enrichissement

## Phase 2 — Rapport

Présente un tableau par catégorie :

| Fichier | Ligne | Problème | Sévérité | Effort |
|---------|-------|----------|----------|--------|

Sévérités : 🔴 Critique · 🟠 Majeur · 🟡 Mineur · 🔵 Amélioration

Attends ma validation avant de passer aux corrections.

## Phase 3 — Corrections (après validation)

Traite les problèmes par sévérité décroissante.
Pour chaque correction :
1. Montre le code avant
2. Applique la correction
3. Montre le diff
4. Attends ma confirmation avant de passer au suivant

## Phase 4 — Mise à jour documentation

Après les corrections :
- Si un nouveau pattern émerge → mettre à jour PATTERNS.md
- Si une décision a été prise → mettre à jour DECISIONS.md
- Enchaîner avec le skill `update-claude-docs` pour les CLAUDE.md impactés
