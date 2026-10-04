---
description: Exécute un ticket en deux temps — cadrage, arrêt, puis exécution après « go »
argument-hint: <numéro d'issue, ou le ticket, ou où le lire>
disable-model-invocation: true
---

Ticket : $ARGUMENTS

Sans ticket, demande-le et arrête-toi : cette commande n'en invente pas.
Un numéro seul (`131` ou `#131`) est une issue GitHub : lis-la par `gh issue view <numéro> --comments`.

## Temps 1 — Cadrage

Chaque fait que le ticket énonce sur le code se vérifie par une commande avant d'être utilisé.
Un fait qui tombe : arrête-toi et dis-le, sans contourner.

Rends :
1. Le ticket en deux ou trois lignes.
2. Les fichiers touchés. Pour chaque fichier, fonction ou composant à créer, le `grep` qui montre
   qu'aucun équivalent n'existe.
3. Les commits, frontières annoncées maintenant. Chacun laisse le dépôt vert.
4. La preuve attendue : contrôles et suite à lancer. Si le ticket corrige un comportement : les
   tests qui doivent rougir quand on retire le correctif, nommés, leur nombre annoncé avant la
   mesure. Aucun test ne l'atteint : dis-le, et dis lequel écrire.

Puis **arrête-toi**. Rien ne s'écrit avant « go ».

## Temps 2 — Après « go »

0. Crée la branche du ticket depuis `preprod` à jour (`git fetch origin`, puis
   `git switch -c <branche> origin/preprod`). Jamais depuis `main`.
1. Fais ce qui a été cadré, rien d'autre. Un écart se signale avant d'être fait.
2. Preuve par mutation, si le ticket corrige un comportement : copie le fichier hors du dépôt,
   retire le correctif, lance la suite, compare au nombre annoncé, restaure par copie. Jamais
   `git checkout -- <chemin>` : il efface aussi le correctif non commité. Zéro rouge veut dire code
   inutile, suite qui ne l'atteint pas, ou mutation inerte : tranche avant de conclure.
3. Lance l'agent `revue` sur le diff. Donne-lui la portée et l'intention en deux lignes, pas tes
   arbitrages. Dis-lui de ne pas lancer la suite : c'est toi qui la lances.
4. Déroule « Avant de rendre la main » du `CLAUDE.md` racine.
5. Propose le commit et attends l'accord. Aucun commit ni push sans accord.
6. Après le commit : pousse la branche, ouvre la PR vers `preprod` (`Closes #<numéro>` dans le
   corps), puis demande : « Fin du ticket : je relis la PR, je la fusionne dans preprod, je
   supprime la branche et je ferme l'issue ? ». Après « oui », dans cet ordre :
   - relis la PR (`gh pr view <pr> --json baseRefName,files` et `gh pr diff <pr>`) : base `preprod`,
     seuls les fichiers du ticket. Un écart arrête tout et se signale ;
   - `gh pr merge <pr> --merge --delete-branch` (fusionne, supprime la branche, revient sur `preprod`) ;
   - `gh issue close <numéro> --comment "…"` : une fusion dans `preprod` ne ferme pas l'issue ;
   - `git pull` sur `preprod`, puis propose le ticket suivant.
