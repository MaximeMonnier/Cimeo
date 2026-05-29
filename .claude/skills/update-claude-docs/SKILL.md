---
name: update-claude-docs
description: >
  Met à jour la documentation CLAUDE.md du projet Cimeo après des modifications de code.
  À utiliser quand l'utilisateur demande de mettre à jour / synchroniser les CLAUDE.md, de
  documenter des changements récents, ou après une session de développement ayant modifié
  des services, controllers, repositories, migrations ou commandes. Workflow en 3 phases :
  identifier ce qui a changé → auditer les CLAUDE.md impactés → mise à jour chirurgicale validée.
allowed-tools: Read, Grep, Glob, Edit, Bash
---

# Mise à jour de la documentation CLAUDE.md — Cimeo

Tu vas mettre à jour la documentation CLAUDE.md du projet
en fonction des changements récents.

## Phase 1 — Identifier ce qui a changé

Analyse les commits récents et les fichiers modifiés :
```bash
git log --oneline -20
git diff HEAD~5 --name-only
```

Pour chaque fichier modifié, identifie le CLAUDE.md responsable
de cette zone du projet.

## Phase 2 — Audit des CLAUDE.md impactés

Pour chaque CLAUDE.md potentiellement impacté :
1. Lis le CLAUDE.md actuel
2. Lis les fichiers PHP/TS modifiés dans sa zone
3. Identifie les écarts : nouveau pattern, nouvelle convention,
   nouveau piège, commande ajoutée, table modifiée, etc.

Présente un tableau :

| CLAUDE.md | Changement détecté | Action proposée |
|-----------|-------------------|-----------------|

Attends ma validation avant de modifier quoi que ce soit.

## Phase 3 — Mise à jour (après validation)

Met à jour uniquement les sections impactées.
Ne pas réécrire tout le fichier — chirurgical uniquement.
Ajoute la date de dernière mise à jour en bas du fichier modifié :
> Dernière mise à jour : YYYY-MM-DD
