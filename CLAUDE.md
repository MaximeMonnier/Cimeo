# CLAUDE.md — Cimeo

Les spécifications sont la cible, pas l'état : quand elles divergent, le code gagne.
Écrire où l'on lit une valeur, jamais la valeur.
Budget : moins de 12 000 octets (`wc -c CLAUDE.md`). Un ajout qui le ferait dépasser retire
d'abord autant.

## Commandes

Depuis la racine du dépôt.

| Quoi | Commande |
|---|---|
| Démarrer l'environnement | `docker compose up -d` (démarre aussi `scheduler`, donc les crons, sur la base de dev) |
| Tests | `docker compose exec -T app composer test` |
| Lint PHP | `docker compose exec -T app vendor/bin/pint --test` |
| Lint TS | `docker compose exec -T node npx eslint .` (jamais `npm run lint`, qui corrige) |
| Format | `docker compose exec -T node npm run format:check` |
| Types | `docker compose exec -T node npm run types` |
| Config Docker et déploiement | `docker compose config -q` · `docker compose -f docker-compose.prod.yml --env-file /dev/null config -q` · `bash -n deploy.sh` |
| Tâches planifiées | `docker compose exec -T app php artisan schedule:list` |
| Versions | `docker compose exec -T app php -v` · `docker compose exec -T app php artisan --version` · `docker compose exec -T db mysql --version` |

La vérification complète, ce sont les tests puis les lignes de « Lint PHP » à « Config Docker et déploiement ». Les lints signalent aussi des
écarts antérieurs : ne juger que les fichiers touchés.

## Invariants

### Code neuf ou modifié

Aucune dette nouvelle : tout code écrit ou touché suit ces règles, l'ancien s'y plie quand on le touche.

- Requêtes par Eloquent (modèles, relations, scopes). `DB::table()` ou SQL brut (`DB::raw`, `*Raw`,
  `DB::statement`) seulement si Eloquent ne peut pas l'exprimer, avec un commentaire qui dit
  pourquoi ; jamais de fonction propre à MySQL (`JSON_EXTRACT`, `GROUP_CONCAT`, `INSERT IGNORE`…) :
  le moteur changera (#323). Schéma par le `Schema` builder des migrations.
- Pas de requête dans une boucle : relations chargées par `with()`.
- Entrée HTTP validée par une `FormRequest` ; contrôleur mince, règle métier dans un service ou une
  action, écrite une seule fois.
- `env()` seulement dans `config/`.
- Types PHP sur paramètres, retours et propriétés ; TypeScript sans `any`.
- Code livré avec ses tests ; ni code mort, ni code commenté, ni `TODO` laissé.
- Code réécrit, rangé dans `app/Domaines/` : il suit les règles de l'ADR-010 (`DECISIONS.md`) ; un diff qui le touche se relit contre leurs lignes « Vérification ».

### Découpage d'un lot

- Une brique (composant, fonction) que deux tickets écrivent naît dans un ticket préalable dont
  ils dépendent ; son `## Fichiers` liste chaque copie remplacée.
- Fichier grossi par plusieurs tickets : taille finale estimée, découpé au-delà de 400
  lignes.
- Doublon hors de `## Fichiers` : supervisé, l'extraire ; enchaîné, une ligne « doublon » dans
  `AMELIORATIONS.md`, reprise au plan suivant.

### Architecture

- Données de page : props Inertia, rechargement partiel par `router.visit(…, { only })` ; une prop
  absente de `only` garde sa valeur précédente. `fetch()` seulement pour les exceptions de l'ADR-001
  (`DECISIONS.md`).
- Cache : store `database` (`config/cache.php`), seul espace partagé entre `app`, `scheduler` et
  `queue`. Pas de `Cache::store(...)`. Les tests tournent en `array` (`phpunit.xml`).
- Une agrégation lourde ne se calcule pas dans la requête HTTP : une commande `*:warm` planifiée la
  réchauffe (`git grep -l 'class Warm' app/Console/Commands`), avec un TTL supérieur à l'intervalle
  de son cron. `deploy.sh` vide tout le cache.
- Une donnée propre au visiteur (favoris, recherches enregistrées) n'entre jamais dans un
  `Cache::remember` partagé : l'injecter après la lecture du cache (`git grep -n -i 'hors cache' -- 'app/*.php'`).
- Prod : `.env` n'entre pas dans l'image (`.dockerignore`). Une variable n'existe dans un conteneur
  que si `docker-compose.prod.yml` la déclare, sur `app` et dans l'ancre `&worker-env` (scheduler, queue).
- Tâches planifiées : `bootstrap/app.php`. L'app tourne en UTC (`config/app.php`) : chaque tâche
  porte `->timezone('Europe/Paris')`.
- Un calcul périodique qui ne sélectionne que les lignes sans résultat (`doesntHave`, `whereNull`)
  ne recalcule jamais une ligne existante : planifier aussi une passe `--force`, ou dater le résultat
  à l'écran.
- `vendeur_potentiels` n'a pas de modèle : `RebuildVendeurPotentielsCommand` la recrée chaque nuit
  (`CREATE … LIKE`, `INSERT … SELECT` à liste de colonnes explicite, `RENAME`). Toute écriture
  ailleurs est perdue ; une colonne ajoutée par migration entre aussi dans cet `INSERT`, au même rang.
- Saloon (`app/Http/Integrations`) ne lève rien sur un 4xx/5xx : tester `$response->successful()`
  avant toute écriture.
- Tests : `Http::fake()` n'intercepte pas Saloon (`config/saloon.php`) ; simuler avec `MockClient`.
  Base de test et garde de `Tests\TestCase` : `tests/CLAUDE.md` §1.

### Données

- Un ticket qui audite une table, ou qui la modifie (migration, purge, reprise de données), suit
  `database/audit/METHODE.md` ; un défaut trouvé hors du ticket va dans `database/audit/reparations.md`.
- `companies` est en soft delete : `DB::table('companies')` et les jointures ajoutent
  `companies.deleted_at IS NULL`. L'index unique `siren` couvre les lignes supprimées : chercher ou
  créer par SIREN avec `withTrashed()`.
- `companies` n'a pas de colonne `opportunity_score` : c'est la relation `opportunityScore()`
  (HasOne, peut être nulle), sérialisée en `opportunity_score` pour le front. Eloquent n'est pas
  strict : une mauvaise lecture rend `null` sans erreur.
- MySQL : `upsert()` ignore `$uniqueBy`, c'est l'index UNIQUE réel de la table qui décide de l'`UPDATE`.
- `INSERT IGNORE` / `insertOrIgnore()` changent les erreurs du mode strict en avertissements : une
  valeur hors ENUM est stockée `''`. Ajouter la valeur à l'ENUM par migration avant de l'écrire.
- Code NAF stocké au format pointé (`47.11Z`) : normaliser la saisie avec `NafService::toCanonical()`,
  jamais la colonne, sinon l'index ne sert plus.
- La famille NAF est un slug, défini dans `resources/naf/familles.json` (lu par PHP et TS). Affichage :
  `familleLabel()`. Un filtre venu de l'URL ou d'un signet passe par `NafService::resolveFamilles()`
  (ADR-008). La colonne `famille` est stockée : après un changement de préfixes, `naf:recompute-familles`.
- Le niveau d'opportunité est stocké : déplacer une borne de `App\Support\NiveauOpportunite` impose
  `scoring:recompute-levels` et la même borne dans `LEVEL_THRESHOLDS` (`resources/js/lib/utils.ts`).
  Une plage affichée se lit par `getLevelRange()` (`NiveauOpportunite::plage()` côté PHP), jamais
  écrite en dur : elle ne suivrait pas la borne.
- Population vendeur : toute lecture filtre `is_patrimonial = 0`, sauf filtre explicite (ADR-006).
- Score vendeur : tout appelant de `VendeurScorer::score()` fournit chaque clé que lisent les critères
  (`git grep -ho "data\['[a-z_]*'\]" -- app/Services/Scoring/Criteria/Vendeur | sort -u`) ; une clé
  absente donne la note « inconnu » du critère, sans erreur.
- Code département : celui des clés de `resources/js/lib/departmentCoordinates.ts` (Corse `20`, DOM
  sur 3 caractères), jamais un `LEFT(code_postal, 2)` seul : les cartes ignorent sans erreur un code
  absent. Expressions justes : `git grep -n -E "IN \('97', ?'98'\)" -- app`.
- Années sélectionnables : `CessionsRepository::scanYears()` / `selectableYears()`, jamais une liste
  écrite en dur.
- Tri paginé : toujours un départage, dans le sens du tri principal, sur `id` de préférence : InnoDB
  ajoute la clé primaire à tout index secondaire. Une garde « valeurs manquantes en fin » en tête
  d'`ORDER BY` rend l'index inutilisable : jamais sur un tri par défaut, et aucun index pour un tri qui la porte.

### Front

- Un filtre multi-valeurs se relit dans l'URL sous `x[]` et `x[0]` : Laravel réindexe l'URL qu'il
  renvoie à Inertia. URL canonique : `router.visit(base, { data, replace: true })`, car
  `router.reload()` fusionne `data` avec la query string existante.
- Les tokens de `resources/css/app.css` sont des `oklch(…)` complets : écrire `var(--x)`, jamais
  `hsl(var(--x))` (couleur invalide, ignorée sans erreur).
- Un lien `/entreprise/{siren}` crée la ligne `companies` d'un SIREN absent (appel SIRENE), ce que
  veulent les modules qui qualifient (Cessions, Vendeur). Depuis `sirene_entreprises`, ne le poser
  que si `CompanyRepository::getPlatformPresence()` rend `in_companies`.
- `react-select` ne s'importe que dans `resources/js/components/common/FilterSelect.tsx` ; les pages utilisent
  `FilterSelect` / `FilterMultiSelect`.
- Un formateur recharts (`tickFormatter`, `formatter`…) n'a qu'un paramètre : recharts passe l'index
  en second.
- Sidebar : une page n'allume son module que si son chemin est l'`url` d'un item de `MODULES`, ou le
  prolonge sous un item sans `exact` (`isItemActive()`, `resources/js/layouts/app-sidebar-layout.tsx`).
  Sinon elle retombe, sans erreur, sur le dernier module cliqué dans le rail (`localStorage`
  `active_module`), pas sur celui de la page quittée.
- Un `fetch` vers `/api/*` envoie `Accept: application/json` : sans lui, une erreur revient en page
  HTML (`expectsJson()` dans `bootstrap/app.php`).

## Pièges

- `companies.effectifs = 0` veut dire « non renseigné » (colonne `NOT NULL DEFAULT 0`), pas « aucun
  salarié ». Plafond de vraisemblance : `TrancheEffectif::maxPlausible()`.
- `bodacc_scan.bodacc_raw` est une colonne JSON, collationnée en binaire : tout `LIKE` y est sensible
  à la casse. Comparer sur `LOWER(bodacc_raw)`.
- Sur une annonce de cession (`bodacc_scan`, `type_annonce = 'cession_fonds'`), `siren` est celui de
  l'acquéreur : rien sur le cédant ne s'en déduit.
- Les textes SIRENE peuvent valoir `[ND]` ou `[NON-DIFFUSIBLE]` : passer par `cleanText()`
  (`resources/js/lib/utils.ts`) avant affichage.
- `decp:import`, `datainfogreffe:import-chiffres-cles` et `inpi:import-comptes` ne rattachent que
  les SIREN déjà présents dans `companies` : créer les lignes avant d'importer.
- L'API SIRENE limite le débit par IP, toutes commandes confondues : caler tout appel sur le
  `--delay` des crons (`grep -n 'delay=' bootstrap/app.php`), pas sur le défaut de `bodacc:enrich-sirene`.

## Avant de rendre la main

Les preuves des points 1, 2 et 4 vont sous « Détail », après le résumé.

1. Lancer la vérification complète et montrer son résumé.
2. Montrer `git diff --stat` et justifier chaque fichier.
3. Une trouvaille hors de la tâche va en une ligne dans `AMELIORATIONS.md`, avec sa commande de
   preuve, sans correctif. Un défaut de sécurité, une fonction cassée pour l'utilisateur ou un
   défaut qui bloque un ticket planifié : proposer à l'utilisateur une issue immédiate, à la place
   de la ligne.
4. Séparer le vérifié (commande lancée, sortie montrée) du supposé.
5. Aucun push ni merge sans accord ; aucun commit non plus, sauf dans `/kickster:ticket`, où le « go » ou le
   label `plan:valide` vaut accord pour les commits de la branche.

## Où trouver le reste

- `DECISIONS.md` : décisions d'architecture et alternatives écartées.
- `METIER.md` : définitions du métier (difficulté, cible, vendeur, vente) ; une règle qui les applique s'écrit d'après elles.
- Issue #349 : feuille de route, les lots dans l'ordre (label `lot`) ; `BACKLOG.md` : plan de refonte.
- `AMELIORATIONS.md` : problèmes connus hors du plan, non corrigés.
- `tests/CLAUDE.md` : base de test et garde de `Tests\TestCase`.
- `DEPLOY.md` : déploiement et procédures de production.
- `.claude/kickster.md` : configuration du plugin `kickster` pour Cimeo (branches, vérifications,
  labels) ; `.claude/revue-invariants.md` : règles de revue propres à Cimeo.

Ce fichier n'est ni un changelog ni une description de features.
