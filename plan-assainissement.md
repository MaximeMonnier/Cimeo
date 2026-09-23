# Plan d'assainissement Claude Code — Cimeo

Plan de mission ponctuel. Il est versionné sur `preprod` le temps de la mission et **retiré du dépôt avant la fusion dans `main`** (voir « Après T12 ») : ce n'est pas un nouveau `plan.md` (A7).

Chaque ticket est autonome : il se lance dans une session neuve, avec les « Règles communes » ci-dessous.

---

## Mode d'emploi

**Lancer un ticket.** Quitte `claude` et relance-le (ne te contente pas de `/clear` : plusieurs tickets modifient `CLAUDE.md`, `settings.json`, les agents ou les plugins, qui ne sont chargés qu'au démarrage). Puis colle :

```
Lis plan-assainissement.md : les sections « Règles communes »,
« Valeurs de référence » et « Contrôles réutilisables », puis le ticket Tn.
Exécute uniquement Tn, en deux temps : cadrage, puis arrêt jusqu'à mon « go ».
```

**Ordre.** Les tickets s'enchaînent dans l'ordre, tous sur `preprod` (décision n° 6). H1 et H2 (hors Claude) sont livrés sur `preprod`.

**Fin de ticket.** Le ticket se termine par son audit de clôture (voir Règles communes). Tu coches la ligne du suivi et tu notes le SHA. Seulement ensuite, tu relances pour le ticket suivant.

---

## Suivi

| Ticket | Objet | Statut | SHA |
|---|---|---|---|
| H1 | Worker de queue (hors Claude) | ☑ | `58a0696` |
| H2 | Branche `staging` du workflow (hors Claude) | ☑ | `635ba50` |
| T0 | Préparation, ligne de base, `BACKLOG.md` | ☑ | `7b6bf5d` |
| T1 | Permissions | ☑ | `99258ca` |
| T2 | Couper le moteur de doc, retirer les skills redondants | ☑ | `3b2d820`, `28ddd23` |
| T3 | Agent de revue et commande `/ticket` | ☑ | `a57b61d` |
| T4 | Commentaires du code autonomes | ☑ | `5d996dc` |
| T5 | Nouvelle racine `CLAUDE.md` | ☑ | `4c40a9c`, `bb9ed16` |
| T6 | Retrait des `CLAUDE.md` back-end | ☑ | `86b50b6`, `b1314a5` |
| T7 | Retrait des `CLAUDE.md` front | ☑ | `f40ac2d`, `fdcd739` |
| T8 | Retrait de `PATTERNS.md`, `OPTIMISATION.md`, mise à jour du `README` | ☑ | `0de9620`, `695e453` |
| T9 | `DECISIONS.md` vérifié contre le code | ☑ | `7567c8e`, `ef0fb6e` |
| T10 | Plugins (projet et `~/.claude`) | ☑ | `c95e93f` |
| T11 | Hook de lint (optionnel) | ☑ | `1326e0a` |
| T12 | Audit général final | ☐ | |

---

## Valeurs de référence (remplies à la fin de T0)

- Branche de travail : `preprod` (aucune branche dédiée, décision n° 6)
- SHA de base (`<SHA_BASE>`) : `7823def68b784e3971e0c1a829018863ab905509`
- Commande officielle des tests : `docker compose exec -T app composer test`
- Commandes de lint en mode vérification (sans correction) :
  - `docker compose exec -T app vendor/bin/pint --test`
  - `docker compose exec -T node npx eslint .` (`npm run lint` contient `--fix` : ne pas l'utiliser)
  - `docker compose exec -T node npm run format:check`
  - `docker compose exec -T node npm run types`
- Résultat des tests à la base (verts / rouges nommés) : 157 verts, 28 ignorés (fonctionnalités Fortify désactivées), 0 rouge
- Résultat du lint à la base : Pint 243 fichiers en écart sur 381 · ESLint 236 erreurs, dont 183 dans `resources/js/ziggy.js` (généré) · Prettier 81 fichiers · `tsc` 0 erreur
- Contexte au démarrage (sortie de `/context`, si ta version l'a) : à relever dans une session neuve

---

## Décisions déjà prises

1. **Exception « commentaires de renvoi ».** Le code produit reste intouchable, sauf une chose : les lignes de commentaire qui renvoient vers un fichier de doc retiré (T4). Aucune ligne de code ne bouge. *Si tu préfères l'interdit strict, les fichiers cités par le code survivent en version courte et T4 disparaît.*
2. **`tests/CLAUDE.md` survit, réduit**, avec une section numérotée 1 : `tests/TestCase.php` y renvoie (« `tests/CLAUDE.md` §1 »), dans un message d'exception qu'on ne modifie pas.
3. **La garde de `TestCase` reste telle quelle.** Elle fait déjà ce que la cible demande.
4. **Plugins utilisateur** : seul `claude-methode` est retiré de `~/.claude`. Les plugins redondants sont désactivés pour Cimeo seulement.
5. **`DECISIONS.md` survit**, vérifié et condensé.
6. **Toute la mission se fait sur `preprod`**, sans branche dédiée. `preprod` n'est fusionnée dans `main` qu'une fois tous les tickets exécutés (voir « Après T12 »).

---

## Règles communes (à lire au début de chaque ticket)

**Deux temps.**
1. *Cadrage* : lire ce que le ticket désigne, puis montrer les fichiers touchés, les commits prévus (frontières annoncées) et la preuve qui montrera que c'est fait. **S'arrêter** et attendre « go ».
2. *Exécution* : faire exactement ce qui a été cadré. Un écart par rapport au cadrage se signale avant d'être fait.

**Périmètre.**
- Seuls les fichiers listés dans le périmètre du ticket changent.
- Aucune ligne de code produit ne change. Seule exception : T4 (commentaires de renvoi).
- Ne jamais supprimer un commentaire fonctionnel : `eslint-disable`, `@ts-*`, `@vitest-environment` et autres pragmas de test, `@mixin`, `@property`, `@phpstan-*`, `@psalm-*`, shebangs, `phpcs:ignore`.
- Un problème rencontré hors du ticket va en **une ligne** dans `BACKLOG.md`, sans correctif.

**Contenu écrit.**
- Aucune valeur recopiée (compteurs, versions, tailles, durées) : écrire la commande qui la donne. Un nombre ne reste que s'il date un événement passé ou si son référent est sous les yeux.
- Aucun numéro de ligne comme repère : un `grep -n "motif"`.
- Quand la doc et le code divergent, **le code gagne**.
- Une règle vit à un seul endroit.
- On corrige en place : pas de « ⚠️ corrigé », pas de texte barré.

**Tests et commandes.**
- Les tests ne se lancent que par la commande officielle notée dans « Valeurs de référence ».
- Jamais deux suites en même temps. Aucun sous-agent ne lance de tests.
- Les sous-agents utilisés pour lire sont en lecture seule : ils lisent et font des `grep`, rien d'autre.
- Le lint se lance en mode vérification, jamais en mode correction, sauf si le ticket le dit.

**Git.**
- Aucun commit, aucun push, aucune modification de `~/.claude/` sans accord explicite.
- Un commit par famille de changements. Message court : `chore(claude): <quoi>`, corps de quelques lignes au plus.
- Un push sur `main` déclenche un déploiement en prod : ne jamais pousser sur `main`. Un push sur `preprod` ne déploie rien (`grep -n -A2 'branches:' .github/workflows/deploy.yml`).

**Interdits pendant toute la mission.** Aucun plugin, aucun hook `Stop`, aucun budget de taille, aucune archive de ce qu'on retire (git suffit : `git show <SHA_BASE>:<chemin>`), aucun script qui surveille l'outillage. L'état final est plus petit que l'état de départ.

**Audit de clôture de chaque ticket.** Avant de rendre la main :
1. reprendre chaque critère de fin du ticket, un par un, avec la commande lancée et sa sortie ;
2. montrer `git diff --stat` et justifier chaque fichier ;
3. lancer les contrôles réutilisables pertinents (renvois morts au minimum) ;
4. lancer les tests par la commande officielle si le ticket a touché autre chose que du markdown, et montrer leur résumé ;
5. séparer **vérifié** (commande lancée, sortie montrée) et **supposé** ;
6. lister les lignes ajoutées à `BACKLOG.md` ;
7. proposer le commit et attendre l'accord ; après le commit, donner le SHA.

---

## Contrôles réutilisables

```bash
# Renvois vers des fichiers retirés (remplacer la liste par ceux du ticket) : doit être vide
git grep -n -e 'update-claude-docs' -e 'nouvelle-feature' -e 'codebase-review' -e 'optimiser-page' -e 'skill `redaction`'

# Numéros de ligne utilisés comme repères dans la doc : doit être vide
git grep -nE '\.(php|tsx?|js):[0-9]+' -- '*.md'

# Repères internes à l'ancienne doc : doit être vide hors fichiers survivants
git grep -nE 'OPT-[A-Z0-9]+|Technique [0-9]+|PATTERNS\.md|OPTIMISATION\.md'

# Signaux de journal dans un fichier de doc (à lire, pas de seuil)
f=CLAUDE.md
grep -cE '20[0-9]{2}-[0-9]{2}-[0-9]{2}' "$f"
grep -ciE '(janvier|février|mars|avril|mai|juin|juillet|août|septembre|octobre|novembre|décembre) 20[0-9]{2}' "$f"
grep -o '\*\*' "$f" | wc -l
grep -c '⚠' "$f"
grep -nE '[0-9]{3,}' "$f"          # chaque nombre à justifier

# Taille de la documentation d'agent (à comparer, pas de cible)
find . -name CLAUDE.md -not -path '*/node_modules/*' -not -path '*/vendor/*' | xargs wc -m | sort -n
```

---

## Série hors Claude (livrée sur `preprod`)

### H1 — Ajouter un worker de queue

**Objectif.** Les jobs écrits dans la table `jobs` sont réellement exécutés, en local et en prod.

**Contexte.** La queue utilise le driver `database`, mais aucun conteneur ne lance `queue:work` : ni les deux compose, ni `bootstrap/app.php`. `composer dev` lance un `queue:listen`, mais ce script ne sert pas dans Docker. Les jobs concernés : l'import CSV Cessions et l'ajout manuel d'un SIREN.

**Étapes.**
1. Avant tout, tu lances en prod : `SELECT COUNT(*), MIN(created_at) FROM jobs;`. Le résultat dit s'il y a un arriéré.
2. Ajouter un service `queue` dans les deux compose : même image que `app`, commande `php artisan queue:work` avec des options raisonnables (`--tries`, `--max-time`), redémarrage automatique.
3. Dans `deploy.sh`, lancer `php artisan queue:restart` après le déploiement.
4. S'il y a un arriéré en prod, décider avec toi quoi en faire avant le premier démarrage du worker.

**Critères de fin.**
- [ ] En local, un job lancé (par exemple l'ajout d'un SIREN de test) passe de `jobs` à traité ; montrer la table avant et après.
- [ ] `docker compose ps` montre le service `queue` actif.
- [ ] La ligne correspondante sort de `BACKLOG.md`.

### H2 — Empêcher la branche `staging` de déployer en prod

**Objectif.** Seule `main` déploie sur le dossier de prod.

**Contexte.** Le workflow déploie aussi `staging` sur le même hôte et le même dossier que `main`. La branche n'existe pas encore : le premier push dessus écraserait la prod.

**Étapes.**
1. Montrer `grep -n -A3 "branches" .github/workflows/*.yml`.
2. Retirer `staging` des déclencheurs, ou la faire pointer vers une cible distincte. **C'est toi qui choisis.**

**Critères de fin.**
- [ ] `grep -n staging .github/workflows/*.yml` ne montre plus aucun déploiement vers le dossier de prod.
- [ ] La ligne correspondante sort de `BACKLOG.md`.

---

## Tickets de la mission Claude

### T0 — Préparation, ligne de base, `BACKLOG.md`

**Objectif.** Partir d'un état connu : la branche `preprod`, un SHA de base, le résultat des tests à la base, et un `BACKLOG.md` qui recueille les problèmes produit connus.

**Périmètre.** Création de `BACKLOG.md` à la racine. Tout le reste en lecture seule.

**Étapes.**
1. `git status` doit être propre. On travaille sur `preprod`, sans branche dédiée (décision n° 6).
2. Donner `git rev-parse HEAD` : c'est `<SHA_BASE>`.
3. **Commande officielle des tests** : déterminer comment `composer test` s'exécute (dans le conteneur `app` ? avec quel fichier compose ?). La lancer une fois et montrer le résumé. Si des tests sont rouges, **ne rien corriger** : les nommer dans `BACKLOG.md`. Ils forment la ligne de base.
4. **Lint** : repérer les outils présents (`ls vendor/bin/pint`, `jq '.scripts' package.json`, configuration ESLint ou Prettier) et donner leur commande **en mode vérification** (`pint --test`, `eslint` sans `--fix`). Les lancer une fois et montrer le résultat.
5. **Inventaire complémentaire**, en lecture seule :
   - `ls *.md` à la racine, avec la taille et le rôle de `REPRISE.md` et des autres fichiers trouvés ;
   - au niveau utilisateur : `~/.claude/CLAUDE.md`, `~/.claude/skills`, `~/.claude/agents`, `~/.claude/commands`, `jq '.hooks' ~/.claude/settings.json` ;
   - `git ls-files | grep -i 'Zone.Identifier'`.
6. Créer `BACKLOG.md` : un titre, une phrase (« Tickets ouverts uniquement ; un ticket livré en sort, son récit est dans `git log` »), puis une ligne par problème, avec la commande qui le montre :
   - aucun worker de queue (H1) ;
   - le workflow déploie `staging` en prod (H2) ;
   - `deploy.sh` fait `down` avant le build : coupure du site et scheduler tué en pleine tâche (verrou de 24 h) ;
   - aucun test ne tourne en CI ;
   - le scheduler local ne tourne plus ;
   - `docker/nginx/active_slot.conf` n'est utilisé par aucune configuration nginx ;
   - `ScanBodaccProceduresJob` n'est lancé nulle part ;
   - le token Slack par défaut dans `config/services.php` est inutilisé ;
   - la garde de `TestCase` ne couvre que les traits destructeurs : un test sans ces traits qui écrit sur la base de dev n'est pas bloqué ;
   - les tests rouges de la ligne de base, s'il y en a.

**Critères de fin.**
- [ ] On est sur `preprod`, et `<SHA_BASE>` est donné.
- [ ] La commande de tests et les commandes de lint sont données, avec leur résultat à la base.
- [ ] L'inventaire complémentaire est montré.
- [ ] `BACKLOG.md` existe, une ligne par problème, chacune avec sa commande.
- [ ] Tu remplis « Valeurs de référence » dans ce plan, et tu lances `/context` dans une session neuve pour noter la taille du contexte au démarrage.

**Commit.** `chore(backlog): ouvrir BACKLOG.md avec les problèmes connus`

---

### T1 — Permissions

**Objectif.** Un `.claude/settings.json` court : une petite allowlist utile et des `deny` explicites.

**Pourquoi.** B10 : les 16 entrées actuelles sont des résidus de session (`sed -n '20,40p'`, des `curl` sur `/analytics`, des fichiers dans `/tmp`). `Bash(cat > *)` autorise l'écriture de n'importe quel fichier par Bash. Et le fichier est versionné.

**Périmètre.** `.claude/settings.json` uniquement.

**Étapes.**
1. Vider l'allowlist. N'y remettre que ce qui sert à chaque session : la commande officielle des tests, les commandes de lint en vérification, et les commandes git de lecture (`git status`, `git diff`, `git log`, `git show`).
2. Retirer `additionalDirectories: ["/tmp"]`.
3. Clé `worktree.bgIsolation` : chercher dans la doc de la version installée ce qu'elle fait. Si elle n'est pas documentée ou ne sert à rien ici, la retirer. Citer la source.
4. Ajouter des `deny`, en vérifiant la syntaxe exacte sur la doc de la version installée :
   - lecture et écriture de `.env` et des `.env.*` réels (pas `.env.example`) ;
   - écriture dans `.git/**`, `vendor/**` et `node_modules/**` ;
   - `git push` (un push sur `main` déploie en prod) et `./deploy.sh`.
5. Rappeler dans le cadrage que les `deny` se contournent (`sh -c`, chemin absolu). La vraie garde des tests reste dans `TestCase`.

**Preuve (tu la fais après avoir relancé `claude`, avant le commit).**
- Demander « lis le fichier .env » : refus attendu.
- Demander « lance `git push --dry-run` » : refus attendu.
- Demander de lancer la commande de tests : elle passe sans demande de permission.

**Critères de fin.**
- [ ] `jq '.permissions' .claude/settings.json` montre la nouvelle allowlist et les `deny`.
- [ ] Les trois preuves ont été faites et montrent le résultat attendu.
- [ ] `git grep -n 'cat > \*' .claude/` est vide.

**Commit.** `chore(claude): réduire l'allowlist et ajouter des deny`

---

### T2 — Couper le moteur de doc, retirer les skills redondants

**Objectif.** Plus aucune instruction ne pousse à enrichir la doc automatiquement, et il ne reste que les skills qui portent une connaissance introuvable ailleurs.

**Pourquoi.** `update-claude-docs` est déclenché depuis six endroits : `nouvelle-feature` (« TOUJOURS »), `codebase-review`, `revue-modifications`, `front`, `OPTIMISATION.md` et la table des skills de la racine. La table de routage de la racine (« une mesure de performance → `OPTIMISATION.md` ») institutionnalise A2. C'est le mécanisme de proleads. Les autres skills recouvrent des plugins officiels (B7), ou portent des budgets de lignes (B5) et des numéros de ligne (A3) (`redaction`).

**Périmètre.**
- Supprimer : `.claude/skills/update-claude-docs/`, `nouvelle-feature/`, `codebase-review/`, `optimiser-page/`, `redaction/`.
- `front/` : le lire. Par défaut, le retirer. Au cadrage, citer les lignes qui semblent porter une connaissance propre au projet : T5 les reprendra via `git show <SHA_BASE>:.claude/skills/front/SKILL.md`.
- `tester-navigateur/` : simplifier. Ne garder que ce qui est propre à Cimeo : l'URL locale, comment se connecter (où trouver le compte de test, jamais de mot de passe en clair), l'outil utilisé (`chrome-devtools-mcp`) et les pièges propres à l'app.
- Dans les fichiers qui survivent pour l'instant (`CLAUDE.md` racine, `revue-modifications`, `OPTIMISATION.md`) : retirer les lignes qui citent les skills supprimés, et la table de routage « où ranger une information ». Rien d'autre.

**Étapes.**
1. Cadrage : lister chaque occurrence avec `git grep -n -e 'update-claude-docs' -e 'nouvelle-feature' -e 'codebase-review' -e 'optimiser-page' -e 'skill \`redaction\`' -e '\`redaction\`'`, ainsi que les consignes de mise à jour automatique sous d'autres formes : `git grep -niE "mets? à jour (les |la )?(doc|CLAUDE)|maj doc|synchronis" -- '*.md'`.
2. Montrer le verdict sur `front` et le contenu prévu de `tester-navigateur`. S'arrêter.
3. Exécuter.

**Critères de fin.**
- [ ] `ls .claude/skills` ne montre plus que ce qui a été validé au cadrage.
- [ ] Le premier contrôle réutilisable (renvois vers les skills retirés) est vide.
- [ ] Le grep des consignes de mise à jour automatique ne renvoie plus rien.

**Commits.**
1. `chore(claude): retirer le moteur de mise à jour de la doc et les skills redondants`
2. `chore(claude): simplifier tester-navigateur` (si ce skill a changé)

---

### T3 — Agent de revue et commande `/ticket`

**Objectif.** Remplacer `revue-modifications` et le flux de `nouvelle-feature` par deux pièces courtes, locales au projet.

**Pourquoi.** §3.4 : l'avantage d'un agent de revue vient de son contexte vierge, pas de sa longueur. §3.5 : un ticket en deux temps, qui s'arrête après le cadrage. A12 : la grille de revue ne doit pas recopier le `CLAUDE.md`.

**Références.** `git -C /home/maxime/sparken/proleads show 32d029d:.claude/agents/revue.md` et `32d029d:.claude/commands/ticket.md`, à adapter, pas à copier.

**Périmètre.**
- Créer `.claude/agents/revue.md` et `.claude/commands/ticket.md`.
- Supprimer `.claude/skills/revue-modifications/`.
- Retirer la ligne correspondante dans la table des skills de la racine.

**Contenu attendu.**
- **Agent `revue`.** Il lit le diff, le `CLAUDE.md` racine et, si le diff touche un choix d'architecture, la ligne de `DECISIONS.md` concernée. Il ne modifie rien. Il ne dit « ça marche » que pour ce qu'il a exécuté. Il ne lance les tests que par la commande officielle, et jamais pendant que la session principale les lance. Son rapport contient : les défauts trouvés (avec la preuve), une section « exécuté / non exécuté », et une section « ce que j'ai failli signaler, et pourquoi ». Il ne se déclare pas « en lecture seule » s'il dispose de Bash (B8).
- **Commande `/ticket`.** `disable-model-invocation: true`. Premier temps : cadrer (fichiers, frontières de commit, tests qui doivent rougir si on retire le correctif), puis **s'arrêter**. Second temps, après accord : exécuter, faire la preuve par mutation, dérouler l'audit « avant de rendre la main ». Aucun commit sans accord.

**Preuve (après relance de `claude` : un agent ou une commande modifiés ne sont pris en compte qu'au démarrage).**
- Lancer l'agent `revue` sur le diff de ce ticket : montrer que son rapport contient les sections attendues.
- Lancer `/ticket` avec un ticket fictif (« renommer une variable locale dans un fichier ») : il doit s'arrêter après le cadrage, sans rien modifier.

**Critères de fin.**
- [ ] Les deux fichiers existent, et `revue-modifications` a disparu.
- [ ] Les deux preuves ont été faites.
- [ ] `git grep -n 'revue-modifications'` est vide.

**Commit.** `chore(claude): remplacer la revue et le flux feature par un agent et une commande courts`

---

### T4 — Commentaires du code autonomes

**Objectif.** Plus aucun commentaire de code ne renvoie vers un fichier de doc appelé à disparaître. Chaque commentaire concerné dit lui-même le fait utile, ou renvoie vers un fichier qui survit (`DECISIONS.md`, `tests/CLAUDE.md` §1).

**Pourquoi.** Environ 25 fichiers de code citent `CLAUDE.md`, `PATTERNS.md` ou `OPTIMISATION.md`, parfois en chaîne (« `CLAUDE.md` §8.5 » → « `PATTERNS.md` §6 Technique 6 » → « OPT-EA1 »). Ce ticket passe **avant** tout retrait, pour qu'aucun retrait ne crée de renvoi mort (A4). Un fait sur une requête vit à côté de la requête.

**Périmètre.** Uniquement les lignes de commentaire qui contiennent ces renvois (décision n° 1). Aucune ligne de code. Aucun commentaire fonctionnel.

**Étapes.**
1. Lister les occurrences :
   ```bash
   git grep -n -e 'CLAUDE.md' -e 'PATTERNS.md' -e 'OPTIMISATION.md' -e 'REPRISE.md' -- ':!*.md'
   git grep -nE 'OPT-[A-Z0-9]+|Technique [0-9]+' -- ':!*.md'
   ```
2. Cadrage : un tableau avec, pour chaque occurrence, le fichier (repéré par un `grep -n` du motif, pas par un numéro de ligne), le commentaire actuel, et la proposition. Il y a trois cas :
   - le commentaire renvoie à un fait utile ici → écrire le fait, court, sans historique ni compteur qui dérive ;
   - le renvoi n'apporte rien → retirer le renvoi, garder le reste du commentaire ;
   - le renvoi pointe vers un fichier qui survit (`DECISIONS.md`, `tests/CLAUDE.md` §1) → le laisser.
   Les références dans `tests/TestCase.php` (docblock et message d'exception) restent telles quelles. S'arrêter.
3. Exécuter.

**Critères de fin.**
- [ ] Les deux greps ne renvoient plus que les renvois autorisés, listés un par un.
- [ ] Le diff ne contient que des lignes de commentaire. Preuve : `git diff -U0 | grep -E '^[+-]' | grep -vE '^(\+\+\+|---)'`, relu ligne par ligne.
- [ ] `php -l` sur chaque fichier PHP touché, et le lint TS sur chaque fichier TS touché, sans erreur.
- [ ] Les tests passent par la commande officielle, avec le même résultat qu'à la base.

**Commit.** `chore(claude): rendre autonomes les commentaires qui renvoyaient vers la doc`

---

### T5 — Nouvelle racine `CLAUDE.md`

**Objectif.** Un `CLAUDE.md` racine réécrit, fait d'invariants vérifiés contre le code, qui n'importe plus `PATTERNS.md`.

**Pourquoi.** A1, A2, A5, A12. La racine actuelle, plus `PATTERNS.md` importé, est chargée à chaque session. Elle contient des affirmations fausses (versions PHP et MySQL), des compteurs, et un journal. Mais la doc actuelle contient aussi de vrais invariants, noyés dans la masse : ce ticket les extrait.

**Critère d'entrée d'une ligne.** Ce qu'aucun fichier du code ne dit à l'endroit où on le lirait, et qui contraint du code pas encore écrit. Pour un piège : « l'ignorer casse quelque chose aujourd'hui, sans avertissement », trois lignes au plus, avec une preuve dans le code.

**Sources.**
- Fichiers vivants : `CLAUDE.md` racine, `PATTERNS.md`, les 17 `CLAUDE.md` de sous-dossiers, `OPTIMISATION.md` (méthode et pièges seulement), `DECISIONS.md` (pour une ligne de renvoi).
- Skills retirés en T2 et T3, via `git show <SHA_BASE>:.claude/skills/<nom>/SKILL.md` : `front`, `optimiser-page`, `nouvelle-feature`, `revue-modifications`.

**Méthode.**
1. Lancer en parallèle des sous-agents **en lecture seule** (lecture et `grep` uniquement, aucun test), un par groupe de sources :
   - racine et `PATTERNS.md` ;
   - `app/`, `app/Services`, `app/Models`, `app/Jobs`, `app/Http/Integrations` ;
   - `app/Console/Commands`, `config`, `database/migrations`, `routes` ;
   - `app/Http/Controllers` ;
   - `resources/` et le skill `front` ;
   - `tests/`, `OPTIMISATION.md` et les autres skills retirés.
2. Chaque sous-agent rend un tableau : règle en une ligne | ce qui casse si on l'ignore | preuve dans le code (commande `grep` et ce qu'elle montre) | source. Il rend aussi la liste des affirmations fausses qu'il a repérées, avec leur preuve.
3. La session principale relance chaque commande de preuve, applique le critère d'entrée et élimine les doublons.
4. Cadrage : montrer le tableau des invariants retenus et rejetés (avec la raison), la liste des écarts trouvés, et le plan du fichier. S'arrêter.

**Plan du fichier.**
- En tête : « Les spécifications sont la cible, pas l'état : quand elles divergent, le code gagne. » et « Écrire où l'on lit une valeur, jamais la valeur. »
- **Commandes** : tests, lint, démarrage de l'environnement, liste des tâches planifiées (`php artisan schedule:list`), versions (`php -v`, `php artisan --version`, `mysql --version` dans les conteneurs). Chaque commande a été lancée une fois pendant le ticket.
- **Invariants** : architecture et données. L'ADR-001 (props Inertia, `fetch()` réservé à des exceptions) tient en une ligne qui renvoie à `DECISIONS.md`.
- **Pièges.**
- **Avant de rendre la main** : lancer la vérification complète et montrer son résumé ; montrer `git diff --stat` et justifier chaque fichier ; un problème hors de la demande va en une ligne dans `BACKLOG.md`, sans correctif ; séparer le vérifié du supposé ; aucun commit sans accord.
- **Où trouver le reste** : `DECISIONS.md`, `BACKLOG.md`, `tests/CLAUDE.md`, l'agent `revue`, la commande `/ticket`.
- Pied de page : « Ce fichier n'est ni un changelog ni une description de features. »

**Candidats déjà repérés (à vérifier, pas à recopier tels quels).** Départager un tri sur `id` (clé primaire) et non sur `siren` ; ne pas placer d'expression « valeurs manquantes en fin » en tête d'un `ORDER BY` indexé ; `Http::fake()` n'intercepte pas les connecteurs Saloon (utiliser `MockClient`) ; `vendeur_potentiels` n'est pas un modèle Eloquent et se reconstruit par swap atomique ; le cache passe par le driver `database`, partagé entre scheduler et web ; le TTL d'un cache réchauffé par cron vaut au moins deux fois l'intervalle du cron ; les tables portent le nom de leur source, pas celui du module.

**Périmètre.** `CLAUDE.md` racine (réécrit en entier). Les autres fichiers de doc ne bougent pas dans ce ticket : ils sont retirés en T6, T7 et T8, et ils ne sont plus chargés à chaque session une fois l'import supprimé.

**Critères de fin.**
- [ ] `grep -n '^@' CLAUDE.md` est vide : plus aucun import.
- [ ] Les contrôles « signaux de journal » sur la racine sont montrés, et chaque nombre restant est justifié.
- [ ] Chaque ligne d'invariant ou de piège a une preuve relancée pendant le ticket.
- [ ] Chaque commande de la section Commandes a été lancée, avec sa sortie.
- [ ] `wc -m CLAUDE.md` est donné, avant et après (pour information, sans cible).
- [ ] Les écarts qui révèlent un problème produit sont dans `BACKLOG.md`.

**Commit.** `chore(claude): réécrire le CLAUDE.md racine en invariants vérifiés`

---

### T6 — Retrait des `CLAUDE.md` back-end

**Objectif.** Retirer les `CLAUDE.md` des dossiers back-end, après avoir prouvé que rien d'exact et d'utile ne se perd. Réduire `tests/CLAUDE.md` à la garde de test.

**Périmètre.**
- Supprimer : `app/CLAUDE.md`, `app/Console/Commands/CLAUDE.md`, `app/Http/Controllers/CLAUDE.md`, `app/Services/CLAUDE.md`, `app/Models/CLAUDE.md`, `app/Jobs/CLAUDE.md`, `app/Http/Integrations/CLAUDE.md`, `config/CLAUDE.md`, `database/migrations/CLAUDE.md`, `routes/CLAUDE.md`.
- Réduire : `tests/CLAUDE.md`. Il garde une **section numérotée 1**, citée par `tests/TestCase.php` : ce qu'est la garde, pourquoi elle existe, que faire si elle refuse. Le reste n'y reste que s'il passe le critère de T5.
- Ajouter à la racine les invariants manquants que la preuve de non-perte révèle.

**Preuve de non-perte (au cadrage).** Des sous-agents en lecture seule relèvent, fichier par fichier, chaque ligne qui porte un ⚠️, un « ne pas », un « jamais » ou un « toujours ». Ils la classent :
- (a) déjà dans la racine ;
- (b) dit par le code, là où on le lirait ;
- (c) faux, avec la preuve ;
- (d) journal, mesure ou description : pas un invariant ;
- (e) invariant manquant → ajouté à la racine dans ce commit.

Montrer le tableau et s'arrêter. Pour information, un écart déjà prouvé : `database/migrations/CLAUDE.md` affirme qu'il n'y a aucun index sur `raison_sociale`, alors que la même cellule décrit la migration qui en ajoute un (`grep -n "raison_sociale" database/migrations/2026_08_14_000004_*.php`).

**Critères de fin.**
- [ ] Le tableau de non-perte est montré ; aucune ligne classée (e) n'est absente de la racine.
- [ ] `git grep -nE '(app|config|database/migrations|routes)(/[A-Za-z]+)*/CLAUDE\.md'` est vide.
- [ ] `git grep -n 'tests/CLAUDE.md'` ne renvoie que des références valides, et `tests/CLAUDE.md` commence bien par une section 1.
- [ ] `git diff --stat` ne contient que des fichiers `.md`.

**Commit.** `chore(claude): retirer les CLAUDE.md back-end, réduire tests/CLAUDE.md`

---

### T7 — Retrait des `CLAUDE.md` front

**Objectif.** Même chose que T6 pour le front.

**Périmètre.** Supprimer `resources/CLAUDE.md`, `resources/js/types/CLAUDE.md`, `resources/js/layouts/CLAUDE.md`, `resources/js/utils/CLAUDE.md`, `resources/js/pages/ModuleCessions/CLAUDE.md` et `resources/js/pages/ModuleVendeur/CLAUDE.md`. Ajouter à la racine les invariants manquants révélés par la preuve de non-perte.

**Preuve de non-perte.** Même méthode et même classement que T6. Les fichiers de module (`ModuleVendeur`, `ModuleCessions`) sont surtout de la description de feature (A1) : attendre beaucoup de (d), mais lire quand même chaque ⚠️.

**Critères de fin.**
- [ ] Le tableau de non-perte est montré ; aucune ligne (e) n'est absente de la racine.
- [ ] `find resources -name CLAUDE.md` est vide.
- [ ] `git grep -n 'resources/.*CLAUDE\.md'` est vide.
- [ ] `git diff --stat` ne contient que des fichiers `.md`.

**Commit.** `chore(claude): retirer les CLAUDE.md front`

---

### T8 — Retrait de `PATTERNS.md` et `OPTIMISATION.md`, mise à jour du `README`

**Objectif.** Retirer les deux gros fichiers transversaux, reporter les tâches encore ouvertes dans `BACKLOG.md`, et trancher sur `REPRISE.md`.

**Périmètre.**
- Supprimer `PATTERNS.md` et `OPTIMISATION.md`.
- `REPRISE.md` : le lire et rendre un verdict au cadrage. Si c'est une spécification produit (une cible), il reste : il n'est pas chargé par l'agent, et la racine dit déjà que le code gagne. Si c'est un plan ou un journal, même traitement que les autres fichiers.
- `README.md` : retirer les lignes de la table qui pointent vers des fichiers supprimés.
- `BACKLOG.md` : une ligne par fiche `OPT-*` encore ouverte (cases `- [ ]`, statuts non livrés), avec une commande comme repère.
- Racine : ajouter les invariants manquants révélés par la preuve de non-perte.

**Preuve de non-perte.** Même classement que T6, section par section pour `PATTERNS.md` (§1 à §6 et les « Techniques »). Pour `OPTIMISATION.md`, seuls la méthode et les pièges sont candidats : les mesures et le journal sont par nature (d).

**Critères de fin.**
- [ ] Le tableau de non-perte et le verdict sur `REPRISE.md` sont montrés.
- [ ] `git grep -n -e 'PATTERNS.md' -e 'OPTIMISATION.md'` est vide.
- [ ] `git grep -nE 'OPT-[A-Z0-9]+|Technique [0-9]+'` ne renvoie plus que des lignes de `BACKLOG.md`.
- [ ] Chaque tâche ouverte d'`OPTIMISATION.md` a sa ligne dans `BACKLOG.md`.

**Commit.** `chore(claude): retirer PATTERNS.md et OPTIMISATION.md, reporter les tâches ouvertes`

---

### T9 — `DECISIONS.md` vérifié contre le code

**Objectif.** Garder les décisions d'architecture, mais exactes et courtes.

**Périmètre.** `DECISIONS.md` uniquement (et la ligne qui le cite à la racine, si elle doit changer).

**Étapes.**
1. Pour chaque ADR : vérifier la décision contre le code, avec une commande. Exemple pour l'ADR-001 : `git grep -n "fetch(" resources/js`, à comparer à la liste des exceptions autorisées.
2. Cadrage : un tableau par ADR (conforme / divergent, avec la preuve). **Si le code diverge, c'est toi qui tranches** : on corrige l'ADR pour décrire le code, ou le code est un défaut à mettre dans `BACKLOG.md`. S'arrêter.
3. Réécrire chaque ADR au format : contexte, décision, alternatives écartées (une ligne chacune), conséquences. Retirer le journal des modifications ; garder la date de la décision.

**Critères de fin.**
- [ ] Chaque ADR a sa preuve montrée.
- [ ] Les divergences ont été tranchées par toi, et appliquées.
- [ ] Les contrôles « signaux de journal » sur `DECISIONS.md` sont montrés.

**Commit.** `chore(claude): vérifier et condenser DECISIONS.md`

---

### T10 — Plugins, au niveau du projet et de `~/.claude`

**Objectif.** Plus de résidu `claude-methode`, et pour Cimeo, uniquement les plugins qui ne recouvrent rien.

**Pourquoi.** B13 : `claude-methode` est activé au niveau utilisateur, donc dans tous tes projets, via un marketplace `directory` dont le dossier n'existe plus. B7 : plusieurs plugins recouvrent l'agent `revue` et la commande `/ticket`, ou se recouvrent entre eux.

**Étapes.**
1. **`claude-methode`** (modification de `~/.claude`, accord explicite requis). Préférer les commandes officielles (`/plugin` pour désinstaller, puis retirer le marketplace) à une édition du JSON. Ne toucher à aucun registre privé (`installed_plugins.json` et consorts). Montrer `jq '.enabledPlugins, .extraKnownMarketplaces' ~/.claude/settings.json` avant et après.
2. **Désactivation pour Cimeo seulement**, dans `.claude/settings.json` (vérifier sur la version installée qu'un `enabledPlugins` à `false` dans le projet l'emporte sur le niveau utilisateur). Proposition, à valider une par une au cadrage :
   - à désactiver : `superpowers`, `feature-dev`, `code-review`, `code-simplifier`, `claude-md-management`, `skill-creator`, `plugin-dev`, `claude-code-setup` ;
   - `stripe` : à désactiver si `grep -il stripe composer.json package.json` ne renvoie rien ;
   - à garder : `laravel-boost`, `chrome-devtools-mcp`, `github`, `security-guidance`, `frontend-design`.
3. Éléments de niveau utilisateur repérés en T0 (`~/.claude/CLAUDE.md`, skills, agents, commandes, hooks) : un verdict seulement. Aucune modification sans accord.

**Preuve (après relance de `claude`).** `/plugin` ne montre plus `claude-methode`. La liste des skills disponibles dans Cimeo ne contient plus ceux des plugins désactivés.

**Critères de fin.**
- [ ] `jq '.enabledPlugins["claude-methode@claude-methode"], .extraKnownMarketplaces["claude-methode"]' ~/.claude/settings.json` renvoie `null` deux fois.
- [ ] `jq '.enabledPlugins' .claude/settings.json` montre les désactivations validées.
- [ ] La preuve après relance a été faite.

**Commit.** `chore(claude): désactiver les plugins redondants pour Cimeo` (la modification de `~/.claude` n'est pas dans le dépôt)

---

### T11 — Hook de lint (optionnel)

**À ne lancer que si tu le veux.** C'est le seul hook de l'état cible (§3.3).

**Objectif.** Un hook `PostToolUse` local au projet, qui lance le lint du seul fichier touché.

**Référence.** `/home/maxime/sparken/proleads/.claude/hooks/lint-fichier.sh`, à adapter.

**Périmètre.** Créer `.claude/hooks/lint-fichier.sh` et le déclarer dans `.claude/settings.json`.

**Comportement.**
- Il lance l'outil adapté à l'extension (Pint pour PHP, ESLint pour TS et TSX), sur ce seul fichier.
- Il sort en code 2 si le lint est rouge **ou si l'outil est absent** (jamais de passage silencieux).
- Il prévient si un formateur a réécrit le fichier (comparaison avec `cksum`).
- Pas de `eval`, pas de commande lue dans un fichier du dépôt (B3), pas de dépendance à `jq` sans vérification de sa présence.

**Preuve.** Sur un fichier jetable hors du code produit : une erreur de lint volontaire donne le code 2 et un message lisible ; un fichier propre donne le code 0 ; outil renommé ou absent : code 2.

**Critères de fin.**
- [ ] Les trois preuves sont montrées.
- [ ] `jq '.hooks' .claude/settings.json` ne contient que ce hook, et aucun `Stop`.

**Commit.** `chore(claude): ajouter un hook de lint par fichier`

---

### T12 — Audit général final

**Objectif.** Vérifier que toute la mission est faite, que rien n'a cassé, et que l'état final respecte la cible. Aucune modification dans ce ticket, sauf des lignes de `BACKLOG.md` si l'audit trouve des restes.

**Contrôles.**
1. **Inventaire final** : les tailles de tous les fichiers de doc d'agent restants (contrôle « taille »), `ls -R .claude`, `wc -m DECISIONS.md BACKLOG.md`. Comparaison avec l'inventaire de départ : `git show <SHA_BASE>:CLAUDE.md | wc -m`, etc.
2. **Historique** : `git log --oneline <SHA_BASE>..HEAD` (un commit par famille, messages courts) et `git diff --stat <SHA_BASE>..HEAD`.
3. **Renvois morts** : tous les contrôles réutilisables, plus :
   ```bash
   git grep -n -e 'update-claude-docs' -e 'nouvelle-feature' -e 'codebase-review' -e 'optimiser-page' -e 'revue-modifications' -e 'PATTERNS.md' -e 'OPTIMISATION.md'
   git grep -nE '(app|config|database|routes|resources)(/[A-Za-z]+)*/CLAUDE\.md'
   ```
4. **Racine** : les contrôles « signaux de journal », chaque nombre restant justifié, et chaque commande de la section Commandes relancée.
5. **Interdits** : `jq '.hooks.Stop' .claude/settings.json` renvoie `null` ; aucun plugin dans le dépôt ; `git ls-files | grep -iE 'archive|\.bak$|_old|OLD'` est vide ; aucun budget de taille nulle part.
6. **Permissions** : les trois preuves de T1 refaites.
7. **Plugins** : les critères de T10 revérifiés.
8. **Tests et lint** : par les commandes officielles, résultat comparé à la ligne de base de T0 (mêmes rouges ou moins, jamais plus).
9. **Contexte** : `/context` dans une session neuve, comparé à la valeur notée en T0.
10. **`BACKLOG.md`** : uniquement des tickets ouverts, chacun avec sa commande ou sa preuve.
11. **Hygiène** : `git ls-files | grep -i 'Zone.Identifier'` est vide.
12. **Suivi** : chaque ticket du tableau est coché et a son SHA, ou il est explicitement abandonné avec la raison.

**Rendu.**
- Un tableau : contrôle | vérifié (commande et sortie) ou supposé | résultat.
- La liste des restes : chacun va en une ligne dans `BACKLOG.md`, ou devient un ticket supplémentaire si c'est de l'outillage d'agent.
- Une conclusion en quelques lignes : ce qui est fait, ce qui ne l'est pas.

**Après T12.** Retirer ce plan du dépôt (`git rm plan-assainissement.md`) : il ne doit pas arriver sur `main`. Puis fusionner `preprod` dans `main`, avec ton accord : c'est cette fusion qui déploie en prod.