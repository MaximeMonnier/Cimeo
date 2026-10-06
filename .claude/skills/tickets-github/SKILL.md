---
name: tickets-github
description: >
  Rédiger, reformuler ou découper les issues GitHub de Cimeo : « crée une issue », « rédige un
  ticket », « découpe ce lot », « quels labels », « critères d'acceptation ». Gabarit en sept
  sections, une commande de preuve par critère, Nature · Taille · Mode, labels `lot:` / `phase:`,
  epic du lot.
---

# Tickets GitHub — Cimeo

Tout en français, titres de sections compris. Les issues des lots C0 à C3 suivent ce gabarit :
s'en servir d'exemple (`gh issue list --state all --search 'label:lot:c0-securiser,lot:c1-contexte,lot:c2-methode,lot:c3-migration'`).

## Titre

- À l'infinitif, sans point final, préfixé de l'identifiant du lot ou de la phase :
  `C0-1 — …`, `S3a — …`.
- Compréhensible hors contexte. ✅ `C1-2 — Retirer de DEPLOY.md la liste de commandes de
  réchauffage écrite en dur` ❌ `C1-2 — DEPLOY.md`

## Gabarit

Les sept sections, dans cet ordre, toujours présentes :

```markdown
## Objectif
Pourquoi ce ticket existe : ce qui existe déjà, ce qui manque. Deux à quatre phrases.

## Fichiers
- `chemin/existant.php`
- `chemin/a/creer.md` (nouveau)

## Tâches
- [ ] Une action par case, à l'infinitif

## Critères d'acceptation
- [ ] Résultat constatable — `commande qui le prouve` (sortie attendue)

## Nature · Taille · Mode
Mécanique · ~90 lignes · supervisé

## Préviens-moi
- **Avant de commencer : …**
- **À la fin : …**

## Dépendances
#126, #127
```

## Critères et preuve

- Un critère décrit un résultat, pas une tâche, et se termine par la commande qui le prouve,
  sortie attendue entre parenthèses. Ce qu'aucune commande ne prouve (session neuve, rendu)
  le dit : « constaté par toi après relance ».
- Règle de preuve : chaque commande est lancée au moment d'écrire le ticket et doit ÉCHOUER sur
  l'état actuel. Un critère déjà vrai avant le travail ne prouve rien : le réécrire.
- Un motif de `grep` est assez précis pour ne pas attraper un autre texte : ancré (`^## `), ou
  une expression propre à la règle, jamais un mot isolé.
- Un critère nomme l'artefact réel, jamais un espace réservé. Une valeur connue seulement à
  l'exécution (numéro de PR) s'écrit par la commande qui la donne :
  ✅ `gh pr view "$(git branch --show-current)" --json baseRefName` ❌ `gh pr view <numéro>`

## Un ticket, un livrable

Un ticket produit une seule chose. Si les tâches se rangent en deux paquets livrables à des
semaines d'écart, ce sont deux tickets : une colonne ajoutée par migration et l'écran qui
l'affiche, c'est deux façons de casser, deux revues.

## Nature · Taille · Mode

- **Nature** : mécanique (aucune décision ouverte, tout est tranché dans le ticket) ou
  décisionnel (un choix reste à faire pendant le travail).
- **Taille** : lignes du diff, fichiers créés compris (`git diff --stat origin/preprod...` après
  commit), hors fichiers supprimés entièrement, estimées `~N`. Plafond 300 : au-delà, découper.
- **Mode** : auto ou supervisé. Un ticket décisionnel n'est jamais en auto.

## Préviens-moi

Ce que l'utilisateur fait lui-même, en gras, avant et après. `Rien` si rien.

- **Avant** : quitter le mode auto (Shift+Tab) si le ticket écrit sous `.claude/` (refusé en
  mode auto) ou agit en prod.
- **À la fin** : quitter et relancer `claude` si le ticket change ce qui se charge au démarrage :
  plugins, `env`, hooks, agents, skills, commandes.

## Dépendances

- Numéros des issues bloquantes, ou `Aucune`. Ne jamais supprimer la section.
- Exhaustif : tout ticket qui modifie un fichier modifié par un autre le déclare en dépendance.
  Trouver les autres par fichier : `gh issue list --state open --search 'ticket.md in:body -label:epic'`
  (une epic cite les titres de ses tickets, jamais une dépendance).

## Labels

- Exactement un label de rattachement : `lot:` (`lot:c2-methode`) ou `phase:` suivi de la lettre
  de la famille de tickets de la refonte, en minuscule (`phase:r`, `phase:s`, comme #140 et #141).
- `plan:valide` est posé par `/plan-chapitre` (C2-2, #133) sur les seuls tickets en mode auto,
  quand le plan du lot est relu, jamais à la main. Sans lui, `/ticket` s'arrête au cadrage.
- Avant `gh issue create` : `gh label list`, puis `gh label create` pour chaque label manquant,
  sinon la création échoue.
- Pas de GitHub Project : le suivi passe par les labels, les epics et les dépendances.

## Epic

Chaque lot validé a une issue epic, dont ses tickets sont les sous-issues. Titre `Epic — <lot>`
(`Epic — Phase S`). Labels : `epic` et le label de rattachement du lot, jamais `plan:valide`.
Ce n'est pas un ticket : ni critères ni branche, `/ticket` la ferme quand son dernier ticket l'est.

```markdown
## Objectif
Ce que le lot livre et pourquoi, deux à quatre phrases.

## Tickets, dans l'ordre d'exécution
1. #168 — S0 — Formater les fichiers PHP et TS que touche la phase S
2. #169 — S1 — …
```

Rattacher un ticket : l'API attend l'identifiant interne de l'issue (`.id`), pas son numéro.
```bash
gh api repos/{owner}/{repo}/issues/<epic>/sub_issues \
  -F sub_issue_id="$(gh api repos/{owner}/{repo}/issues/<ticket> --jq .id)"
gh api repos/{owner}/{repo}/issues/<ticket>/parent --jq .number   # <epic>
```

## Créer

Écrire le corps dans `"$CORPS"`, un fichier du scratchpad, lancer les commandes des critères,
puis : `gh issue create --title "C2-1 — …" --label lot:c2-methode --body-file "$CORPS"`.
