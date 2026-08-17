---
name: redaction
description: >
  Écrit et allège les commentaires de code et la documentation markdown de Cimeo.
  À utiliser quand l'utilisateur demande de simplifier / raccourcir / nettoyer des commentaires,
  d'écrire l'en-tête d'une classe ou d'une méthode, de « rendre la doc plus lisible », d'alléger
  un CLAUDE.md, ou dès qu'on ajoute un commentaire de plus de deux lignes à du nouveau code.
  Impose : (1) un fait à un seul endroit — le commentaire pointe vers la doc au lieu de la
  recopier, (2) des budgets de lignes par type de commentaire, (3) une liste de ce qui se
  supprime et de ce qui se garde toujours (chiffres mesurés, pièges de données, invariants).
allowed-tools: Read, Grep, Glob, Edit, Bash
---

# Rédaction — commentaires & doc — Cimeo

Objectif : **des commentaires courts qui ne perdent aucun détail important.**

Le projet n'a pas un problème de commentaires manquants (1 435 `//` + 737 docblocks en PHP), il a
un problème de **duplication** : ~8 000 lignes de markdown (`CLAUDE.md`, `PATTERNS.md`,
`OPTIMISATION.md`, `DECISIONS.md`) et des docblocks qui les réexpliquent. Chaque fait écrit deux
fois est un fait qui divergera.

> RÈGLE D'OR : **un fait, un seul endroit.** Le commentaire dit ce que le code ne dit pas et
> renvoie à la doc pour le pourquoi durable. Il ne le recopie jamais.

Complète `update-claude-docs` (qui synchronise le **contenu** de la doc avec le code) : ce skill-ci
traite la **forme et la densité**, des deux côtés.

---

## 1. Où va quoi

Avant d'écrire une ligne, décider de sa destination. Le tableau §14 du `CLAUDE.md` racine, étendu
au code :

| Nature de l'information | Destination |
|-------------------------|-------------|
| Ce que fait ce fichier / cette méthode, et le piège de son usage | **Commentaire**, 2-8 lignes |
| Un champ trompeur, une couverture partielle de donnée | `CLAUDE.md` §8.5 |
| Un invariant de code (tri, pagination, cache, index) | `PATTERNS.md` |
| Le raisonnement complet derrière une optimisation, les chiffres avant/après | `OPTIMISATION.md` (fiche `OPT-*`) |
| Une alternative écartée et pourquoi | `DECISIONS.md` (ADR) |
| Une convention locale à un dossier | Le `CLAUDE.md` du dossier |
| « Ce qui a été fait le 14 août », « anciennement », « corrigé suite à » | **Nulle part** — `git log` |

Quand l'explication déborde du budget de lignes, **le surplus part dans la doc et le commentaire
garde la référence** (`PATTERNS.md §6 Technique 6`, `OPTIMISATION.md OPT-EA1`, `CLAUDE.md §8.5`).
Une référence de 6 mots remplace 15 lignes et ne peut pas diverger.

---

## 2. Budgets

| Type | Budget | Contenu |
|------|--------|---------|
| En-tête de classe / fichier | **≤ 8 lignes** | Rôle en une phrase, nature de la donnée manipulée, les ⚠️ pièges d'usage |
| Docblock de méthode | **≤ 4 lignes** | Ce que la signature ne dit pas. Plus le `@return array{...}` s'il porte une shape |
| Commentaire inline | **≤ 2 lignes** | Un « pourquoi » ponctuel, jamais un « quoi » |
| Section de markdown | **≤ 15 lignes** avant un tableau ou un exemple | La prose explique, le tableau porte les faits |

Dépassement autorisé **seulement** pour un piège mesuré qu'aucune doc ne couvre encore — et dans ce
cas, l'écrire dans la doc et raccourcir le commentaire est le meilleur mouvement.

---

## 3. Le gabarit

Une phrase de rôle, une ligne vide, les avertissements. Un `⚠️` = un risque distinct.

```php
/**
 * <Rôle en une phrase, avec le chiffre qui donne l'échelle.>
 *
 * <Nature de la donnée / contrainte structurante, 1-2 lignes.>
 *
 * ⚠️ <Piège 1 — ce qui casse si on ne le sait pas.> <Référence doc si le pourquoi est long.>
 * ⚠️ <Piège 2 — un risque VRAIMENT différent du premier.>
 */
```

### Avant / après réel

`SireneRepository` — 24 lignes → 9, sans perdre un seul fait actionnable :

```php
// ❌ AVANT — le « pourquoi » de PATTERNS.md §6 et d'OPT-EA1 recopié en entier
/**
 * Module « Entreprises actives » — lecture de la table de référence SIRENE.
 *
 * `sirene_entreprises` est une table de RÉFÉRENCE reconstruite par import mensuel,
 * pas un agrégat de l'activité de la plateforme : aucun score, aucun signal, aucune
 * jointure avec `companies`. Elle décrit le marché tel que l'INSEE le publie.
 *
 * Comme `vendeur_potentiels`, elle n'a volontairement PAS de modèle Eloquent :
 * c'est une table de données de référence, lue via `DB::table`.
 *
 * Deux pièges de performance sur 4,3 M de lignes (PATTERNS.md §6) :
 *
 * ⚠️ Le paginateur est construit À LA MAIN : `paginate()` compte les lignes à chaque appel, soit
 *    un parcours de 4,3 M de lignes à CHAQUE chargement sans filtre. Le total est donc caché quand
 *    aucun filtre n'est posé, et compté normalement sinon (le filtre rend le comptage sélectif).
 *
 * ⚠️ Le tri PAR DÉFAUT (`date_creation`, index `(date_creation)`) n'a AUCUNE garde
 *    « valeurs manquantes en fin » en tête d'ORDER BY, qui rendrait l'index inutilisable. [...]
 */

// ✅ APRÈS — les faits restent, le raisonnement est là où il vit déjà
/**
 * Module « Entreprises actives » — lecture de `sirene_entreprises` (4,3 M lignes).
 *
 * Table de RÉFÉRENCE (import mensuel INSEE) : aucun score, aucune jointure `companies`.
 * Pas de modèle Eloquent, comme `vendeur_potentiels` — lecture via `DB::table`.
 *
 * ⚠️ Paginateur construit à la main : `paginate()` compterait 4,3 M de lignes à chaque appel.
 *    Total caché quand aucun filtre n'est posé.
 * ⚠️ Gardes « valeurs manquantes en fin » retirées des colonnes pleines pour rendre leurs index
 *    utilisables (4,5 s → 1 ms). `ville` et `forme_juridique` gardent la leur.
 *    → PATTERNS.md §6 Technique 6, OPTIMISATION.md OPT-EA1.
 */
```

---

## 4. Ce qui se supprime

- **Le raisonnement déjà écrit dans la doc** → remplacer par la référence. C'est 80 % du gain.
- **La reformulation du même avertissement** — 3 `⚠️` qui décrivent un seul risque sous 3 angles
  n'en font qu'un. Un `⚠️` = un risque distinct, sinon fusionner.
- **La paraphrase de la signature** — `/** Retourne les entreprises actives */` sur
  `getEntreprisesActives(): Collection` n'apprend rien.
- **`@param` / `@return` qui répètent un type déjà déclaré** en PHP. Garder ceux qui portent une
  information absente du typage : `@return array{is_known: bool, name: ?string}`, un format, une unité.
- **L'historique** — « ajouté le 12/08 », « anciennement X », « corrigé suite au bug Y ». → `git log`.
- **Les séparateurs décoratifs** — `── … ──`, `=== … ===`. Tranché (commit `55a5556`), ne pas réintroduire.
- **Le TODO sans propriétaire ni condition de sortie** → `CLAUDE.md §9` (dette ouverte) ou supprimer.

## 5. Ce qui se garde TOUJOURS

Ce sont les « détails importants » : ce qu'un relecteur compétent ne peut pas déduire du code.

- **Un chiffre mesuré** — `4,3 M de lignes`, `73,3 %`, `4,5 s → 1 ms`, `quota 30 req/min`. Il
  justifie l'arbitrage à lui seul et se vérifie.
- **Un piège de donnée** — `0` = « non renseigné », pas « aucun salarié » ; le SIREN d'une cession
  est celui de l'acheteur ; `code_postal` en `char(2)` est un département.
- **Un invariant non déductible** — le tie-break suit le sens du tri, une couche pose la clé même à
  `null`, `paginate()` doit recevoir la page explicitement en vue fusionnée.
- **Un choix délibéré qui ressemble à un oubli** — écrire « délibérément » et la conséquence de
  l'annuler. Sans ça, quelqu'un « corrigera » l'absence de cache ou de garde.
- **Une contrainte externe** — quota d'API, CGU, licence, ordre d'exécution imposé entre commandes.

Test de conservation : *si je supprime cette ligne, quelqu'un peut-il casser quelque chose sans
s'en apercevoir ?* Oui → garder. Non → supprimer ou déplacer.

---

## 6. Workflow

### Phase 1 — Cadrer
Déterminer le périmètre : le diff en cours (`git diff --name-only`), un fichier, un dossier, ou un
markdown précis. **Ne jamais lancer une passe sur tout le dépôt** — le diff devient irrelisable.

Mesurer avant :
```bash
# Blocs de commentaires les plus longs du périmètre
awk '/\/\*\*/{s=NR} /\*\//{if(s){print NR-s+1, FILENAME":"s; s=0}}' <fichiers> | sort -rn | head -20
wc -l <fichiers markdown>
```

### Phase 2 — Proposer (VALIDATION OBLIGATOIRE)
Tableau, avant toute modification :

| Fichier:ligne | Lignes | Diagnostic | Action | → destination |
|---------------|--------|------------|--------|---------------|
| `SireneRepository.php:13` | 24 → 9 | Réexplique PATTERNS.md §6 | Condenser + référencer | — |
| `CompanyRepository.php:728` | 28 → 10 | 3 ⚠️ pour 2 risques | Fusionner | — |
| `Foo.php:42` | 12 → 3 | Piège de donnée non documenté | Extraire | `CLAUDE.md §8.5` |

Attendre l'accord avant d'éditer.

### Phase 3 — Appliquer
- **Ne toucher que des lignes de commentaire.** Une passe de rédaction ne change aucun comportement.
- Ce qui part vers la doc y est écrit **dans le même passage**, jamais « plus tard ».
- Vérifier :
  ```bash
  git diff -U0 -- <fichiers> | grep '^[+-]' | grep -vE '^[+-]{3}' | grep -vE '^[+-]\s*(\*|//|/\*)' 
  # doit ne rien renvoyer → aucune ligne de code touchée
  php -l <fichier.php>          # PHP
  npx tsc --noEmit              # si TS/TSX modifiés
  ```

### Phase 4 — Rendre compte
Lignes supprimées, faits déplacés vers quelle section, et **rien d'autre**. Pas d'entrée datée dans
un CLAUDE.md — c'est `git log` (`CLAUDE.md §14`).

---

## 7. Markdown — mêmes règles, deux ajouts

- **Un tableau vaut mieux que trois paragraphes.** Les faits vont dans le tableau, la prose sert
  seulement à dire pourquoi le tableau existe.
- **Le `CLAUDE.md` racine est chargé à chaque session** (822 lignes). Tout ce qui n'est pas
  nécessaire *en permanence* descend dans un CLAUDE.md de dossier ou dans un fichier dédié — c'est
  déjà le traitement de `DECISIONS.md` (résumé en table, détail hors contexte). Appliquer le même
  arbitrage avant d'ajouter une section à la racine.
