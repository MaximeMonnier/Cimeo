# CLAUDE.md — `tests/` : lancer les tests sans casser la base

> Ce fichier existe à cause d'un incident réel : la base de développement a été **entièrement
> vidée** par un lancement de la suite de tests. Lire la section 1 avant de toucher à la config
> de test, quelle qu'elle soit.

---

## 1. ⚠️ Ne JAMAIS rediriger la base de test via `phpunit.xml`

`phpunit.xml` déclare `DB_CONNECTION=sqlite` et `DB_DATABASE=:memory:`. **Ces deux lignes sont
sans effet** : le conteneur exporte `DB_DATABASE=laravel`, et une variable d'environnement réelle
gagne sur un `<env>` de PHPUnit.

**Ajouter `force="true"` ne corrige rien et rend la situation DANGEREUSE.** `php artisan test`
démarre Laravel — donc résout la configuration de base de données — **avant** que PHPUnit
n'applique les `<env>`. La connexion reste sur `laravel`, et les 12 classes de test qui utilisent
`RefreshDatabase` y exécutent un `migrate:fresh`.

**Constaté le 2026-08-17 : 37 tables vidées, ~6 M de lignes perdues** (`companies` 374 k,
`bodacc_scan` 1,3 M, `sirene_entreprises` 4,3 M, `vendeur_potentiels` 223 k). Aucun binlog local,
aucun dump : irrécupérable autrement que par une copie de production.

### Le seul mécanisme sûr

Un fichier **`.env.testing`** — Laravel le charge lui-même quand `APP_ENV=testing`, **avant** de
résoudre la configuration. C'est le seul point d'entrée qui soit en amont du problème.

### Le contrôle qui coûte dix secondes

Avant toute exécution de la suite après un changement de configuration de test :

```bash
php artisan test --filter=UnTestQuiNExistePas   # doit créer le schéma dans la base CIBLE
mysql -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='<base_de_test>'"
```

**Zéro table dans la base cible = la redirection n'a pas pris.** Ne pas lancer la suite.

---

## 2. État réel de la suite

`php artisan test` **ne passe pas**, et ce n'est pas nouveau. Trois causes distinctes, à ne pas
confondre :

| Cause | Volume | Nature |
|---|---|---|
| Base de test inopérante (§1) | toutes les classes `RefreshDatabase` | environnement |
| Tests de fonctionnalités **désactivées volontairement** | ~38 | `RouteNotFoundException` sur `register`, `password.request`, `verification.notice` — ce sont des restes du starter Breeze, alors que `config/fortify.php` désactive ces features |
| Tests écrits contre d'anciennes versions du code | ~13 | ex. `BodaccScanServiceTest` mocke `BodaccConnector` au lieu de `BodaccScanConnector`, et ses fixtures utilisent les **libellés** BODACC (« Ventes et cessions ») là où l'API envoie des **codes** (`vente`) |

⚠️ **Le code de production a raison dans les deux derniers cas** — ce sont les tests qui sont
périmés. Ne pas « corriger » le service pour faire passer un test.

---

## 3. Ce qui tourne, et pourquoi

| Suite | État | Pourquoi elle marche |
|---|---|---|
| `NafServiceTest`, `NafGoldenTest` | ✅ | Ne touchent pas la base — pure logique + config |
| `NafSqlParityTest` | ✅ | Ouvre **explicitement** la connexion `mysql` et construit ses données par `UNION ALL` : aucune table réelle requise |
| `MaNewsExtractorTest`, `BodaccDataParserTest` | ✅ | Pas de base |
| `CacheKeysCentralisationTest` | ✅ | Lit les sources de `app/` — échoue si une clé de cache est déclarée en littéral hors de `CacheKeys` |
| `ValuationGoldenTest` | ✅ | `Company`/`FinancialData` synthétiques avec relations **préchargées** — chaque accès base des stratégies est gardé par `relationLoaded()`, donc aucune requête |
| `NafSlugsReferencesTest` | ✅ | Lit les sources de `app/` et `resources/js` — échoue si du code cite un slug de famille **disparu**, ou si une **liste de familles** (détectée par son contenu, plus par son nom) contient une valeur inconnue. C'est ce test qui remplace l'enum généré écarté en ADR-007 |

C'est le modèle à suivre tant que §1 n'est pas réglé : **un test qui n'a pas besoin de la base ne
doit pas la toucher**.

```bash
php artisan test --filter=Naf          # sûr
php artisan test                        # ⚠️ voir §1 avant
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

---

## Ce que Claude NE doit PAS faire ici

- **Modifier `phpunit.xml` pour rediriger la base** — cf. §1, ça ne marche pas et ça détruit
- Lancer `php artisan test` (suite complète) sans avoir vérifié la base cible
- « Corriger » un service pour faire passer un test périmé (§2)
- Régénérer un golden sans relire le diff (§4)
- Réactiver une feature Fortify pour faire passer les tests Auth — elles sont désactivées
  volontairement (`config/CLAUDE.md`)

---

> Historique des modifications : voir `git log`.

> Dernière mise à jour : 2026-08-18
