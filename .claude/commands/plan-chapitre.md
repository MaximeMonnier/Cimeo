---
description: Découpe un lot ou une phase du plan en issues GitHub — cadrage, inventaire, découpage relu par l'agent revue-plan, rédaction, création
argument-hint: [le lot ou la phase à découper, ex. "phase T de BACKLOG.md"]
disable-model-invocation: true
---

Lot demandé : $ARGUMENTS

Argument vide : demande le lot et arrête-toi.

Chaque arrêt suit la section « Réponses » du `CLAUDE.md` racine.

**Règle bloquante.** Aucune issue n'est créée avant l'étape 5, et l'étape 5 n'existe qu'après mes
deux accords (étapes 3 et 4). Aucun label non plus. Un doute sur le périmètre se pose en question,
jamais en supposition.

## 1. Cadrage

Lis la skill `tickets-github`, puis la source du lot (section de `BACKLOG.md`, issue, texte donné).
Reformule le besoin en trois lignes et liste les questions dont la réponse changerait le découpage.
Attends mes réponses avant l'étape 2.

## 2. Inventaire

Ne devine rien, exécute. Montre chaque commande et sa sortie, même vide.

1. L'existant : pour chaque fichier, fonction, composant, commande ou table que le lot cite ou
   créerait, `git grep -n` ou `ls`.
2. Le travail déjà engagé :
   ```bash
   git fetch origin --prune
   git branch -a --no-merged origin/preprod --sort=-committerdate
   gh issue list --state all --limit 100 --json number,title,state,labels
   ```
3. Les trouvailles en attente : `grep -n -i '<terme du lot>' AMELIORATIONS.md`, un terme par
   fichier ou notion du lot. Chaque entrée qui touche le lot entre dans un ticket, ou figure au
   point 3e.

## 3. Découpage — premier arrêt

Écris le plan dans `"$PLAN"`, un fichier du scratchpad, sans rien écrire sur GitHub :

a. Le verdict RÉUTILISER / ÉTENDRE / CRÉER de l'inventaire, chemins exacts.
b. Le label de rattachement du lot, `lot:` ou `phase:` (skill `tickets-github`, § Labels).
c. Un tableau des tickets, numérotés `P1`, `P2`… jusqu'à leur création :

   | # | Titre | Livrable unique | Fichiers touchés | Nature · Taille · Mode | Dépend de |

d. Pour chaque ticket : ses critères d'acceptation avec leur commande, la sortie attendue et celle
   d'aujourd'hui, et son « Préviens-moi ». La revue de l'étape suivante les lance.
e. L'ordre d'exécution, déduit des dépendances.
f. Ce qui reste HORS du lot, et pourquoi, entrées d'`AMELIORATIONS.md` comprises.

Lance ensuite l'agent `revue-plan` sur `"$PLAN"`. Donne-lui le chemin du fichier et la source du
lot, pas tes arbitrages : il relit en contexte neuf. Corrige le plan pour chaque constat retenu,
puis relance l'agent une fois au plus. Ce qui reste est soumis à l'arrêt, avec ton avis sur chaque
point.

Présente le plan et le rapport de l'agent. Attends mon accord. Si je demande un changement,
reprends à 3.

## 4. Rédaction — second arrêt

Écris le texte COMPLET de chaque ticket, au gabarit de la skill `tickets-github`, un fichier du
scratchpad par ticket, et montre-le dans le chat. Pas de résumé : le texte exact qui sera publié.
La section « Étapes » de chaque ticket cite les vrais éléments du code (chemin, fonction, commande,
table, service Compose). Une dépendance interne s'écrit encore `P<n>`. Écris et montre aussi le corps de l'epic du lot
(skill `tickets-github`, § Epic), ses tickets en `P<n>`.

Un critère ajouté ou changé depuis la revue de l'étape 3 : relance l'agent `revue-plan` sur ce
ticket avant l'arrêt.

Attends mon accord. Si je demande un changement, reprends à 4.

## 5. Création

1. Labels : `gh label list --limit 100`. Crée avec `gh label create` ceux qui manquent, avant
   toute issue : le label de rattachement, `plan:valide` et `epic`. Signale-moi ceux que tu crées.
2. Crée d'abord l'epic du lot (skill `tickets-github`, § Epic), ses tickets encore en `P<n>` :
   ```bash
   gh issue create --title "Epic — <lot>" --label "<rattachement>,epic" --body-file "<fichier>"
   ```
3. Crée les issues dans l'ordre d'exécution, pour qu'une dépendance existe avant le ticket qui la
   cite. Avant chaque création, remplace dans le corps chaque `P<n>` par `#<numéro créé>`.
   `plan:valide` ne va qu'à un ticket en mode auto : un ticket supervisé, sans lui, s'arrête au
   cadrage de `/ticket`. Rattache chaque ticket créé à l'epic comme sous-issue (commande de la
   skill, § Epic).
   ```bash
   gh issue create --title "<titre>" --label "<rattachement>,plan:valide" --body-file "<fichier>"  # auto
   gh issue create --title "<titre>" --label "<rattachement>" --body-file "<fichier>"              # supervisé
   gh api repos/{owner}/{repo}/issues/<epic>/sub_issues \
     -F sub_issue_id="$(gh api repos/{owner}/{repo}/issues/<ticket> --jq .id)"
   ```
   Toujours `--body-file`, jamais `--body` : le shell mange les retours à la ligne et les
   caractères spéciaux. Pas de GitHub Project : le suivi passe par les labels, l'epic et les
   dépendances. Une fois tous les tickets créés, remplace les `P<n>` du corps de l'epic
   (`gh issue edit <epic> --body-file "<fichier>"`).
4. Contrôle : aucun `P<n>` ne reste, epic comprise ; un ticket auto porte le rattachement et
   `plan:valide`, un ticket supervisé le seul rattachement ; chaque ticket a l'epic pour parent.
   ```bash
   gh issue list --label "<rattachement>" --state open --limit 100 --json number,labels,body \
     --jq '.[] | (.body | test("Mode\\s*\\n[^\\n]*· auto\\b")) as $auto | ([.labels[].name] | sort) as $l
       | select((.body | test("\\bP[0-9]+\\b")) or ($l != (["<rattachement>", "epic"] | sort)
         and $l != (["<rattachement>"] + if $auto then ["plan:valide"] else [] end | sort))) | .number'   # vide
   gh issue list --label "<rattachement>" --state open --limit 100 --search '-label:epic' \
     --json number --jq '.[].number' | while read -r n; do
     e=$(gh api "repos/{owner}/{repo}/issues/$n/parent" --jq .number 2>/dev/null) || e='SANS EPIC'
     echo "#$n → $e"     # gh écrit le corps d'une erreur 404 sur stdout : l'écraser
   done
   ```
   La seconde liste contient chaque numéro créé au point 3, chacun suivi du numéro de l'epic :
   une issue sans rattachement échappe à la première.

## 6. Fin

Donne la liste des issues créées avec leur URL, l'ordre d'exécution, et le premier ticket à
traiter : `/clear`, puis `/ticket <n>`. Si son « Préviens-moi » demande une action avant, rappelle-la.
