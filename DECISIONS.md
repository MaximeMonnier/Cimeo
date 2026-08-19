# DECISIONS.md — Cimeo · Décisions d'architecture

> Claude NE doit PAS remettre en question ces décisions ni proposer
> les alternatives listées comme écartées.
>
> Format : ADR (Architecture Decision Record) — une décision par section.
> Statuts : ✅ Décidé et implémenté | ⏳ En attente de décision | ❌ Écarté
> ok

---

## ADR-001 · Pattern data frontend (Inertia vs fetch)

**Date** : 2026-04-06
**Statut** : ✅ Décidé et implémenté
**Ticket** : LT-1

**Décision** : Inertia `router.visit()` avec `only: []` pour tous les modules.
`fetch()` client-side uniquement pour les cas impossibles à couvrir avec Inertia
(polling de progression de job, widget stats autonome).

**Ce qui a été migré** :

| Page                                    | Avant                                                | Après                                                                                  |
| --------------------------------------- | ---------------------------------------------------- | -------------------------------------------------------------------------------------- |
| `ModuleCessions/Dashboard.tsx`          | fetch `vue-ensemble` + fetch `synthese`              | props Inertia + `router.visit` `only: ['synthese']` au changement d'année              |
| `ModuleCessions/Entreprises.tsx`        | fetch paginé + `window.history.pushState`            | props Inertia + `router.visit` `only: ['entreprises']` sur tout filtre                 |
| `ModuleCessions/Comparaison.tsx`        | 3 blocs `useEffect` + 5 fetch                        | props Inertia + `Inertia::lazy()` pour le mode compare + `router.visit` `only` adaptés |
| `ModuleCessions/AnalyseSectorielle.tsx` | 7 `useCallback` + 7 `useEffect` + 7 fetch parallèles | props Inertia + `router.visit` unique `only: [7 panels + 'filters']`                   |

**Backend** : 4 controllers enrichis avec `page()` + méthodes privées `buildXxx()`/`computeXxx()` réutilisées par l'API et l'Inertia render. `Inertia::lazy()` utilisé dans `ComparaisonController::page()` pour `kpis`, `mensuel_compare`, `secteurs_compare`.

**Exceptions légitimes (fetch autorisé)** :

- `CsvImport.tsx` — polling progression job (`GET /csv/import/{id}/status`) : pas d'équivalent Inertia pour du polling toutes les 2s
- `Guide.tsx` — widget stats sidebar : impact négligeable, pas de state complexe
- `Admin.tsx` — page dev uniquement, chargement initial + refresh manuel du statut des services (`GET /api/admin/status`) : données volatiles non incluses dans les props Inertia pour ne pas bloquer le rendu de la page
- Actions de mutation ponctuelles (favoris, enrichissement à la demande, untrack) — `POST`/`DELETE` déclenchés par l'utilisateur, hors scope ADR-001 (l'ADR vise le chargement de données de page, pas les mutations)
- `ExportCsvButton.tsx` — téléchargement CSV (`GET /export.csv` et les 3 exports historiques) : la réponse est un FICHIER, pas une page Inertia. `fetch` + blob plutôt que la navigation `window.location.href` d'origine, parce que le serveur peut **refuser** l'export (plafond de 25 000 lignes, sélection vide) : une navigation afficherait une page d'erreur brute à la place du tableau, là où le `fetch` distingue `text/csv` de `application/json` et transforme le refus en notification. Aucune donnée de page n'est chargée par ce chemin.
- `HomeMap.tsx` — géocodage BAN dans `localizeRow` : appel tiers vers `api-adresse.data.gouv.fr` déclenché par l'utilisateur au clic sur une ligne, pas de chargement de page. L'URL est externe (hors Inertia/Laravel), un proxy backend serait disproportionné pour ce cas d'usage ponctuel.
- `GeographicMap.tsx` **et** `HomeMap.tsx` — markers individuels au zoom ≥ 8 (`GET /api/analytics/companies-map`, `GET /api/module-vendeur/companies-map`) : la donnée dépend du **viewport courant** (départements visibles, recalculés à chaque déplacement/zoom) — non transposable en prop Inertia chargée au rendu de la page. `HomeMap` filtre par le **cadre visible** (params `north/south/east/west` → `App\Support\MapBounds`, `whereBetween` lat/lng) pour ne renvoyer que les points réellement en vue — couverture locale complète, plafond 1000, **non cachés** (clés par viewport infinies). `GeographicMap` (Analytics) garde le filtre département + cache 1h + plafond 300. Fetch debouncé (400 ms), lazy (uniquement au zoom ≥ 8). `HomeMap` réutilise les mêmes endpoints que les cartes des modules (couche Reprises avec `include_unscored=1` pour rester cohérente avec ses cercles exhaustifs).

**Options écartées** :

- fetch client-side généralisé → race conditions, pas de SSR, gestion CSRF manuelle, state loading/error dupliqué
- Inertia full reload sans `only[]` → recharge tous les datasets à chaque filtre, trop lourd

**Règle pour le futur** :
Tout nouveau composant qui a besoin de données dynamiques utilise `router.visit()` avec
`only: ['prop_concernée']` et `preserveState: true`. Ne jamais introduire un nouveau
`fetch()` sans justification explicite dans ce fichier.

---

## ADR-002 · Authentification multi-utilisateurs (Fortify/Breeze)

**Date** : 2026-04-06  
**Mis à jour** : 2026-04-07  
**Statut** : ⏳ En attente de décision (analyse complète — décision produit requise)
**Ticket** : LT-2

**Contexte** :
Fortify installé mais toutes les features commentées dans `config/fortify.php`
(inscription, reset password, 2FA). Les favoris tournent sur un cookie anonyme 90j
via le trait `HandlesVisitorCookie` (utilisé dans `OpportunitiesController` et
`MesDonneesController`). Dès qu'un 2ème utilisateur accède à la plateforme, les
favoris se mélangent entre utilisateurs.

---

### Analyse complète (LT-2)

#### 1. Features Fortify à activer (ordre recommandé)

| Ordre | Feature                     | Commentaire                                                                |
| ----- | --------------------------- | -------------------------------------------------------------------------- |
| 0     | `login` / `logout`          | Déjà actif — rien à faire                                                  |
| 1     | `resetPasswords()`          | Dès le 2e utilisateur — page React à créer                                 |
| 2     | `emailVerification()`       | Si comptes sur invitation avec confirmation email                          |
| 3     | `registration()`            | Garder commenté — accès sur invitation, comptes créés via `artisan tinker` |
| 4     | `twoFactorAuthentication()` | Phase 3 uniquement                                                         |

**Règle :** Chaque feature décommentée exige une page React dans `resources/js/pages/auth/` — Fortify crash sans la view correspondante.

#### 2. Pages React auth existantes vs à créer

| Page                | Fichier                         | Statut                                      |
| ------------------- | ------------------------------- | ------------------------------------------- |
| Login               | `auth/login.tsx`                | ✅ Existe — bien implémentée                |
| Mot de passe oublié | `auth/forgot-password.tsx`      | ❌ À créer                                  |
| Reset password      | `auth/reset-password.tsx`       | ❌ À créer                                  |
| Vérification email  | `auth/verify-email.tsx`         | ❌ À créer si `emailVerification` activé    |
| Inscription         | `auth/register.tsx`             | ❌ Seulement si `registration()` décommenté |
| 2FA challenge       | `auth/two-factor-challenge.tsx` | ❌ Phase 3                                  |

#### 3. Migration favoris cookie → user_id

**État actuel :** table `favorites` — colonnes `company_id`, `session_id` (UUID cookie 90j), `notes`.

Étapes de migration :

1. Migration BDD : ajouter colonne `user_id` (nullable FK → `users.id`) sur `favorites`
2. Modifier `HandlesVisitorCookie::getVisitorId()` pour retourner `Auth::id()` si authentifié
3. Remplacer `Favorite::where('session_id', $sessionId)` → `where('user_id', Auth::id())` dans les 2 controllers
4. Script one-shot : associer les favoris cookie existants au `user_id` à la première connexion
5. Supprimer `HandlesVisitorCookie` et la colonne `session_id` après migration

**Complexité : faible** — 1 migration BDD + 2 controllers (`OpportunitiesController`, `MesDonneesController`).

#### 4. Controllers avec données "par visiteur" à isoler

| Controller                | Méthode                                                             | Donnée visiteur                                                 | Migration                                                                                                     |
| ------------------------- | ------------------------------------------------------------------- | --------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| `OpportunitiesController` | `list()`, `toggleFavorite()`, `updateFavoriteNote()`, `exportCsv()` | Favoris via `session_id`                                        | `session_id` → `user_id`                                                                                      |
| `MesDonneesController`    | `index()`                                                           | Favoris via `session_id` + suivies globales (`source='manual'`) | Favoris : idem ; Suivies : ajouter table pivot `user_tracked_companies` ou `added_by_user_id` sur `companies` |

**Point d'attention :** Les entreprises "suivies" (`source='manual'`) sont actuellement globales — tous les utilisateurs voient les mêmes. Avec multi-user, il faudra soit un `added_by_user_id` sur `companies`, soit une table pivot `user_tracked_companies`.

#### 5. Routes publiques vs protégées

Actuellement **toutes les routes sont sous `middleware('auth')`**, y compris `/guide` et `/presentation`.

| Route                                | Actuel                     | Cible                                    |
| ------------------------------------ | -------------------------- | ---------------------------------------- |
| `/login`                             | Public (Fortify)           | Public ✅                                |
| `/` Dashboard, `/opportunites`, etc. | `auth`                     | `auth` ✅                                |
| `/presentation`                      | `auth` → redirect `/guide` | Public (landing marketing)               |
| `/guide`                             | `auth`                     | Public ou `auth` selon stratégie produit |
| `/admin`                             | `auth`                     | `auth` + middleware `isAdmin` à créer    |

---

**Options de décision** :

- **A. Auth minimaliste** : login/logout + reset password. Inscription désactivée, comptes créés manuellement. Favoris migrés vers `user_id`. Effort : ~1 jour.
- **B. Auth complète** : inscription + email verification + reset. Accès ouvert. Effort : ~2-3 jours.
- **C. OAuth tierce** : Google/Azure via Socialite. Pas d'inscription formulaire. Effort : ~2 jours + config OAuth app.

**Option A recommandée** pour la plateforme actuelle (outil interne M&A, accès limité).

**Ne pas toucher à Fortify ni à `HandlesVisitorCookie`** avant que l'option soit choisie et consignée ici.

---

## ADR-003 · BodaccScanner — chunking mémoire pour scans volumétriques

**Date** : 2026-04-06  
**Mis à jour** : 2026-04-07  
**Statut** : ✅ Décidé et implémenté  
**Ticket** : LT-3

**Décision** : Option B — table de staging `bodacc_sync_queue`.

**Contexte** :
`BodaccScanner.php` accumulait les SIRENs en mémoire avant traitement (pattern collect-all-first).
Sur 10k annonces, ça passait. Pour un backfill annuel (50k+ records, 5 mots-clés), le pic mémoire
atteignait ~75 MB avant qu'un seul sync commence, puis la charge Eloquent s'y ajoutait.

**Ce qui a été implémenté** :

| Fichier                                                                    | Changement                                                                                                                                                                                                                         |
| -------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `database/migrations/2026_04_07_000001_create_bodacc_sync_queue_table.php` | Table `bodacc_sync_queue` — FK `scan_history_id`, unique `(scan_history_id, siren)`, index `(scan_history_id, status)`                                                                                                             |
| `app/Models/BodaccSyncQueue.php`                                           | Modèle Eloquent + scopes `pending()` / `forScan()`                                                                                                                                                                                 |
| `app/Services/Bodacc/BodaccScanner.php`                                    | Nouvelle méthode publique `scanAndQueue(int $days, int $scanHistoryId): int` + méthode privée `searchByKeywordAndQueue()` — les méthodes existantes (`scanRecentProcedures`, `searchByKeyword`) restent intactes pour le Job async |
| `app/Console/Commands/ScanBodaccCommand.php`                               | Refactorisé en deux phases : Phase 1 appelle `scanAndQueue()` (I/O réseau → BDD, mémoire constante), Phase 2 lit la staging table par `chunkById(50)` et marque chaque entrée `processed`/`failed`                                 |

**Fonctionnement en deux phases** :

1. **Phase 1 — scan BODACC** : `searchByKeywordAndQueue()` pagine l'API (100 records/page), extrait les SIRENs et fait un `upsert` immédiat dans `bodacc_sync_queue`. Seule la page courante est en RAM. La déduplication inter-keywords est garantie par la contrainte unique `(scan_history_id, siren)` — pas de Collection globale.
2. **Phase 2 — sync SIRENE** : `chunkById(50)` lit la staging table, appelle `CompanySynchronizer::sync()`, marque chaque entrée `processed` ou `failed` avec message d'erreur.

**Bénéfices** :

- Mémoire constante quelle que soit la taille du scan (10k ou 500k SIRENs)
- Reprise sur erreur : les SIRENs `failed` restent dans la table, consultables post-mortem
- Progression réelle visible dans la staging table : `SELECT status, COUNT(*) FROM bodacc_sync_queue WHERE scan_history_id = X GROUP BY status`

**Ce qui ne change pas** :

- `ScanBodaccProceduresJob` (Job async utilisé par le cron quotidien, petit volume) continue d'utiliser `scanRecentProcedures()` → Collection. Pas de migration de ce Job : le volume quotidien (~500 SIRENs) ne justifie pas la complexité.
- L'option `--limit` fonctionne identiquement — elle s'applique en Phase 2 avant le `chunkById`.

**Options écartées** :

- A. **Chunking yield** : la déduplication inter-keywords oblige à maintenir un `$seen[]` en RAM → ne résout qu'une partie du problème. Gain faible pour la complexité apportée.
- C. **Queue jobs** : rate limiting distribué sur SIRENE (2 req/s) non trivial à coordonner entre workers. Nécessite un driver queue non-sync. Overkill pour le cas d'usage actuel.

---

## ADR-004 · Wayfinder — activer ou désinstaller

**Date** : 2026-04-06
**Mis à jour** : 2026-04-07
**Statut** : ✅ Décidé et implémenté
**Ticket** : LT-4

**Décision** : suppression complète de Wayfinder du projet.

**Contexte** :
`laravel/wayfinder` était installé mais jamais utilisé — plugin Vite commenté dans
`vite.config.ts`, fichiers générés stales dans `resources/js/actions/` et `resources/js/routes/`,
zéro import dans le code applicatif.

**Options considérées** :

| Option      | Effort | Impact                                                  |
| ----------- | ------ | ------------------------------------------------------- |
| Activation  | 2–3h   | Navigation typée, refactor progressif fetch → Wayfinder |
| Suppression | 30 min | Codebase plus propre, on reste sur URLs en dur          |

**Arguments ayant conduit à la suppression** :

- Zéro usage actuel → dette sans bénéfice
- ADR-001 a standardisé `router.visit()` avec URLs en dur — Wayfinder n'apporterait qu'un typage supplémentaire, pas de changement de pattern
- Plugin Vite incompatible avec l'environnement Docker (dépendance `php artisan` au build node)
- 17 controllers non couverts par les fichiers générés (périmés dès le départ)
- 30 min de nettoyage vs 2–3h d'activation + maintenance ongoing

**Ce qui a été fait (2026-04-07)** :

- `laravel/wayfinder` retiré de `composer.json`
- `@laravel/vite-plugin-wayfinder` retiré de `package.json`
- Import et bloc plugin supprimés de `vite.config.ts`
- `resources/js/wayfinder/index.ts` supprimé
- `resources/js/actions/` et `resources/js/routes/` à supprimer manuellement (`sudo rm -rf`) — fichiers appartenant à root (créés par Docker)
- `resources/js/wayfinder/CLAUDE.md` mis à jour

**Conséquence** :
Le prochain build prod (Dockerfile.prod : `npm ci` + `composer install`) n'installera plus ces packages.
Aucune commande manuelle requise en déploiement.

---

## ADR-005 · Table de référence `naf_ref` en remplacement du `CASE WHEN` généré

**Date** : 2026-08-17
**Statut** : ❌ Écarté — mesuré, le gain n'existe pas

**Question posée** : remplacer `NafService::buildFamilleSQL()` (un `CASE WHEN` généré, ~1,7 ko de
SQL, 10 sites de génération) par une table `naf_ref` (~730 lignes : code, millésime, libellé,
division, famille, score) jointe et indexée.

**Décision : ne pas le faire.** Le `CASE WHEN` reste la source du classement en SQL.

### Ce qui a été mesuré

Comparaison sur les **agrégations réelles**, pas sur un banc synthétique. Table `naf_ref` construite
à l'identique (783 lignes, PK sur le code, index sur la famille, `ANALYZE TABLE` fait), meilleur de
3 exécutions à chaud :

| Agrégation | `CASE WHEN` | `LEFT JOIN naf_ref` | Plancher (`COUNT(*)` nu) |
|---|---:|---:|---:|
| Cessions 2025 par famille (`bodacc_scan`) | **117 ms** | 136 ms | 7 ms |
| Reprises par famille (`companies`) | **67 ms** | 73 ms | 29 ms |

**Le JOIN est plus lent dans les deux cas.** Le `CASE` s'évalue en mémoire sur une ligne déjà lue ;
le JOIN ajoute une recherche par ligne. La prémisse « un JOIN indexé sera plus rapide » est fausse
à cette échelle.

### Trois raisons de fond, au-delà des chiffres

1. **Ce n'est pas la classification qui coûte, c'est le balayage.** Sur `bodacc_scan` 2025, un
   `GROUP BY LEFT(code_naf,2)` — la classification la plus triviale possible — coûte déjà 231 ms
   contre 45 ms pour un `COUNT(*)` nu. Optimiser le `CASE` s'attaque à la portion congrue.

2. **Les chemins chauds ne l'utilisent déjà plus.** `vendeur_potentiels.famille` et
   `sirene_entreprises.famille` sont des colonnes **précalculées** (223 k et 4,3 M lignes) : le
   `CASE` n'y tourne qu'au rebuild nocturne et à l'import mensuel, hors requête HTTP.

3. **Ce serait une régression d'architecture.** La phase 5 vient de ramener les familles à **une
   seule source** (`resources/naf/familles.json`, lue par PHP et TypeScript). Une table `naf_ref`
   en réintroduirait une seconde, à reseeder à chaque déploiement et à garder alignée — exactement
   le problème de dérive qu'on vient de supprimer. Le millésime (ADR non nécessaire, cf. phase 6)
   doublerait en plus les lignes et ajouterait un `WHERE` à chaque jointure.

### Ce qui ferait rouvrir la question

- Un besoin de **jointure SQL sur le libellé ou le score** depuis un outil externe (BI, export)
  qui n'a pas accès au config — là, une table serait le bon véhicule.
- Une nomenclature à **plusieurs milliers de familles**, où le `CASE` deviendrait ingérable.

Aucun des deux n'est le cas aujourd'hui : 25 familles, tout le SQL est généré par le service.

---

## ADR-006 · Qualification patrimoniale — écarter les véhicules de détention du scope vendeur

**Date** : 2026-08-17
**Statut** : ✅ Décidé et implémenté

**Contexte**

**Un cinquième du périmètre vendeur** est constitué de sociétés de détention : SCI, foncières,
holdings. Elles publient les mêmes annonces BODACC qu'une entreprise en activité (changement de
gérant, de siège) et scorent donc haut — **77 % des « très probables »**. Le score n'est pas faux :
il est appliqué à des sociétés qui ne se vendent pas comme des entreprises.

⚠️ **Deux ratios, et un seul des deux est stable — la première rédaction disait l'inverse.**
`vendeur_potentiels` est reconstruite chaque nuit sur une fenêtre glissante de 24 mois, d'où
l'avertissement initial « citez le ratio, pas le total ». Mesuré des deux côtés d'un rebuild, c'est
faux pour le ratio de périmètre :

| | table périmée (18/08, matin) | après rebuild (18/08, après-midi) |
|---|---:|---:|
| lignes | 166 830 | **225 936** |
| patrimoniales | 35 545 | 35 583 |
| **% du périmètre** | **21,3 %** | **15,7 %** |
| « très probables » patrimoniales | 1 403 / 1 831 | 1 403 / 1 831 |
| **% des très probables** | **76,6 %** | **76,6 %** |

Le **dénominateur** bouge (la fenêtre glissante), pas le numérateur : c'est donc l'ABSOLU des
patrimoniales qui est stable, et le ratio de périmètre qui dérive. Le ratio des « très probables »,
lui, tient — c'est celui qui porte la décision.

⚠️ **La cause du saut n'était pas une dérive lente** : 58 459 annonces `modification` (mars→août
2026) sont arrivées dans `bodacc_scan` **après** le dernier rebuild nocturne. Un chiffre lu dans
`vendeur_potentiels` ne vaut donc que si la table a été reconstruite depuis le dernier
`bodacc:scan-year` — cf. `CLAUDE.md` §8.5.

**Décision**

Un drapeau `is_patrimonial` précalculé au rebuild nocturne, **exclu par défaut du scope vendeur,
rappelable d'un clic**. Règle en une phrase : *objet de détention* (forme juridique civile de
détention, ou NAF de holding) **et** *absence de substance* (ni salarié ni CA connu).

Règle et listes centralisées dans `App\Support\SocietePatrimoniale` — même pattern que
`AgeDirigeant` et `TrancheEffectif`.

**Options écartées**

| Option | Pourquoi elle est écartée |
|--------|---------------------------|
| **Exclusion en dur dans `VendeurRepository`** | Invisible et irréversible. `effectifs = 0` vaut « non renseigné » autant que « aucun salarié » (§8.5) : le critère se trompera parfois, et il faut pouvoir le constater |
| **Catégorie juridique lue dans `sirene_entreprises`** | La table est importée en périmètre `commerciales` : **aucun code `65xx`**, et 11,5 % de couverture sur les 68.20B. La donnée vit dans `bodacc_scan.forme_juridique`, à 100 % |
| **Exclure le préfixe NAF `68.20`** | `68.10Z` (marchands de biens) et `68.31Z` (agences immobilières, 2,2 salariés de moyenne) sont de vraies cibles et vivent dans la même division |
| **Exclure le préfixe juridique `65`** | Aurait marqué 4 800 entreprises vivantes : SCP de notaires (13,9 salariés), SCP d'avocats, sociétés civiles de moyens, EARL et SCEA. D'où une **liste explicite de 8 codes** |
| **Exception dédiée aux syndics (NAF 68.32A)** | Remplacée par la garde de substance générale : un syndic qui emploie quelqu'un est protégé parce qu'il a des salariés, pas parce qu'il porte ce code. Une règle au lieu d'une exception |
| **Ne pas scorer les patrimoniales** | Rend le retour arrière coûteux (41 k SIREN à rescorer). Le score reste calculé pour tout le monde ; seul l'affichage filtre |

**Conséquences**

- Le KPI « vendeurs potentiels » perd **une fraction variable** de son effectif (21,3 % sur la table
  du matin, 15,7 % après rebuild — cf. le tableau ci-dessus), et les « très probables » **plus des
  trois quarts** (1 831 → **428**), proportion elle stable. Tous les compteurs suivent — c'est une
  rupture voulue dans les séries. Mesuré le 18/08/2026 après rebuild : 225 936 → **190 353**.
- **Une seule exception au filtre : `searchVendeurs`.** Une recherche explicite doit trouver ce
  qu'on lui demande ; masquer un SIREN que l'utilisateur vient de taper ferait passer l'outil pour
  cassé. L'exception est commentée sur place pour ne pas être « alignée » de bonne foi.
- **Pas de bascule sur la carte d'accueil**, seulement une mention. Ses cercles sont un agrégat
  précalculé `dept × famille × 4 tranches de fraîcheur` : rendre le drapeau optionnel doublerait ce
  cube et rendrait les compteurs de période ambigus. La carte découvre, le Module Vendeur prospecte.

**Ce qui ferait rouvrir la question**

- Une **couverture de CA** qui cesserait d'être marginale (0,4 % aujourd'hui) : la garde de
  substance reposerait alors réellement sur deux jambes, pas sur l'effectif seul.
- Un import SIRENE en `--perimetre=morales`, qui rendrait la catégorie juridique INSEE disponible
  pour les sociétés civiles — sans changer la règle, seulement sa source.

---

## ADR-007 · Enum PHP + type union TS générés depuis `familles.json`

**Date** : 2026-08-18
**Statut** : ❌ Écarté (mesuré : le garde-fou existant couvre le même risque, sans fichier généré)

**Contexte**

Une famille supprimée laisse derrière elle du code qui la cite. Une comparaison `in_array(…, true)`
sur un slug disparu ne lève rien : la branche meurt en silence. `SecteurCessionCriterion` en a porté
**sept** simultanément — commerce, industrie, BTP et santé tombaient au plancher du score sans que
rien ne le signale. L'idée était de générer un enum PHP et un type union TS depuis `familles.json`,
pour qu'un slug supprimé devienne une erreur fatale à l'exécution et une erreur au build.

**Décision** : ne pas le construire. Élargir à la place le contrôle 2 de `NafSlugsReferencesTest`,
qui n'inspectait que les constantes nommées `*_FAMILLES`, pour qu'il détecte **tout tableau dont la
majorité des valeurs sont des slugs connus**, quelle que soit sa forme syntaxique.

**Ce que l'audit a mesuré**

| Mesure | Valeur |
|--------|--------|
| Slugs en dur dans tout le front (`.ts`/`.tsx`) | **0** |
| Slugs en dur en production PHP | **9** (8 dans `SecteurCessionCriterion`, 1 repli dans `NafService`) |
| Slugs en dur ailleurs | tests (**26**) et une migration (**19**) — qui doivent rester **figés** |

**Pourquoi l'enum n'améliore pas la garantie**

Un enum **écrit à la main** serait une seconde source de vérité : supprimer un slug du JSON ne
supprimerait pas le cas, donc aucune erreur — l'inverse du but. Un enum **généré** ne protège
qu'après régénération, et pour vérifier qu'on y a pensé il faut… un test de dérive. La chaîne
retombe donc sur un test, comme aujourd'hui, avec trois pièces mobiles en plus (dossier `app/Enums`
inexistant à ce jour, commande de génération, fichier généré). **L'enum ne renforce pas la garantie,
il l'allonge.**

Le volet TypeScript, lui, protégerait **zéro littéral** : le backend n'envoie que des slugs et le
front les traite comme des chaînes opaques passées à `familleLabel()`. C'était l'objectif de la
refonte NAF, et il est atteint.

**Ce que le contrôle élargi garantit — vérifié en le faisant échouer**

1. un slug périmé dans une liste existante → détecté (fichier, ligne, valeur) ;
2. une liste de familles sous **un autre nom** (`SECTEURS_PRIORITAIRES`) → détectée, alors qu'elle
   ne l'était par **aucun** contrôle auparavant. C'est le seul trou réel que l'enum aurait bouché.

✅ **Trou refermé le 18/08/2026 — l'ancrage syntaxique a été supprimé.** Le contrôle 2 exigeait
`const\s+(\w+)\s*=\s*\[` : une `private array $secteursCibles = [...]`, une variable locale ou un
argument inline échappaient, si bien que « quel que soit son nom » ne valait en fait que pour les
CONSTANTES. Il balaye désormais **tout littéral `[...]`**, le seuil de majorité restant seul juge.

Mesuré en élargissant, sur `app/` + `resources/js/` :

| Mesure | Valeur |
|--------|--------|
| Blocs `[...]` balayés | **5 326** |
| Blocs retenus par le seuil | **2** (les deux listes de `SecteurCessionCriterion`) |
| Faux positifs | **0** |

Vérifié en le faisant échouer sur les trois formes qui échappaient — propriété privée, variable
locale, argument inline d'`in_array` — chacune signalée avec fichier, ligne et valeur, puis retour
au vert. Seul ajout nécessaire : retirer les **heredoc/nowdoc** avant extraction, le prompt JSON
d'`ExtractMaEntitiesRequest` citant des secteurs entre crochets.

⚠️ **Ce contrôle ne voit que ce qui EXISTE.** Une famille ajoutée à `familles.json` que personne
n'a classée ne lui apparaît pas — il n'y a aucun littéral à inspecter. Cet oubli-là est gardé
séparément, par l'assertion d'exhaustivité de `CriteresVocabulaireTest` (les clés du barème ===
`config('naf.familles')`). L'enum écarté ici ne l'aurait pas couvert davantage.

⚠️ Le contrôle 1, lui, reste un balayage textuel : il attrape un slug DISPARU sous n'importe quelle
forme, mais ne connaît pas les fautes de frappe.

⚠️ Le seuil « majorité de valeurs connues » n'est pas cosmétique : une heuristique large avait
produit **271 faux positifs** (`ca_min`, `is_pme`, `familleavis_lib`…), et un test bruyant finit
désactivé.

**Ce qui ferait rouvrir la question**

- Des slugs qui réapparaîtraient **en dur dans le front** (aujourd'hui : zéro).
- Un besoin de les manipuler comme un type fermé côté PHP (exhaustivité d'un `match`), que le
  contrôle textuel ne peut pas offrir.

⚠️ **Ce qu'aucun des deux n'aurait attrapé, et qui est arrivé.** Le vrai coût d'un slug périmé ne
s'est pas manifesté par une branche morte mais par un **filtre muet** : un lien portant le slug
PARENT d'une famille éclatée (`tech_numerique`) rendait **0 résultat**, faute d'expansion. Ni un
enum ni un test de références n'auraient rien signalé — les deux slugs existent, ils ne désignent
simplement plus aucune ligne.

⚠️ **Et le correctif lui-même a été annoncé trop tôt.** `resolveFamilles()` n'avait été posé que sur
`getVendeursPotentiels` : Acquéreurs, Annonces et Analyse Sectorielle rendaient toujours 0, et la
page Analyse du Module Vendeur retombait sur « tous les secteurs » sans le dire. Cinq symptômes pour
une cause, trouvés en trois passes successives — le défaut n'est pas la difficulté du correctif,
c'est d'avoir corrigé **par symptôme au lieu de par inventaire**. L'expansion vit désormais dans les
repositories (`CessionsRepository::applyFamille`, `VendeurRepository`), qui voient tous les appelants
(commits `5f33929`, `4999165`, `98efe95`).

---

## ADR-008 · Expansion d'un filtre secteur — slug disparu seulement, ou tout slug éclaté

**Date** : 2026-08-19
**Statut** : ✅ Décidé et implémenté

**Contexte**

`NafService::resolveFamilles()` appliquait `expandFamille()` à **toute** valeur reçue. Deux besoins
opposés arrivent pourtant par la même query string, et rien ne les distingue à la lecture :

- un **signet posé avant un éclatement** doit garder son sens large (« Restauration » signifiait la
  division 56 entière) ;
- un **clic d'aujourd'hui** dans la liste déroulante doit valoir exactement ce que dit le libellé.

Deux familles ont survécu à leur propre éclatement avec un sens rétréci : `restauration` (devenue
« Restauration collective & traiteur », 56.21 et 56.29) et `commerce_distribution` (la division 45
en est sortie vers `automobile`). Les étendre revenait à servir la famille mère à qui demandait la
fille.

**Ce que l'écart a produit** (mesuré le 19/08/2026 sur le tableau de la carte d'accueil, en base de DÉVELOPPEMENT — les volumes de reprises y diffèrent de la prod documentée au `CLAUDE.md` §8 ; ce sont les RATIOS qui portent la décision)

| Filtre coché | Rendu | Attendu |
|---|---|---|
| Restauration collective & traiteur — vendeurs | 8 585 | **548** |
| Restauration collective & traiteur — reprises | 5 805 | ~170 |
| Commerce & distribution — vendeurs | 10 133 dont 29 lignes `automobile` sur les 100 premières | 10 133 − automobile |

Symptôme observable sans connaître la cause : la colonne « Secteur » affichait « Restauration
rapide » et « Débits de boissons » sous un filtre qui ne les nommait pas, et **la somme des 25
compteurs par famille dépassait le total** — 50 286 contre 42 916 reprises, 202 387 contre 190 415
vendeurs, 4 787 k contre 4 318 k sur le marché.

**Décision** : `expandFamille()` n'étend qu'un slug **absent de `config('naf.familles')`**. Un slug
encore déclaré vaut exactement lui-même. La filiation complète reste lisible via
`descendantsDe()`, qui ne sert qu'à réécrire de la donnée stockée.

La compatibilité des signets se règle donc **à la source** : `saved-searches:expand-familles
--before=<date de déploiement>` traduit une fois pour toutes les recherches enregistrées avant le
changement. `--before` est obligatoire — rejouée sans coupure, la commande rouvrirait des recherches
que l'utilisateur a voulues étroites.

**Alternative écartée** : un marqueur explicite dans la query string (`familles_legacy[]=…`) émis
par les seules recherches enregistrées. Il évite la passe de migration, mais fait vivre **deux
vocabulaires en parallèle** dans une URL qui est déjà l'état canonique de la page (`CLAUDE.md` §12) :
chaque nouveau consommateur du filtre devrait connaître les deux, et l'oubli se traduirait à nouveau
par un compteur faux plutôt que par une erreur.

**Ce que ça coûte**

Un signet antérieur au déploiement et **non migré** rétrécit en silence — c'est le défaut que
l'expansion cherchait à éviter, déplacé de la lecture vers une passe unique et vérifiable
(`--dry-run` affiche chaque réécriture). Le compromis est assumé : un filtre qui ment à chaque
lecture est plus coûteux qu'une passe qu'on peut relire.

⚠️ Ne s'applique **qu'aux filtres**. Une LIGNE stockée reste ambiguë après un éclatement et se
recalcule depuis le code NAF (`naf:recompute-familles`) — cette règle-là n'a pas changé.
