---
name: workflow-git
description: >
  Branches, commits et PR de Cimeo : « crée une branche », « quel nom de branche », « fais le
  commit », « message de commit », « ouvre la PR », « je merge dans preprod », « je pousse sur
  main », « nettoie l'historique ». Branche `<n° issue>-description-kebab` depuis `origin/preprod`,
  commits `type(portée): description` à types en liste fermée, PR vers `preprod` par commit de merge.
---

# Workflow Git — Cimeo

Le déroulé d'un ticket (cadrage, revue, checks, fermeture de l'issue) est dans `/ticket`
(`.claude/commands/ticket.md`) ; ici, les conventions qu'il applique.

## Branches

Format : `<n° issue>-description-kebab`, 2 à 5 mots, minuscules, **sans accent ni caractère
non-ASCII** : `134-skill-workflow-git`, pas `134-skill-workflow-git-à-jour`.

```bash
git fetch origin --prune
git switch -c 134-skill-workflow-git origin/preprod
```

- Toujours depuis `origin/preprod` après `git fetch` : la `preprod` locale peut être en retard,
  `main` l'est toujours.
- Le numéro d'issue est obligatoire et vient en premier. Les branches `c2-1-…` d'avant #134 ne
  font pas précédent.

## Commits

Format : `type(portée): description`. Portée facultative ; celles déjà employées :
`git log --format=%s | grep -oE '^[a-z]+\([^)]+\)' | sort | uniq -c`.

Types, **liste fermée** :

| Type | Usage |
|---|---|
| `feat` | Nouvelle fonctionnalité |
| `fix` | Correction d'un comportement cassé |
| `refactor` | Réécriture sans changement de comportement |
| `perf` | Gain de performance sans changement de comportement |
| `test` | Ajout ou correction de tests seuls |
| `docs` | Texte : `CLAUDE.md`, skills, `DECISIONS.md`, `DEPLOY.md`, `BACKLOG.md` |
| `chore` | Configuration et outillage : dépendances, `.claude/settings.json`, hooks, commandes Claude (`.claude/commands/`) |
| `ci` | `.github/workflows/` |

- Un seul type par commit ; un changement qui en relève de deux fait deux commits.
- Description en français, à l'infinitif, sans majuscule initiale ni point final.
- L'historique contient d'autres types (`features`, `refacto`, `style`…) et des messages sans type
  (`mag`, `f`) : ne pas reproduire. Les voir :
  `git log --format=%s | grep -oE '^[A-Za-z]+(\([^)]*\))?:' | sed 's/(.*)//' | sort | uniq -c`.

✅ `ci: ne déployer en prod qu'après une CI verte sur main`
✅ `docs(claude): finir chaque réponse par « À vous »`
❌ `mag` · ❌ `features: carte` · ❌ `Fix bug.`

Un commit laisse le dépôt vert (tests et lints de `CLAUDE.md`). Pas de `wip`.

## Flux

```
<n°>-description  →  PR  →  preprod  →  PR  →  main
```

- **Aucun commit direct sur `main`.** Sur `preprod`, tout passe par une PR, sauf quand l'utilisateur
  demande lui-même un push direct : `git push origin preprod`, qu'une règle `ask` de
  `.claude/settings.json` soumet à sa confirmation. Aucune CI ne tourne sur ce push
  (`grep -n -A8 '^on:' .github/workflows/ci.yml`) : la PR `preprod` → `main` la rattrape.
- PR de branche : base `preprod`, titre = titre de l'issue, `Closes #<n°>` dans le corps,
  mergée par commit de merge (`gh pr merge --merge`), jamais squash ni rebase.
- La PR `preprod` → `main` est mergée par l'utilisateur seul : un merge dans `main` déploie en
  prod après la CI (`.github/workflows/deploy.yml`).

## Historique

- Jamais de réécriture de l'historique de `preprod` ni de `main`.
- Une branche poussée ne se réécrit plus non plus : aucun push forcé, sous aucune forme.
  La liste `deny` de `.claude/settings.json` n'en bloque que les formes qu'elle énumère.
  Corriger par un nouveau commit.
- Avant le premier push seulement : `git commit --amend`, ou
  `git reset --soft "$(git merge-base origin/preprod HEAD)"` puis recommit (pas `origin/preprod`
  seul : s'il a avancé, le commit annulerait ses changements). Pas de `git rebase -i` : interactif,
  Claude Code ne peut pas le mener.
