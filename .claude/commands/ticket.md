---
description: Mène une issue GitHub de bout en bout — cadrage, branche, commits, revue, PR mergée dans preprod
argument-hint: [numéro d'issue, ou vide pour proposer le prochain]
disable-model-invocation: true
---

Ticket : $ARGUMENTS

Un numéro seul (`131` ou `#131`) est une issue GitHub : lis-la par `gh issue view <numéro> --comments`.
Toute autre forme (`issue #131`, un texte) : demande le numéro et arrête-toi. Cette commande
n'invente pas de ticket.

**Argument vide : mode proposition.** Liste les issues ouvertes, hors epics
(`gh issue list --state open --limit 50 --search '-label:epic' --json number,title,body`), lis la
section `## Dépendances` de chacune, garde celles dont toutes les dépendances sont fermées, propose
les deux ou trois prochaines dans l'ordre logique, une ligne de justification chacune, et
arrête-toi. Rien de ce qui suit ne s'applique.

Chaque arrêt suit la section « Réponses » du `CLAUDE.md` racine. Trois sont prévus : cadrage (sauté
avec `plan:valide`), avant push, fin. S'y ajoutent les arrêts sur anomalie que chaque étape nomme.

**Mode léger.** Il s'applique quand la taille estimée de l'issue (section `## Nature · Taille · Mode`)
est inférieure à 40 lignes ; sans taille, mode complet. Annonce au cadrage le mode léger ou
complet, avec la taille lue. Trois allègements : pas d'inventaire (§ 2, point 2), pas de preuve par
mutation (§ 3, point 3), une seule passe de revue (§ 4). L'annonce des tests qui doivent rougir
(§ 2, point 4) reste due. La vérification complète du `CLAUDE.md` et la CI verte restent exigées.
Bascule sans retour : à chaque commit et avant la revue, mesure le diff de la branche, fichiers
supprimés exclus, travail non commité compris (`git add -N .` y fait entrer les fichiers nouveaux) :
```bash
git add -N . && git diff --shortstat --diff-filter=d "$(git merge-base origin/preprod HEAD)"
```
Plus de 40 lignes, insertions et suppressions additionnées : le mode complet s'applique pour le
reste du ticket, et tu le dis. Fais alors l'inventaire des fichiers déjà créés ; une passe de revue
déjà faite compte parmi les trois.

## 1. Lecture

1. Lis l'issue (`gh issue view <n> --comments`) et ses labels.
2. Dépendances : pour chaque numéro de la section `## Dépendances`, `gh issue view <d> --json state`.
   Une dépendance ouverte : arrête-toi et dis-le.
3. Préviens-moi : relève la section de l'issue. Sans section, déduis-la des fichiers touchés : une
   écriture sous `.claude/` ou une action en prod impose de quitter le mode auto avant de commencer ;
   un changement de ce qui se charge au démarrage (plugins, `env`, hooks, agents, skills, commandes)
   impose de relancer `claude` à la fin.
4. État de départ : `git status --porcelain` doit être vide, et `git branch --list '<n>-*'` aussi
   (une branche du ticket existe déjà). Sinon arrête-toi et dis-le.

## 2. Cadrage

Chaque fait que le ticket énonce sur le code se vérifie par une commande avant d'être utilisé.
Un fait qui tombe : arrête-toi et dis-le, sans contourner.

Rends :
1. Le ticket en deux ou trois lignes.
2. Les fichiers touchés. Pour chaque fichier, fonction ou composant à créer, le `grep` qui montre
   qu'aucun équivalent n'existe. Cet inventaire est sauté en mode léger.
3. Les commits, frontières annoncées maintenant. Chacun laisse le dépôt vert.
4. La preuve attendue : contrôles et suite à lancer. Si le ticket corrige un comportement : les
   tests qui doivent rougir quand on retire le correctif, nommés, leur nombre annoncé avant la
   mesure. Aucun test ne l'atteint : dis-le, et dis lequel écrire.
5. Le « Préviens-moi » : ce que l'utilisateur fait avant de commencer et à la fin.

**Arrêt.** Sans le label `plan:valide`, arrête-toi : rien ne s'écrit avant « go ». Avec le label,
enchaîne. Arrêtent toujours, label ou non : une ambiguïté, un fait qui tombe, un « Avant » du
Préviens-moi qui demande une action de l'utilisateur.

Le « go », ou le label, vaut accord pour les commits de la branche (règle 5 de « Avant de rendre la
main », `CLAUDE.md`). Pas pour le push ni le merge.

## 3. Exécution

0. Crée la branche, selon la skill `workflow-git` :
   ```bash
   git fetch origin --prune
   git switch -c <n>-description-kebab origin/preprod
   git branch --show-current
   ```
1. Fais ce qui a été cadré, rien d'autre. Un écart se signale avant d'être fait.
2. Commits atomiques au fil du travail, aux conventions de `workflow-git`. Chacun laisse le dépôt vert.
3. Preuve par mutation, si le ticket corrige un comportement, hors mode léger : copie le fichier
   hors du dépôt, retire le correctif, lance la suite, compare au nombre annoncé, restaure par copie. Jamais
   `git checkout -- <chemin>` : il efface aussi le correctif non commité. Zéro rouge veut dire code
   inutile, suite qui ne l'atteint pas, ou mutation inerte : tranche avant de conclure.
4. Trouvaille hors périmètre : `AMELIORATIONS.md`, selon la règle 3 de « Avant de rendre la main ».
   Aucune issue n'est créée pendant l'exécution : celle qui s'impose se propose à l'arrêt avant push.

## 4. Revue

Tout est commité. Lance l'agent `revue` sur `git diff origin/preprod...HEAD`. Donne-lui :
- la portée et l'intention en deux lignes, pas tes arbitrages ;
- ce qui est déjà vérifié par exécution, pour qu'il ne le rejoue pas ;
- ce qui est déjà renvoyé (`AMELIORATIONS.md`, autre issue), pour qu'il ne le recompte pas ;
- la consigne de ne pas lancer la suite : c'est toi qui la lances.

Corrige ce que tu retiens par de nouveaux commits. La revue est alors périmée ; refais une passe
sur le diff complet seulement si la correction touche du code (PHP, TS, tests, config, CI, hooks,
`.claude/settings.json`). Une correction de texte seul (commentaires, `CLAUDE.md`, skills,
commandes, `AMELIORATIONS.md`) ne relance pas de passe.

Trois passes au plus, une seule en mode léger. Si la dernière trouve encore, pas d'autre passe : la
liste restante est soumise à l'utilisateur à l'arrêt avant push, avec ton avis sur chaque point
(corriger maintenant ou renvoyer).

## 5. Arrêt avant push

1. Déroule « Avant de rendre la main » du `CLAUDE.md` racine, avec
   `git diff --stat origin/preprod...HEAD` pour le diff.
2. Rédige la PR : titre = titre de l'issue ; corps dans un fichier du scratchpad, qui dit le
   besoin, ce qui a été fait, comment le vérifier, et contient `Closes #<n>`.
3. Contrôle des traces, sur les messages de commit, le titre et le corps. Motifs exacts, sensibles
   à la casse, jamais `claude` seul : `chore(claude)` et `CLAUDE.md` sont légitimes.
   ```bash
   T=(-e 'Co-Authored-By' -e 'Co-authored-by' -e 'Generated with' -e 'noreply@anthropic.com')
   git log origin/preprod..HEAD --format=%B | grep -n -F "${T[@]}"
   printf '%s\n' "<titre>" | cat - <fichier du corps> | grep -n -F "${T[@]}"
   ```
   Les deux sorties doivent être vides. Une trace : corrige-la avant de pousser (`workflow-git`,
   § Historique, pour un commit) et dis-le.
4. Issues ouvertes que le diff peut rendre fausses : celles qui citent un fichier du diff, hors
   epics et hors l'issue du ticket.
   ```bash
   git diff --name-only origin/preprod...HEAD | xargs -n1 basename | sort -u | while read -r f; do
     gh issue list --state open --search "\"$f\" in:body -label:epic" --json number,title \
       --jq ".[] | select(.number != <n>) | \"$f  #\\(.number) \\(.title)\""
   done
   ```
   Lis chacune : dis si un fait qu'elle énonce (ligne, nom, commande, sortie « aujourd'hui ») a
   changé, et propose le texte corrigé dans un fichier du scratchpad. Rien ne s'édite sans accord.
5. Soumets d'abord ce qui reste à trancher (points de revue restants, issue à créer, issues
   ouvertes à corriger), puis une seule question finale : « Je pousse, j'ouvre la PR et je la
   merge dans preprod si la CI passe ? ». Attends l'accord.

## 6. Push, PR et merge — après l'accord

1. `git push -u origin <branche>`, jamais `git push` seul : la branche suit `origin/preprod`.
2. `gh pr create --base preprod --title "<titre>" --body-file <fichier du corps>`.
3. Filet, même motifs, sortie vide :
   `gh pr view <pr> --json title,body --jq '.title, .body' | grep -n -F "${T[@]}"`.
4. `gh pr view <pr> --json baseRefName,headRefOid,mergeable,files` : base `preprod`, `headRefOid`
   égal à `git rev-parse HEAD`, `MERGEABLE`, seuls les fichiers du ticket. GitHub ne lance pas la
   CI d'une PR en conflit : ce contrôle passe avant elle.
5. CI : `gh pr checks <pr> --watch --fail-fast`. « no checks reported » juste après l'ouverture :
   relance la même commande, trois fois au plus, les workflows mettent quelques secondes à
   s'inscrire.
6. Tout est vert et conforme : `gh pr merge <pr> --merge --delete-branch`. Un échec à l'un des
   points 3 à 5 : ne merge pas, montre la sortie et arrête-toi. Un refus du mode auto : donne son
   motif exact, sans contourner.
7. Ferme l'issue : `gh issue close <n> --comment "Livré par la PR #<pr>, mergée dans preprod."`.
   Un merge dans `preprod` ne la ferme pas, malgré `Closes`.
8. Remets le dépôt d'aplomb et vérifie :
   ```bash
   git switch preprod && git pull --ff-only
   git branch -d <branche>                  # s'il reste ; -d, jamais -D
   gh pr view <pr> --json state,mergedAt
   gh issue view <n> --json state
   git ls-remote --heads origin <branche>   # vide
   ```
9. Issues ouvertes dont j'ai accepté le texte corrigé (§ 5, point 4) :
   `gh issue edit <i> --body-file <fichier>`.

## 7. Dernier arrêt

Epic : si l'issue a une epic parente dont aucun ticket n'est encore ouvert, ferme-la.
```bash
e=$(gh api "repos/{owner}/{repo}/issues/<n>/parent" --jq .number 2>/dev/null) || e=   # 404 : pas d'epic
[ -n "$e" ] && [ "$(gh api "repos/{owner}/{repo}/issues/$e/sub_issues" --paginate \
  --jq '.[] | select(.state == "open") | .number')" = "" ] \
  && gh issue close "$e" --comment "Dernier ticket livré : #<n>."
```

Rappelle le « À la fin » du Préviens-moi. Applique le mode proposition et retiens une issue, la
première dans son ordre logique. Termine par les commandes à taper, sans les enchaîner toi-même :
`/clear` puis `/ticket <n>` ; s'il faut relancer, quitter Claude Code, `claude`, puis `/ticket <n>`.
