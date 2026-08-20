# CLAUDE.md — `tests/` : lancer les tests sans casser la base

> Ce fichier existe à cause d'un incident réel : la base de développement a été **entièrement
> vidée** par un lancement de la suite de tests. Lire la section 1 avant de toucher à la config
> de test, quelle qu'elle soit.

---

## 1. ⚠️ La base de test, et pourquoi elle a failli coûter la base de dev

**Constaté le 2026-08-17 : 37 tables vidées, ~6 M de lignes perdues** (`companies` 374 k,
`bodacc_scan` 1,3 M, `sirene_entreprises` 4,3 M, `vendeur_potentiels` 223 k). Aucun binlog local,
aucun dump : irrécupérable autrement que par une copie de production. Les 14 classes qui utilisent
`RefreshDatabase` exécutent un `migrate:fresh` — sur la base de développement, c'est une
destruction totale, et elle ne lève rien.

### L'ordre de priorité, mesuré (pas déduit)

Le conteneur exporte `DB_DATABASE=laravel` (`docker-compose.yml`) mais **pas** `DB_CONNECTION`.
D'où un comportement qui n'a rien d'intuitif :

| Source | `DB_CONNECTION` | `DB_DATABASE` |
|---|---|---|
| `<env>` de `phpunit.xml` | ✅ s'applique (variable absente du conteneur) | ❌ ignoré |
| Variable du conteneur | — | ✅ **gagne** |
| `.env` / `.env.testing` | ❌ ignoré (Dotenv *immutable* n'écrase jamais) | ❌ ignoré |

Conséquence longtemps invisible : la connexion basculait bien sur ce que déclarait `phpunit.xml`,
**mais le nom de base restait `laravel`**.

⚠️ **`.env.testing` ne corrige PAS ce cas** — contrairement à ce que ce fichier a affirmé.
Vérifié en le posant dans le conteneur : la base restait `laravel`, la variable d'environnement
réelle battant Dotenv. Ne pas re-tenter.

⚠️ **`force="true"` dans `phpunit.xml` reste proscrit** : il redirige, mais rien ne le vérifie —
c'est exactement le levier qui a détruit la base.

### Le mécanisme retenu : une connexion dont le nom de base est un LITTÉRAL

`config/database.php` déclare une connexion **`testing`** dont la clé `database` vaut
`'laravel_testing'` en dur — elle ne lit jamais `DB_DATABASE`, donc la variable du conteneur n'a
plus prise. `phpunit.xml` se contente de `DB_CONNECTION=testing`, qui, lui, s'applique.

MySQL et non SQLite : 6 migrations portent du SQL brut MySQL (`MODIFY COLUMN … ENUM`, index
composites) que SQLite refuse.

```bash
# base jumelle — automatique sur un volume neuf via DB/00-create-testing-database.sql
docker-compose exec db mysql -uroot -proot \
  -e "CREATE DATABASE IF NOT EXISTS laravel_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

### Le garde-fou qui rend l'incident impossible

`Tests\TestCase::setUpTraits()` **refuse de démarrer** tout test utilisant `RefreshDatabase`,
`DatabaseMigrations` ou `DatabaseTruncation` si la base connectée n'est ni `:memory:` ni un nom
finissant par `_test` / `_testing` :

```
REFUS : DashboardTest détruirait le schéma de la base « laravel » (connexion « sqlite »).
```

C'est le seul mécanisme qui protège **quelle que soit la raison** pour laquelle la redirection a
échoué. Le point d'accroche est `setUpTraits()` et pas `setUp()` : l'application existe déjà, mais
`RefreshDatabase` n'a pas encore amorcé son `migrate:fresh`. Contrôler après `setUp()` serait trop
tard. **Ne jamais le désactiver « le temps de faire tourner la suite ».**

### Le contrôle qui coûte dix secondes

Après tout changement de configuration de test :

```bash
docker-compose exec app php artisan test --filter=DashboardTest
docker-compose exec db mysql -uroot -proot -N -e \
  "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='laravel_testing';
   SELECT COUNT(*) FROM laravel.companies;"
```

Le schéma doit apparaître dans **`laravel_testing`**, et le compte de `laravel.companies` ne doit
**pas** bouger.

---

## 2. État réel de la suite

**La suite passe : 157 tests verts, 0 échec, 28 ignorés.** (Point de départ du chantier de
couverture : 79 passés, 38 échoués.)

Les 28 ignorés portent tous leur raison à l'exécution, et **la condition de l'ignorance est
l'absence RÉELLE** — route non déclarée, liaison de vue non enregistrée — jamais une liste de noms
en dur (`Tests\Support\FortifyDesactive`) :

| Ignorés | Fichiers | Pourquoi |
|---|---|---|
| 21 | `Feature/Auth/*`, `Feature/Settings/*` | Fonctionnalités Fortify **désactivées volontairement** (`config/fortify.php` n'active aucune feature, `FortifyServiceProvider` ne déclare que `loginView`). Restes du starter Breeze, conservés pour la Phase 3 |
| 7 | 2FA (`AuthenticationTest`, `TwoFactorChallengeTest`, `Settings/TwoFactorAuthenticationTest`) | Déjà ignorés avant le chantier |

⚠️ **Réactiver une fonctionnalité fait reprendre ses tests toute seule** — c'est pourquoi la garde
teste l'absence plutôt qu'un nom.

⚠️ **Compter les échecs sur `grep tests/…\.php:` surcompte** — les lignes de trace d'appel portent
le même motif. Compter les lignes `FAILED` (`grep -cE "^   FAILED"`).

⚠️ **Le code de production a raison** — quand un test échoue sur du code ancien, c'est le test qui
est périmé. Ne pas « corriger » un service pour le faire passer.

### Deux diagnostics de ce fichier étaient FAUX

Ils disaient tous deux « ces tests sont périmés, laissez-les rouges », et ils se trompaient de
cause. Les quatre échecs `InpiEnrichmentServiceTest` n'avaient rien à voir avec des identifiants
manquants :

| Ce qui était écrit | Ce que c'était réellement |
|---|---|
| « 4 × `InpiAuthException`, appels réseau réels sans identifiants INPI » | 3 tests faisaient `Http::fake()` sur des endpoints servis par un connecteur **Saloon**, que ce fake n'intercepte pas (`PATTERNS.md` §3). Bascule sur `MockClient` → verts, sans réseau. Le 4ᵉ posait `formeJuridique` au mauvais niveau du payload |

⚠️ **Un test rouge ancien n'a pas une cause, il en a plusieurs.** Lire les messages d'erreur un par
un avant de résumer — sinon le résumé devient la version officielle d'un diagnostic faux. C'est
arrivé deux fois dans ce fichier.

### Ce que la réécriture de `BodaccScanServiceTest` a appris

Ses 13 échecs étaient attribués à une seule cause (« fixtures périmées : libellés au lieu de
codes »). Il y en avait **quatre**, et une seule correspondait :

| Cause | Tests | Ce qui s'était réellement passé |
|---|---|---|
| Fixtures `familleavis` | 4 | `'Ventes et cessions'` au lieu du code `vente` |
| **Table renommée** | 3 | Les `assertDatabaseHas` visaient `bodacc_scan_2025`, renommée `bodacc_scan` par la migration `2026_03_04_100001`. Le modèle avait suivi, pas les chaînes |
| **API du checkpoint changée** | 4 | `resumeFrom()` rend `['month','page']` et `saveCheckpoint()` prend 3 arguments depuis le scan mensuel |
| **Mock Saloon incomplet** | 2 | Le mock ne stubait pas `status()`. Ces tests échouaient **à cause du garde-fou** posé après l'incident des 480 076 lignes — pas d'une régression |

⚠️ **Leçon générale : un test rouge ancien n'a pas une cause, il en a plusieurs.** Lire les
messages d'erreur un par un avant de résumer, sinon le résumé devient la version officielle
d'un diagnostic faux.

---

## 2bis. Helpers partagés (`tests/Support/`)

| Helper | Rôle |
|---|---|
| `SchemaEnum` | Valeurs d'une colonne ENUM, lues dans les migrations — le schéma arbitre, MySQL en mode strict refuse le reste |
| `BodaccPayload` | Payloads BODACC calqués sur la donnée réelle (§2, leçon des fixtures inventées) |
| `DateRelative` | Entrées datées relatives à aujourd'hui, pour les critères qui utilisent `date()` natif (§4.3) |
| `FortifyDesactive` | Ignorance conditionnée à l'absence réelle d'une route ou d'une liaison (§2) |
| `NafCorpus` | Corpus de codes NAF partagé par les tests de parité et de golden |

⚠️ **Un helper de test se factorise dès le 2ᵉ usage.** Trois fichiers fabriquaient chacun leur
propre payload BODACC avant `BodaccPayload` — et c'est un payload inventé qui a rendu
`BodaccScanServiceTest` inutile pendant des mois.

---

## 3. Ce qui tourne, et pourquoi

| Suite | État | Pourquoi elle marche |
|---|---|---|
| `NafServiceTest`, `NafGoldenTest` | ✅ | Ne touchent pas la base — pure logique + config |
| `NafSqlParityTest` | ✅ | Ouvre **explicitement** la connexion `mysql` et construit ses données par `UNION ALL` : aucune table réelle requise |
| `MaNewsExtractorTest`, `BodaccDataParserTest` | ✅ | Pas de base |
| `BodaccScanServiceTest` | ⚠️ base de test | 29 cas. Payloads issus de `Tests\Support\BodaccPayload` (donnée réelle). Fige les 3 incidents du service : garde-fou 429, encodage du checkpoint, job `done` non repris |
| `CacheKeysCentralisationTest` | ✅ | Lit les sources de `app/` — échoue si une clé de cache est déclarée en littéral hors de `CacheKeys` |
| `ValuationGoldenTest` | ✅ | `Company`/`FinancialData` synthétiques avec relations **préchargées** — chaque accès base des stratégies est gardé par `relationLoaded()`, donc aucune requête |
| `NafSlugsReferencesTest` | ✅ | Lit les sources de `app/` et `resources/js` — échoue si du code cite un slug de famille **disparu**, ou si une **liste de familles** (détectée par son contenu, plus par son nom) contient une valeur inconnue. C'est ce test qui remplace l'enum généré écarté en ADR-007 |
| `CriteresVocabulaireTest` | ✅ | Lit les sources de `app/Services/Scoring/` — voir §5 |
| `ScoringGoldenTest` | ✅ | Les 8 critères de scoring qui ne touchent pas la base — voir §4.3 |
| `CompanyQualifierTest` | ✅ | `qualifyFromBodacc` / `qualifyAnnouncement` — DTOs construits à la main, aucune requête. Fige les deux dettes du §9 racine plutôt que de les corriger |
| `ScorersGoldenTest` | ⚠️ base de test | Les 5 critères qui REQUÊTENT MySQL + les 2 scorers de bout en bout. `RefreshDatabase` sur `laravel_testing`, sous le garde-fou du §1 |
| `CompaniesSourceEnumTest` | ⚠️ base de test | Garde l'écart entre l'ENUM `companies.source` et ce que `bodacc:sync-vendeurs` y écrit — les valeurs sont lues à leur source (`SchemaEnum` d'un côté, la constante `TYPES` de la commande de l'autre), jamais recopiées. Vérifie aussi qu'un littéral inconnu ne matche plus rien (§8.5 racine) |
| `DecpImportUidGuardTest` | ⚠️ base de test | Un `uid` de plus de 100 caractères est écarté et l'import va jusqu'au bout. ⚠️ **Vérifié par mutation** : garde désactivée, le test reproduit l'erreur exacte de production (`1406 Data too long for column 'uid'`) |
| `EnrichSirenePriorityTest` | ⚠️ base de test | Le périmètre `--priority` retient cessions + `vendeur_potentiels` et rien d'autre, et exclut les lignes déjà enrichies |

C'est le modèle à suivre tant que §1 n'est pas réglé : **un test qui n'a pas besoin de la base ne
doit pas la toucher**.

```bash
docker-compose exec app php artisan test --filter=Naf   # sans base
docker-compose exec app php artisan test                # sûr : §1 réglé + garde-fou
```

---

## 4. Les golden tests

### 4.1 Golden NAF

`NafGoldenTest` fige le classement de **1 580 codes** sur six champs d'affichage. C'est le contrat
qui a permis de prouver qu'une refonte en 6 étapes ne changeait rien à l'écran.

```bash
NAF_GOLDEN_UPDATE=1 php artisan test --filter=NafGoldenTest   # régénère
```

⚠️ **Régénérer sans relire le diff annule tout l'intérêt du test.** Un écart doit être justifié
avant d'être figé, jamais l'inverse.

⚠️ Le corpus ne se limite pas aux 699 sous-classes de `naf_libelles.php` : 7 préfixes déclarés
(12, 19, 35-39) n'y sont atteints par aucun code réel. Un test dédié échoue si un préfixe déclaré
n'est jamais testé.

### 4.2 Golden valorisations

`ValuationGoldenTest` fige les 204 résultats des 3 méthodes de valorisation (chaque division NAF
tarifée × chaque `health_status`, plus les codes mal formés). C'est le contrat exigé avant toute
refonte des stratégies : une erreur de mapping secteur → multiple ne lève rien, elle produit des
prix faux sur les valorisations en base.

```bash
VALUATION_GOLDEN_UPDATE=1 php artisan test --filter=ValuationGoldenTest   # régénère
```

⚠️ La date est figée (`Carbon::setTestNow`) — deux ajustements dépendent de l'année courante
(âge du bilan, confiance), le snapshot changerait seul au 1er janvier.

⚠️ Le snapshot construit passe par un **aller-retour JSON** avant comparaison : `fiscal_year_end`
est casté en Carbon et ne revient pas objet du fichier. Sans ça, les 204 cas « diffèrent » toujours.

### 4.3 Golden des scorings

Deux fichiers, parce que **5 critères sur 13 requêtent MySQL dans `evaluate()`** : `Difficulty` et
`Timeline` côté reprise (ils appellent le query builder de la relation, jamais la relation chargée),
`RetardDepot`, `ListingDetected` et `DissolutionAmiable` côté vendeur. La technique de §4.2
(`setRelation` + gardes `relationLoaded()`) ne s'y applique pas.

| Fichier | Périmètre | Base |
|---|---|---|
| `ScoringGoldenTest` | 8 critères purs, 139 cas | ❌ — passe avec `DB_HOST` injoignable |
| `ScorersGoldenTest` | 5 critères DB + `OpportunityScorer` + `VendeurScorer`, 42 cas | ✅ `RefreshDatabase` |

```bash
SCORING_GOLDEN_UPDATE=1 php artisan test --filter=ScoringGoldenTest    # régénère
SCORERS_GOLDEN_UPDATE=1 php artisan test --filter=ScorersGoldenTest    # régénère
```

⚠️ **Aucune date figée dans le golden sans base, et ce n'est pas un oubli** : `AgeDirigeantCriterion`
utilise `date('Y')` et `AncienneteCriterion` `new \DateTime()` — deux appels natifs que
`Carbon::setTestNow()` **n'intercepte pas**. Les entrées datées se construisent relativement à
aujourd'hui (`Tests\Support\DateRelative`), sinon le golden dériverait seul chaque 1er janvier.

⚠️ **`RetardDepotCriterion` est hors snapshot** : son retard vaut `12 × (année − dernier exercice)
+ mois courant − 24`, donc il bouge d'un mois sur l'autre. Il est vérifié palier par palier, et le
test **nomme les paliers inatteignables** — le dernier exercice étant annuel, les retards
atteignables un mois donné sont congrus au mois modulo 12, si bien qu'un seul des deux paliers
intermédiaires est exerçable à une date donnée.

⚠️ Les bornes de palier sont encadrées **à un jour près** (`sous_6_mois` / `pile_6_mois`).
Échantillonner le milieu des paliers laissait passer un seuil déplacé d'un mois — vérifié par
mutation.

---

## 5. Les tests anti-branche-morte

`NafSlugsReferencesTest` et `CriteresVocabulaireTest` gardent le même risque : **une valeur métier
citée en dur qui n'existe plus nulle part**. Ni l'une ni l'autre ne lève d'exception — un
`in_array(…, true)` sur un slug disparu rend simplement `false`, et le score bascule au plancher
pour des dizaines de milliers d'entreprises.

`CriteresVocabulaireTest` couvre quatre couplages de `app/Services/Scoring/`, chaque vocabulaire
étant **lu à sa source** — jamais recopié dans le test, sinon c'est lui qui divergerait :

| Vocabulaire | Source de vérité |
|---|---|
| Familles NAF | `config('naf.familles')` |
| `health_status`, `difficulty_reasons.reason`, `vendeur_scores.level`/`confidence` | la dernière déclaration ENUM dans `database/migrations/` — c'est le schéma qui arbitre, MySQL en mode strict refuse le reste |
| Sources d'annonces | `ScrapeListingsCommand::$validSources` |
| `types_signaux` | le `CASE` SQL des **trois** commandes/contrôleurs qui le produisent (reconnu par son contenu `%dirigeant%`, pas par un nom de variable) — le test échoue aussi si les trois copies divergent |

Trois branches mortes trouvées à l'écriture : `safeguard` (`HealthCriterion`), `fraud` et
`management_failure` (`DifficultyCriterion`). Supprimées — aucune ne pouvait matcher, le score de
chaque entreprise est inchangé.

⚠️ **Précision plutôt que couverture** : une liste n'est contrôlée que si **au moins une** de ses
valeurs appartient au vocabulaire. Sans ce seuil, tout tableau de chaînes du dossier remonterait.
C'est la même leçon que les 271 faux positifs de `NafSlugsReferencesTest` — un test bruyant finit
désactivé.

⚠️ Quand une source de vérité **disparaît** (enum introuvable, `$validSources` renommé, `CASE` SQL
déplacé), le test **échoue** au lieu de passer à vide. Un garde qui ne garde plus rien doit crier.

---

## Ce que Claude NE doit PAS faire ici

- **Ajouter `DB_DATABASE` ou `force="true"` dans `phpunit.xml`** — cf. §1, mesuré : ça ne marche pas et ça détruit
- **Compter sur `.env.testing`** — mesuré : la variable du conteneur gagne (§1)
- Désactiver le garde-fou de `Tests\TestCase` pour « faire tourner la suite » (§1)
- « Corriger » un service pour faire passer un test périmé (§2)
- Régénérer un golden sans relire le diff (§4)
- Réactiver une feature Fortify pour faire passer les tests Auth — elles sont désactivées
  volontairement (`config/CLAUDE.md`)

---

> Historique des modifications : voir `git log`.

> Dernière mise à jour : 2026-08-20
