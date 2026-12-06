# DECISIONS.md — Cimeo · Décisions d'architecture

Une décision par section. Le code, les tests et `CLAUDE.md` citent ces numéros : ils ne changent pas.
Statuts : ✅ décidée et implémentée · ⏳ en attente · ❌ proposition écartée.
Une alternative écartée ne se repropose pas sans le fait nouveau que sa section demande.

---

## ADR-001 · Données de page : Inertia plutôt que `fetch`

Date : 2026-04-06 · Statut : ✅

**Contexte.** Les pages du Module Cessions chargeaient leurs données par `fetch` : un appel et un
`useEffect` par panneau, une pagination réécrite à la main dans l'historique du navigateur.

**Décision.** Les données de page arrivent en props Inertia ; un changement de filtre les recharge
par `router.visit(…, { only: [...], preserveState: true })`. `fetch` n'est permis que dans les cas
suivants, et un nouveau cas s'ajoute ici avant d'entrer dans le code :

- suivi d'une tâche longue : l'avancement d'un traitement lancé par l'utilisateur ;
- widget autonome : le statut des services d'`Admin.tsx` ;
- action ponctuelle de l'utilisateur (`POST`, `PATCH`, `DELETE`) : favoris et notes, enrichissement à
  la demande, ajout d'une entreprise ;
- téléchargement : `ExportCsvButton.tsx`. Le serveur peut refuser un export ; `fetch` distingue le
  CSV du refus JSON et affiche une notification, là où une navigation afficherait une page d'erreur ;
- service tiers hors Laravel : la BAN (`api-adresse.data.gouv.fr`), pour le géocodage d'une ligne
  dans `HomeMap.tsx` et l'autocomplétion de ville dans `CitySearchBox.tsx` ;
- recherche à la frappe dans un widget : `CompanySearchWidget.tsx` (`/api/lookup`),
  `VendeurSearchWidget.tsx` (`/api/module-vendeur/search`). Le résultat est éphémère, ce n'est pas un
  état de la page ;
- points de carte au zoom ≥ 8 (`GeographicMap.tsx`, `HomeMap.tsx`, `/api/*/companies-map`) : la
  donnée dépend du cadre visible, recalculé à chaque déplacement. Avec un cadre
  (`App\Support\MapBounds`), la réponse n'est pas cachée (une clé par cadre) ; sans cadre, elle est
  filtrée par département et cachée. Plafonds : `git grep -n -F 'limit($bounds' -- app`.

Contrôle : chaque fichier de `git grep -l "fetch(" -- resources/js` relève d'un cas ci-dessus, d'une
issue ouverte ou d'une ligne de `BACKLOG.md`.

**Alternatives écartées.**
- `fetch` généralisé : courses entre réponses, CSRF et états de chargement et d'erreur gérés à la
  main dans chaque composant.
- Rechargement Inertia sans `only` : chaque filtre recalcule toutes les props de la page.

**Conséquences.** Le contrôleur d'une page fournit ses données au rendu Inertia (méthode `page()`)
et partage ses calculs avec l'API quand elle existe.

---

## ADR-002 · Authentification multi-utilisateurs

Date : 2026-04-06 · Statut : ⏳ en attente d'une décision produit

**Contexte.** Seules la connexion et la déconnexion sont actives : les autres fonctions de Fortify
sont en commentaire (`config/fortify.php`) et `resources/js/pages/auth/` ne contient que la page de
connexion. Toutes les routes applicatives sont sous `auth`. Les données propres au visiteur
(favoris, recherches enregistrées) sont rattachées à un cookie de navigateur, pas à l'utilisateur
(trait `HandlesVisitorCookie`, colonnes `session_id`). Les entreprises suivies
(`companies.source = 'manual'`) sont communes à tous.

**Décision.** Aucune tant qu'une option n'est pas choisie ici ; l'option A est recommandée (outil
interne, accès limité). D'ici là, ne toucher ni à Fortify ni à `HandlesVisitorCookie`.

**Options.**
- A. Auth minimale : connexion et réinitialisation du mot de passe, comptes créés à la main, données
  du visiteur migrées vers `user_id`.
- B. Auth complète : inscription, vérification de l'e-mail, réinitialisation ; accès ouvert.
- C. OAuth (Google ou Azure par Socialite), sans formulaire d'inscription.

**Conséquences, quelle que soit l'option.**
- Chaque fonction de Fortify activée demande sa page React dans `resources/js/pages/auth/` et sa vue
  déclarée dans `FortifyServiceProvider`.
- Données du visiteur : `user_id` sur `favorites` et `saved_searches`, adaptation de chaque
  utilisateur du trait (`git grep -l HandlesVisitorCookie -- app`), rattachement des lignes
  existantes à la première connexion, puis retrait du trait et de `session_id`.
- Entreprises suivies : `added_by_user_id` sur `companies` ou table pivot.
- `/admin` demanderait un middleware d'administration, qui n'existe pas.

---

## ADR-003 · Scan BODACC : table de staging plutôt que collecte en mémoire

Date : 2026-04-06 · Statut : remplacée par l'ADR-012 (lot 4) : le BODACC se lit jour par jour, sans file de SIREN ni synchronisation INSEE

**Contexte.** `BodaccScanner` accumulait tous les SIREN d'un scan avant d'en synchroniser un seul :
la mémoire croissait avec le volume, ce qui compromettait les rattrapages sur une année.

**Décision.** Une table de staging, `bodacc_sync_queue`, et deux phases dans `ScanBodaccCommand`
(`bodacc:scan`, planifiée chaque jour dans `bootstrap/app.php`) :
1. `BodaccScanner::scanAndQueue()` pagine l'API BODACC et écrit chaque page en staging ; l'index
   unique `(scan_history_id, siren)` dédoublonne entre mots-clés ;
2. la commande relit la staging par `chunkById`, synchronise chaque SIREN
   (`CompanySynchronizer::sync()`) et le marque `processed`, ou `failed` avec son erreur.

**Alternatives écartées.**
- Générateur (`yield`) : dédoublonner entre mots-clés garde en mémoire la liste des SIREN vus ; le
  problème n'est résolu qu'en partie.
- Un job de queue par SIREN : l'API SIRENE limite le débit par IP, toutes commandes confondues, et
  répartir ce débit entre workers n'est pas trivial.

**Conséquences.** Mémoire constante quel que soit le volume. Les SIREN `failed` et `pending`
restent en table pour analyse, les `processed` sont supprimés trois mois après leur traitement
(`model:prune`, chaque dimanche, `bootstrap/app.php`) ; l'avancement d'un scan se lit en SQL
(`SELECT status, COUNT(*) FROM bodacc_sync_queue WHERE scan_history_id = … GROUP BY status`).
`--limit` borne la phase 2.

---

## ADR-004 · Wayfinder retiré

Date : 2026-04-06 · Statut : ✅

**Contexte.** `laravel/wayfinder` était installé sans servir : plugin Vite en commentaire, fichiers
générés périmés, aucun import dans le code.

**Décision.** Retirer Wayfinder : paquets Composer et npm, plugin de `vite.config.ts`, fichiers
générés.

**Alternative écartée.**
- Activer Wayfinder : il n'aurait ajouté que le typage des URL, l'ADR-001 standardisant
  `router.visit()` sur des URL écrites ; et son plugin Vite appelle `php artisan` pendant le build
  Node, ce que l'environnement Docker ne permet pas.

**Conséquences.** Les URL restent écrites en dur côté front. Le build de prod
(`docker/Dockerfile.prod`) n'installe plus ces paquets ; rien à faire au déploiement. Contrôle :
`grep -n -i wayfinder composer.json package.json vite.config.ts` est vide.

---

## ADR-005 · Pas de table `naf_ref` à la place du `CASE WHEN` généré

Date : 2026-08-17 · Statut : ❌ écarté, mesuré

**Contexte.** Proposition : remplacer le `CASE WHEN` que génère `NafService::buildFamilleSQL()`
(appelants : `git grep -n "buildFamilleSQL(" -- app`) par une table `naf_ref` (code, millésime,
libellé, famille, score) jointe et indexée, en pariant qu'une jointure indexée serait plus rapide.

**Décision.** Le `CASE WHEN` reste la source du classement en SQL. Mesuré le 2026-08-17 sur les
agrégations réelles, meilleur de trois exécutions : la jointure est plus lente (cessions 2025 par
famille : 117 ms contre 136 ms ; reprises par famille : 67 ms contre 73 ms). Ce qui coûte est le
balayage de la table, pas la classification ; et les chemins chauds lisent déjà une colonne
`famille` précalculée (`vendeur_potentiels` au rebuild nocturne, `sirene_entreprises` à l'import),
hors requête HTTP.

**Alternative écartée.**
- Table `naf_ref` jointe : plus lente à la mesure, et seconde source des familles à côté de
  `resources/naf/familles.json`, à resemer à chaque déploiement et à garder alignée.

**Conséquences.** `familles.json` reste la seule source des familles. La question se rouvre si un
outil externe (BI, export) doit joindre en SQL le libellé ou le score, ou si le nombre de familles
(`jq '.familles | length' resources/naf/familles.json`) rendait le `CASE` ingérable.

---

## ADR-006 · Sociétés patrimoniales écartées du périmètre vendeur

Date : 2026-08-17 · Statut : remplacée par l'ADR-016, qui retire aussi le score des sociétés de détention (le drapeau `is_patrimonial` et la règle de détention restent)

**Contexte.** Des sociétés de détention (SCI, foncières, holdings) publient les mêmes annonces
BODACC qu'une entreprise en activité (changement de gérant, de siège) et scorent donc haut : 76,6 %
des vendeurs « très probables », mesuré le 2026-08-18 avant et après un rebuild. Le score n'est pas
faux ; il s'applique à des sociétés qui ne se vendent pas comme des entreprises.

**Décision.** Un drapeau `vendeur_potentiels.is_patrimonial`, calculé au rebuild nocturne, écarte
ces sociétés par défaut ; le Module Vendeur les rappelle par `include_patrimonial`. Règle,
dans `App\Support\SocietePatrimoniale` : objet de détention (forme juridique de
`FORMES_DE_DETENTION` ou NAF de `NAF_DE_DETENTION`) et absence de substance (ni salarié ni CA connu).

**Alternatives écartées.**
- Exclusion en dur dans `VendeurRepository` : invisible et irréversible, alors que `effectifs = 0`
  veut aussi dire « non renseigné » et que le critère se trompera parfois.
- Catégorie juridique lue dans `sirene_entreprises` : la table est importée en périmètre
  `commerciales`, sans société civile ; la forme juridique vit dans `bodacc_scan.forme_juridique`.
- Exclure le préfixe NAF `68.20` : `68.10Z` (marchands de biens) et `68.31Z` (agences
  immobilières), de la même division, sont de vraies cibles.
- Exclure le préfixe juridique `65` : il marquerait des sociétés en activité (SCP de notaires et
  d'avocats, sociétés civiles de moyens, EARL, SCEA) ; d'où une liste explicite de codes.
- Exception dédiée aux syndics (`68.32A`) : la garde de substance couvre le cas par une règle.
- Ne pas scorer les patrimoniales : le retour arrière imposerait de les rescorer toutes ; le score
  reste calculé, seul l'affichage filtre.

**Conséquences.**
- Les compteurs vendeurs perdent les patrimoniales : rupture voulue dans les séries (le 2026-08-18,
  les « très probables » sont passés de 1 831 à 428).
- Une seule lecture sans ce filtre : `VendeurRepository::searchVendeurs`, parce qu'une recherche
  explicite doit trouver le SIREN tapé (exception commentée sur place).
- La carte d'accueil n'a pas de bascule : ses compteurs vendeurs
  (`VendeurRepository::getVendeursByDeptFamille`, agrégat département × famille × fraîcheur)
  excluent les patrimoniales.
- La question se rouvre si la couverture du CA cesse d'être marginale (la garde de substance ne
  reposerait plus sur l'effectif seul), ou si SIRENE est importé en `--perimetre=morales` (même
  règle, autre source).

---

## ADR-007 · Pas d'enum généré depuis `familles.json`

Date : 2026-08-18 · Statut : ❌ écarté

**Contexte.** Une famille supprimée laisse derrière elle du code qui la cite, et `in_array(…, true)`
sur un slug disparu ne lève rien : la branche meurt en silence. `SecteurCessionCriterion` a porté
sept slugs morts à la fois, qui envoyaient quatre secteurs au plancher du score. Proposition :
générer un enum PHP et un type union TS depuis `familles.json`.

**Décision.** Pas d'enum. Deux tests gardent le même risque :
- `NafSlugsReferencesTest` : le contrôle 1 signale toute citation d'un slug de
  `familles_historiques` ; le contrôle 2 traite comme liste de familles tout littéral `[...]` dont
  la majorité des valeurs sont des slugs connus, quels que soient son nom et sa forme (constante,
  propriété, variable, argument), commentaires et heredoc retirés, et y signale chaque valeur
  inconnue ;
- `CriteresVocabulaireTest::test_le_bareme_secteur_couvre_exactement_les_familles_naf` : une
  famille ajoutée sans être classée dans le barème fait échouer le test.

**Alternatives écartées.**
- Enum écrit à la main : seconde source de vérité ; retirer un slug du JSON ne retire pas le cas.
- Enum généré : ne protège qu'après régénération, ce qui demande quand même un test de dérive, plus
  une commande, un fichier généré et un dossier `app/Enums`.
- Type union TS : ne protégerait aucun littéral, le front traitant les slugs comme des chaînes
  opaques passées à `familleLabel()`.

**Conséquences.** Le seuil de majorité est ce qui tient les faux positifs : l'assouplir rendrait le
test bruyant. Le contrôle 1 est textuel et ne voit pas une faute de frappe. La question se rouvre si
des slugs réapparaissent en dur dans le front, ou s'il faut un type fermé côté PHP (exhaustivité
d'un `match`).

---

## ADR-008 · Un filtre secteur n'élargit que les slugs disparus

Date : 2026-08-19 · Statut : ✅

**Contexte.** Un filtre secteur reçoit par la même query string deux demandes que rien ne
distingue : un signet posé avant l'éclatement d'une famille doit garder son sens large, un clic
d'aujourd'hui doit valoir exactement son libellé. Faute d'élargissement, un signet portant le slug
d'une famille éclatée rendait 0 résultat (correctifs `5f33929`, `4999165`, `98efe95`). Mais
`NafService::resolveFamilles()` élargissait alors toute valeur, y compris `restauration` et
`commerce_distribution`, qui ont survécu à leur éclatement avec un sens rétréci : il servait la
famille mère à qui demandait la fille. Mesuré le 2026-08-19 en base de développement,
« Restauration collective & traiteur » rendait 8 585 vendeurs au lieu de 548, et la somme des
compteurs par famille dépassait le total.

**Décision.** `expandFamille()` n'élargit qu'un slug absent de `config('naf.familles')` ; un slug
déclaré vaut lui-même. La filiation complète reste lisible par `descendantsDe()`, qui ne sert qu'à
réécrire de la donnée stockée. Les recherches enregistrées avant le déploiement se traduisent une
fois, à la source : `saved-searches:expand-familles --before=<date de déploiement>`. `--before` est
obligatoire (rejouée sans coupure, la commande élargirait des recherches voulues étroites) et
`--dry-run` montre chaque réécriture. Appelants : `git grep -n "resolveFamilles(" -- app`.

**Alternative écartée.**
- Marqueur explicite dans la query string (`familles_legacy[]`) : deux vocabulaires vivraient dans
  l'URL, état canonique de la page, et chaque consommateur du filtre devrait connaître les deux.

**Conséquences.** Un signet antérieur et non migré rétrécit en silence : compromis assumé, une passe
qu'on peut relire coûte moins qu'un filtre faux à chaque lecture. La règle ne vaut que pour les
filtres : une ligne stockée se recalcule depuis son code NAF (`naf:recompute-familles` à l'origine ; depuis #576, rechargement du stock SIRENE et chaîne de nuit).

---

## ADR-009 · Moteur de base : PostgreSQL avec pgvector

Date : 2026-11-03 · Statut : ⏳ décidée, migration à faire après I4

**Contexte.** La recherche par le sens (IA2 de `BACKLOG.md`) compare des empreintes numériques de
textes, des vecteurs : il faut une base qui les range, les indexe et les filtre avec la liste de
prospection. La base est MySQL 8.4 en dev, en prod et en CI
(`grep -n -E 'image: (mysql|postgres|mariadb)' docker-compose.yml docker-compose.prod.yml .github/workflows/ci.yml`),
sous Laravel 12 (`php artisan --version` : 12.70.1 le 2026-11-03). Textes candidats, en prod le 2026-10-20 :
342 953 annonces `bodacc_announcements`, 1 535 articles `ma_news`, 1 497 024 lignes `bodacc_scan`
(`database/audit/mesures-prod-2026-10-20.txt`). Longueurs mesurées en dev le 2026-11-03 par
`SELECT COUNT(*), AVG(…), SUM(…)` sur `CHAR_LENGTH` des colonnes, lancé par `php artisan tinker` :
titre et contenu des annonces, 693 caractères en moyenne, 231 millions pour 334 087 lignes ; titre
et résumé des articles, 272 caractères en moyenne ; JSON brut de `bodacc_scan`, 2 812 caractères en
moyenne sur les lignes `id <= 20000`, qui n'est pas un texte à vectoriser en entier. Contraintes de l'utilisateur (2026-11-03) : une API
externe payante est acceptée selon la proposition, l'envoi de textes à un service tiers aussi,
l'application tourne sur son VPS privé. Elle envoie déjà les articles de presse à Claude
(`git grep -n "'model'" -- app/Http/Integrations/Claude`).

**Décision.** PostgreSQL avec l'extension pgvector remplace MySQL. Les vecteurs sont calculés par
une API externe, Voyage AI, appelée par le paquet officiel `laravel/ai`. Le choix se fait
maintenant, la migration après l'extinction des anciennes pages (I4) et avant IA2 ; IA1 n'en
dépend pas. D'ici là, tout code neuf ou modifié suit la règle Eloquent de `CLAUDE.md` (§ Code neuf
ou modifié) : il ne contient plus de SQL propre à MySQL, mais le comportement peut encore changer
d'un moteur à l'autre. Trois écarts connus : la collation `utf8mb4_unicode_ci`
(`grep -n "'collation'" config/database.php`) compare sans tenir compte de la casse ni des accents,
PostgreSQL en tient compte, et du code s'y appuie
(`grep -n -i 'insensible' resources/js/components/carte/SavedSearches.tsx`) ; `upsert()` ignore
`$uniqueBy` sous MySQL, PostgreSQL exige un index unique sur ces colonnes (`CLAUDE.md`, § Données) ;
les `NULL` viennent en tête d'un tri croissant sous MySQL, en fin sous PostgreSQL. Un `whereRaw`
propre à MySQL écrit pendant la refonte rejoint le périmètre de la migration.

Sources, lues le 2026-11-03 :
- Laravel 12 traduit les clauses vectorielles (`whereVectorSimilarTo`, `orderByVectorDistance`,
  `selectVectorDistance`) pour PostgreSQL seulement : « Vector similarity clauses are currently only
  supported on PostgreSQL connections using the `pgvector` extension »
  (https://laravel.com/docs/12.x/queries). Constaté dans le code installé : seule la grammaire de
  requête PostgreSQL les traduit (`grep -rln -i vector vendor/laravel/framework/src/Illuminate/Database/Query`).
- Colonne `$table->vector(…)` et `Schema::ensureVectorExtensionExists()` ; index plein texte réglé
  par langue sur PostgreSQL (`->language(…)`) (https://laravel.com/docs/12.x/migrations).
- `laravel/ai` : embeddings par OpenAI, Gemini, Azure, Cohere, Mistral, Jina et VoyageAI, pas par
  Anthropic ; « Vector queries are currently only supported on PostgreSQL » ; un `->index()` sur la
  colonne crée un index HNSW en distance cosinus (https://laravel.com/docs/12.x/ai-sdk). Il demande
  Laravel 12.62 ou plus (https://github.com/laravel/ai/blob/0.x/composer.json).
- Anthropic : « Anthropic does not offer its own embedding model », recommande Voyage AI
  (`voyage-4-large`, `voyage-4`, `voyage-4-lite`, multilingues, 1024 dimensions par défaut)
  (https://platform.claude.com/docs/en/build-with-claude/embeddings).
- Prix Voyage : 0,12 $, 0,06 $ et 0,02 $ par million de tokens (large, standard, lite), 200 millions
  de tokens offerts (https://www.mongodb.com/docs/voyageai/management/billing/). À 4 caractères par
  token (supposé, non mesuré), les annonces font environ 58 millions de tokens : un premier calcul
  dans l'offre gratuite, ou 3,5 $ en `voyage-4`. Refuser l'usage des textes pour l'entraînement
  demande un moyen de paiement enregistré
  (https://www.mongodb.com/docs/atlas/tutorial/manage-organization-settings/).
- pgvector 0.8 : index HNSW et IVFFlat ; filtre appliqué après le parcours de l'index, compensé par
  les parcours itératifs (`hnsw.iterative_scan`) ; `vector` à `4*d+8` octets par ligne, `halfvec`
  à `2*d+8`, soit environ 1,4 Go ou 0,7 Go pour 343 000 vecteurs de 1024 dimensions, index non
  compris (calcul) ; image Docker `pgvector/pgvector` (https://github.com/pgvector/pgvector). Le
  Schema builder installé ne crée que `vector(d)` (`grep -n -A4 'function typeVector' vendor/laravel/framework/src/Illuminate/Database/Schema/Grammars/PostgresGrammar.php`) :
  `halfvec` demanderait du SQL brut, que la règle de `CLAUDE.md` écarte. La taille à retenir est
  1,4 Go.
- Plein texte français de PostgreSQL : configuration à `french_stem` et `unaccent`,
  `to_tsvector('fr','Hôtels de la Mer')` donne `'hotel':1 'mer':4`
  (https://www.postgresql.org/docs/current/unaccent.html). Le disque de prod (99 Go, dont 28 Go pour
  MySQL le 2026-08-18 : commentaire du service `db` de `docker-compose.prod.yml`) absorbe les vecteurs ;
  la mémoire du VPS n'est pas connue du dépôt et se mesure au ticket de migration.

Tri des fichiers à SQL écrit à la main
(`git grep -l -i -E 'DB::raw|selectRaw|whereRaw|orderByRaw|DB::statement|DB::select|insertOrIgnore|INSERT IGNORE|GROUP_CONCAT|JSON_EXTRACT|->upsert\(' -- app database/migrations`,
47 fichiers le 2026-11-03). Lignes : `wc -l` des fichiers ; appels : lignes rendues par
`git grep -c` du même motif.

| case | fichiers | lignes | appels |
|---|---|---|---|
| réécrit par la refonte | 23 | 6215 | 101 |
| éteint par la phase I | 12 | 7017 | 243 |
| gardé | 12 | 2057 | 47 |

- Réécrit par la refonte : le code qui alimente la base, réécrit domaine par domaine
  (`audit-base.md`, § Synthèse pour B1). Commandes `BackfillEffectifsFromBodacc`,
  `CalculateVendeurScores`, `ClassifyCessions`, `EnrichBodaccInpi`, `EnrichBodaccSirene`,
  `EnrichCompaniesInpi`, `FixBodaccNaf`, `ImportDatainfogreffeChiffresCles`, `ImportDecpContracts`,
  `ImportInpiComptes`, `ImportInpiFormalites`, `ImportSireneEtablissements`,
  `ImportSireneUnitesLegales`, `RebuildVendeurPotentiels`, `RecomputeOpportunityLevels`,
  `ReenrichCessionNaf`, `ResolveListingSirens`, `SyncVendeursToCompanies` ; services
  `Bodacc/BodaccScanner`, `BodaccScanService`, `MaNews/MaNewsWatcherService` ; critères vendeur
  `DissolutionAmiable`, `ListingDetected`. Incertains : `ClassifyCessions`, `ReenrichCessionNaf`,
  `ResolveListingSirens` et `MaNewsWatcherService` alimentent des sources dont la réécriture reste
  à trancher (`audit-base.md`, § Synthèse pour B1, « À trancher plus tard », #200).
- Éteint par la phase I : prévision, pas constat. Le code des écrans que la phase I doit
  remplacer : contrôleurs `Company/CompanyEnrichmentController`,
  `ModuleCessions/{CessionsDetail,Comparaison,Entreprises,Stats}Controller`,
  `ModuleVendeur/VendeurEnrichmentController` ; repositories `Analytics`, `Cessions`, `Company`,
  `MaNews`, `Sirene`, `Vendeur`. I4 (#204) n'éteint nommément que Dashboards, Analytics, module
  Cessions et Entreprises actives ; le sort des pages Vendeur se fixe en I0 (`BACKLOG.md`, § I0).
  Ces repositories servent aussi des commandes et des services
  (`git grep -n -E '(Analytics|Cessions|Company|MaNews|Sirene|Vendeur)Repository' -- app ':!app/Repository' ':!app/Http/Controllers'`),
  que la refonte réécrit ou que I4 éteint avec leurs écrans (commandes `Warm*`).
- Gardé : `PurgeEnrichmentLogsCommand` (`DATE_SUB`), `RecomputeNafFamillesCommand` (retirée en #576),
  `AdminStatusService`, `NafService` (`REGEXP` dans `toCanonical`), et 8 migrations
  (`2025_12_07_192058`, `2026_03_03_100005`, `2026_03_04_100001`, `2026_03_25_000000`,
  `2026_06_01_000002`, `2026_08_17_000001`, `2026_08_17_000002`, `2026_08_20_000001`). S'y ajoutent,
  hors du motif, 7 migrations qui lisent `information_schema.statistics` ou `.tables`
  (`git grep -l information_schema -- database/migrations` en rend 8, dont `2026_06_01_000002`,
  déjà comptée).

**Fichiers à migrer.** En plus de la case « gardé » :
- Docker : `docker-compose.yml`, `docker-compose.prod.yml` (service `db`, variables `DB_*` de `app`
  et de l'ancre `&worker-env`, phpMyAdmin), `docker/Dockerfile`, `docker/Dockerfile.prod`
  (extension `pdo_mysql`), `docker/php/cimeo.ini` (commentaire) ;
- déploiement et CI : `deploy.sh`, `.github/workflows/ci.yml` ;
- configuration : `config/database.php` (connexions `mysql` et `testing`), `.env.example`,
  `phpunit.xml` ;
- base de test : `DB/00-create-testing-database.sql`, `tests/TestCase.php` et sa garde,
  `tests/Unit/GardeBaseDeTestTest.php`, `tests/CLAUDE.md` § 1 ;
- tests qui lisent le schéma ou comparent du SQL : `tests/Support/SchemaEnum.php`,
  `tests/Feature/CompaniesSourceEnumTest.php`, `tests/Feature/NafSqlParityTest.php`,
  `tests/Feature/Scoring/NiveauSqlParityTest.php`, `tests/Feature/Scoring/ScorersGoldenTest.php`,
  `tests/Unit/Services/BodaccScanServiceTest.php` ;
- front : `resources/js/components/carte/SavedSearches.tsx` (comparaison de noms alignée sur la
  collation de MySQL) ;
- données et sauvegardes : copie des tables de prod (outil à choisir au ticket), dumps et
  restauration de `DEPLOY.md` ;
- docs : `CLAUDE.md`, `DEPLOY.md`, `README.md`, `AMELIORATIONS.md`, `BACKLOG.md`, `audit-base.md`,
  `database/audit/METHODE.md` (§ 11 lit `information_schema` et `INNODB_TABLES`).

Liste de départ :
`git grep -l -i mysql -- ':!app' ':!database/migrations' ':!database/audit' ':!resources' ':!DECISIONS.md'`
(23 fichiers le 2026-11-03), plus `deploy.sh`, `.env.example` et `phpunit.xml`, qui citent les
connexions sans le mot. Les requêtes `.sql` de `database/audit/` sont des preuves datées, lancées
sur MySQL : elles restent telles quelles.

**Alternatives écartées.**
- Garder MySQL 8.4 et ajouter un moteur à côté (Meilisearch ou Typesense par Laravel Scout,
  https://laravel.com/docs/12.x/scout) : aucune migration, mais deux systèmes à faire tourner et à
  synchroniser, les filtres de la liste recopiés dans l'index, et les clauses vectorielles de
  Laravel inutilisables. Typesense tient tout son index en mémoire
  (https://typesense.org/docs/guide/system-requirements.html). À revoir si la migration se révèle
  impossible sur le VPS.
- MySQL 9.x : le type `VECTOR` existe, mais « `DISTANCE()` is available only for users of MySQL
  HeatWave on OCI and MySQL AI; it is not included in MySQL Commercial or Community distributions »
  (https://dev.mysql.com/doc/refman/9.7/en/vector-functions.html), et la colonne ne peut pas être
  indexée (https://dev.mysql.com/doc/refman/9.5/en/vector.html). À revoir si l'édition Community
  reçoit la distance et un index.
- MariaDB 11.8 ou 12.3 : vecteurs et index HNSW, mais Laravel ne traduit pas ses fonctions
  (`VEC_DISTANCE_COSINE`), qu'il faudrait écrire en SQL brut propre à un moteur, contre la règle de
  `CLAUDE.md` ; l'index ne sert qu'avec `ORDER BY … LIMIT`, un filtre ajouté peut rendre moins de
  lignes que demandé (https://mariadb.com/docs/server/reference/sql-structure/vectors/vector-overview).
  À revoir si Laravel le prend en charge.
- Calculer les vecteurs sur le VPS (`bge-m3`, `multilingual-e5-large`, licence MIT,
  https://huggingface.co/BAAI/bge-m3) : aucune vitesse sur processeur publiée, et l'API externe est
  acceptée et presque gratuite à ce volume. À revoir si l'envoi des textes à un tiers est refusé.

**Conséquences.** La migration se planifie par `/kickster:plan-chapitre` après I4, en dev comme en
prod. Son périmètre se remesure alors : ce que rendent les commandes du tri et de la liste de
départ ci-dessus, relancées après I4, plus les fichiers à migrer ; elle est finie quand toute la
suite de tests passe sur PostgreSQL. Jusque-là, la CI ne teste que MySQL : la portabilité du code
neuf repose sur la règle de `CLAUDE.md` et sur la revue.

---

## ADR-010 · Règles de construction du code réécrit

Date : 2026-11-06 · Statut : ⏳ décidée, à appliquer dès le premier code de app/Domaines/

**Contexte.** L'audit de la base (`audit-base.md`, § Synthèse pour B1, « Constat d'ensemble ») attribue la plupart des 91 réparations à cinq défauts de construction répétés : (1) aucune donnée n'a de propriétaire, plusieurs sources écrivant les mêmes colonnes de `companies` sans règle de priorité ; (2) les réponses des services externes ne sont pas contrôlées, un refus étant lu comme une réponse vide ; (3) les tâches de nuit sont fragiles : lots sautés, fenêtre fixe qui perd les jours manqués, lignes jamais recalculées ; (4) une même règle est écrite plusieurs fois, différemment ; (5) code et tables morts, fichiers de 1800 à 2600 lignes. Les échecs, eux, restent silencieux. La voie choisie le 2026-11-02 réécrit domaine par domaine le code qui alimente la base, à côté de l'ancien : tests de ce que le domaine doit faire, nouveau code, comparaison avec l'ancien sur la prod, bascule, retrait de l'ancien. Cette décision fixe les règles que suit ce nouveau code. Le défaut (5) n'a pas de règle propre : la réécriture le règle d'elle-même, avec la règle « ni code mort » de `CLAUDE.md`.

**Décision.** Rangement : `app/Domaines/<Domaine>/` (espace de noms `App\Domaines\<Domaine>`), un
dossier par domaine : `Procedures`, `Identite`, `Dirigeants`, `Comptes`, `Effectifs`, `Scores` ; les
sources secondaires ont trois dossiers, `MarchesPublics`, `Presse` et `MisesEnVente` (ADR-017). `app/Domaines/Commun/` reçoit les pièces du
lot 3, dont `App\Domaines\Commun\AppelsExternes`. Dans un domaine : `Ecriture/` est le seul code qui
écrit ses colonnes ; `Regles/` porte ses règles métier ; `Taches/` ses commandes planifiées, dont
l'enregistrement auprès de Laravel (qui ne découvre que `app/Console/Commands`) est construit par la
pièce d'enchaînement du lot 3. Le code réécrit lit et écrit par les modèles existants
(`app/Models/`) et par `App\Support` ; il n'appelle pas l'ancien code (`App\Services`,
`App\Repository`, `App\DTO`, `App\Console\Commands`, `App\Http\Controllers`, `App\Jobs`,
`App\Listeners`). Les connecteurs existants des services externes (`App\Http\Integrations`) ne
servent qu'à `App\Domaines\Commun\AppelsExternes`, qui peut s'appuyer sur eux (règle 2). Tests :
`tests/Feature/Domaines/<Domaine>/` et `tests/Unit/Architecture/`. Vérifié par
`tests/Unit/Architecture/ReglesConstructionTest.php` (tests `rangement · aucun appel à l'ancien code`
et `rangement · fonctions interdites`).

Exceptions à l'ancien code : une liste nommée ici, aujourd'hui `App\Services\NafService` seul :
`CLAUDE.md` impose `NafService::toCanonical()` et `NafService::resolveFamilles()`, règles déjà
uniques, que réécrire doublerait. Une exception s'ajoute à la liste avant d'entrer dans le code, et
sort quand un domaine reprend la règle. `VendeurScorer::score()`, `CessionsRepository::scanYears()`
et `CompanyRepository::getPlatformPresence()` servent les écrans et les scores, que reprennent le
lot 8 et la phase I : pas d'exception pour eux.

**Règle 1 · Une colonne, un propriétaire.** Un seul domaine écrit une colonne, par son `Ecriture/` ;
une seule source par colonne ; une source de complément, au plus, peut remplir une valeur vide,
jamais en remplacer une, et n'existe que si le tableau des propriétaires la nomme ; chaque valeur
garde sa source et sa date.\
Vérification : test d'architecture `tests/Unit/Architecture/ReglesConstructionTest.php` (test
`règle 1 · propriétaire des colonnes`) ; relecture : toute colonne écrite figure au tableau des
propriétaires.\
Empêche : R3, R21, R22, R37, R38.\
Outillée par : source et date de chaque valeur ; rattachement d'une donnée à la bonne entreprise
(ADR-011).

**Règle 2 · Réponse externe vérifiée.** Seul `App\Domaines\Commun\AppelsExternes` appelle un service
externe ; rien ne s'écrit avant que la réponse soit réussie (statut) et de la forme attendue (champ
clé présent) ; une réponse refusée ou mal formée est un échec (règle 5), jamais une valeur vide.\
Vérification : tests d'architecture `tests/Unit/Architecture/ReglesConstructionTest.php` (tests
`règle 2 · appels externes par AppelsExternes seul` et `règle 2 · aucun appel réseau direct`) ; test
du domaine : une erreur ne change aucune ligne.\
Empêche : R1, R86, R92.\
Outillée par : appels externes, limites partagées et relances bornées (ADR-011).

**Règle 3 · Historique gardé.** Par défaut, aucune colonne n'a d'historique ; le domaine coche dans
le tableau les seules colonnes utiles à la prédiction de vente (par exemple dirigeants, effectifs ;
les comptes sont déjà rangés par exercice). Une colonne cochée a sa table d'historique, propre au
domaine : une ligne par valeur, avec sa date de début, sa date de fin (vide pour la valeur en cours)
et sa source ; une valeur qui change ferme l'ancienne ligne au lieu de l'écraser.\
Vérification : relecture : toute colonne à `oui` a sa table ; test du domaine : une valeur changée
garde l'ancienne, datée.\
Empêche : R34.\
Outillée par : source et date de chaque valeur (ADR-011).

**Règle 4 · Tâche qui reprend.** Toute tâche planifiée enregistre en base où elle en est (dernière
clé traitée ou dernier jour couvert) et repart de là ; une fenêtre de dates part du lendemain du
dernier jour couvert, jamais de « N derniers jours » ; relancée depuis le début, elle donne le même résultat sans
double écriture ; lots parcourus par clé (`Tache::parcourirParCle()`, ou `chunkById` sur un `select` étroit), jamais par décalage. Exemple :
`joursACouvrir()` et `jourCouvert()` de `app/Domaines/Commun/Taches/Tache.php`.\
Vérification : relecture ; test du domaine : une tâche interrompue reprend sans perte ni double
écriture.\
Empêche : R8, R41, R90, #196.\
Outillée par : enchaînement des tâches de nuit par dépendance (ADR-011).

**Règle 5 · Échec visible.** Un échec (exception, réponse externe refusée ou mal formée, ligne
rejetée) est compté et enregistré ; une tâche qui finit avec des échecs sort en erreur, donc
`cron_runs` la marque en échec (`app/Listeners/RecordCronRun.php`, d'après le code de sortie) et le
récapitulatif quotidien ntfy (`monitor:cron-digest`) la signale ; aucun `catch` vide, aucun `@` qui
masque une erreur.\
Vérification : test d'architecture `tests/Unit/Architecture/ReglesConstructionTest.php` (test
`règle 5 · aucun échec masqué`) ; test du domaine : un échec rend un code de sortie non nul.\
Empêche : R17, R77.\
Outillée par : surveillance (ADR-011).

**Règle 6 · Une règle métier, un endroit.** Une règle métier vit dans le `Regles/` de son domaine ou
dans `App\Support` ; si elle s'écrit aussi en SQL, un test de parité compare les deux, comme
`tests/Feature/NafSqlParityTest.php` et `tests/Feature/Scoring/NiveauSqlParityTest.php`.\
Vérification : relecture ; test de parité.\
Empêche : R16, R46, R53, R73.\
Outillée par : aucune.

### Propriétaires des colonnes

Chaque lot de domaine y ajoute ses lignes avant d'écrire le code qui les remplit (colonne en
`table.colonne` ; complément `aucun` ou la source qui remplit une valeur vide ; historique `oui` ou
`non`).

| Colonne | Domaine propriétaire | Source | Complément | Historique |
|---|---|---|---|---|
| `companies.is_target` | procédures | BODACC | aucun | non |
| `companies.procedure_etat` | procédures | BODACC | aucun | non |
| `companies.procedure_type` | procédures | BODACC | aucun | non |
| `companies.procedure_date` | procédures | BODACC | aucun | non |
| `companies.procedure_maintien_jusqu_au` | procédures | BODACC (complément du jugement) | aucun | non |
| `companies.procedure_offres_avant_le` | procédures | BODACC (complément du jugement) | aucun | non |
| `companies.health_status` | scores (depuis le lot 8 ; les procédures l'écrivent jusque-là) | calcul (`procedure_etat`, `procedure_type` et comptes, ADR-016) | aucun | non |
| `companies.procedure_source` | procédures | groupe `procedure` | aucun | non |
| `companies.procedure_maj_le` | procédures | groupe `procedure` | aucun | non |
| `bodacc_announcements.company_id` | procédures | rattachement par SIREN | aucun | non |
| `bodacc_announcements.siren` | procédures | BODACC | aucun | non |
| `bodacc_announcements.external_id` | procédures | BODACC | aucun | non |
| `bodacc_announcements.title` | procédures | BODACC | aucun | non |
| `bodacc_announcements.announcement_type` | procédures | BODACC | aucun | non |
| `bodacc_announcements.journal` | procédures | BODACC | aucun | non |
| `bodacc_announcements.is_collective_procedure` | procédures | BODACC | aucun | non |
| `bodacc_announcements.category` | procédures | BODACC | aucun | non |
| `bodacc_announcements.content` | procédures | BODACC | aucun | non |
| `bodacc_announcements.date` | procédures | BODACC | aucun | non |
| `bodacc_announcements.annonce_id` | procédures | BODACC | aucun | non |
| `bodacc_announcements.numero_annonce` | procédures | BODACC | aucun | non |
| `bodacc_announcements.famille_avis` | procédures | BODACC | aucun | non |
| `bodacc_announcements.nature_jugement` | procédures | BODACC | aucun | non |
| `bodacc_announcements.date_jugement` | procédures | BODACC | aucun | non |
| `bodacc_announcements.tribunal` | procédures | BODACC | aucun | non |
| `bodacc_announcements.complement_jugement` | procédures | BODACC | aucun | non |
| `bodacc_scan.siren` | procédures | BODACC | aucun | non |
| `bodacc_scan.annonce_id` | procédures | BODACC | aucun | non |
| `bodacc_scan.raison_sociale` | procédures | BODACC | aucun | non |
| `bodacc_scan.type_annonce` | procédures | BODACC | aucun | non |
| `bodacc_scan.sous_type` | procédures | BODACC | aucun | non |
| `bodacc_scan.date_publication` | procédures | BODACC | aucun | non |
| `bodacc_scan.numero_annonce` | procédures | BODACC | aucun | non |
| `bodacc_scan.tribunal` | procédures | BODACC | aucun | non |
| `bodacc_scan.adresse_siege` | procédures | BODACC | aucun | non |
| `bodacc_scan.code_postal` | procédures | BODACC | aucun | non |
| `bodacc_scan.prix_cession` | procédures | BODACC | aucun | non |
| `bodacc_scan.siren_acheteur` | procédures | BODACC | aucun | non |
| `bodacc_scan.nom_acheteur` | procédures | BODACC | aucun | non |
| `bodacc_scan.categorie_vente` | procédures | BODACC | aucun | non |
| `bodacc_scan.scan_year` | procédures | BODACC | aucun | non |
| `bodacc_scan.source` | procédures | BODACC | aucun | non |
| `bodacc_scan.bodacc_raw` | procédures | BODACC | aucun | non |
| `procedure_timeline.company_id` | procédures | BODACC | aucun | non |
| `procedure_timeline.event_type` | procédures | BODACC | aucun | non |
| `procedure_timeline.event_date` | procédures | BODACC | aucun | non |
| `procedure_timeline.details` | procédures | BODACC | aucun | non |
| `procedure_timeline.source` | procédures | BODACC | aucun | non |
| `procedure_timeline.bodacc_announcement_id` | procédures | BODACC | aucun | non |
| `difficulty_reasons.company_id` | procédures | BODACC | aucun | non |
| `difficulty_reasons.reason` | procédures | BODACC | aucun | non |
| `difficulty_reasons.confidence` | procédures | BODACC | aucun | non |
| `difficulty_reasons.source_type` | procédures | BODACC | aucun | non |
| `difficulty_reasons.source_excerpt` | procédures | BODACC | aucun | non |
| `difficulty_reasons.detected_date` | procédures | BODACC | aucun | non |
| `contacts_judiciaires.company_id` | procédures | BODACC | aucun | non |
| `contacts_judiciaires.role` | procédures | BODACC | aucun | non |
| `contacts_judiciaires.nom` | procédures | BODACC | aucun | non |
| `contacts_judiciaires.designation` | procédures | BODACC | aucun | non |
| `contacts_judiciaires.date` | procédures | BODACC | aucun | non |
| `contacts_judiciaires.bodacc_announcement_id` | procédures | BODACC | aucun | non |
| `offres_reprise.adresse` | procédures | Actify (plan de site) | aucun | non |
| `offres_reprise.reference` | procédures | Actify (fiche) | aucun | non |
| `offres_reprise.titre` | procédures | Actify (fiche) | aucun | non |
| `offres_reprise.statut` | procédures | Actify (fiche) | aucun | non |
| `offres_reprise.publiee_le` | procédures | Actify (fiche) | aucun | non |
| `offres_reprise.offres_avant_le` | procédures | Actify (fiche) | aucun | non |
| `offres_reprise.chiffre_affaires` | procédures | Actify (fiche) | aucun | non |
| `offres_reprise.effectif` | procédures | Actify (fiche) | aucun | non |
| `offres_reprise.code_postal` | procédures | Actify (fiche) | aucun | non |
| `offres_reprise.commune` | procédures | Actify (fiche) | aucun | non |
| `offres_reprise.siren` | procédures | rattachement par le nom (`RattachementOffre`) | aucun | non |
| `offres_reprise.rattachement` | procédures | rattachement par le nom (`RattachementOffre`) | aucun | non |
| `offres_reprise.modifiee_le` | procédures | Actify (plan de site) | aucun | non |
| `offres_reprise.lue_le` | procédures | calcul (date de la lecture) | aucun | non |
| `companies.siren` | identité | SIRENE | aucun | non |
| `companies.name` | identité | groupe `identite` | aucun | non |
| `companies.legal_form` | identité | groupe `identite` | aucun | non |
| `companies.category` | identité | groupe `identite` | aucun | non |
| `companies.creation_date` | identité | groupe `identite` | aucun | non |
| `companies.naf_code` | identité | groupe `identite` | aucun | non |
| `companies.naf_nomenclature` | identité | groupe `identite` | aucun | non |
| `companies.ape_label` | identité | groupe `identite` | aucun | non |
| `companies.status` | identité | groupe `identite` | aucun | non |
| `companies.fermee_le` | identité | groupe `identite` | aucun | non |
| `companies.diffusion` | identité | groupe `identite` | aucun | non |
| `companies.address` | identité | groupe `identite` | aucun | non |
| `companies.postal_code` | identité | groupe `identite` | aucun | non |
| `companies.city` | identité | groupe `identite` | aucun | non |
| `companies.code_commune` | identité | groupe `identite` | aucun | non |
| `companies.departement` | identité | groupe `identite` | aucun | non |
| `companies.identite_source` | identité | groupe `identite` | aucun | non |
| `companies.identite_maj_le` | identité | groupe `identite` | aucun | non |
| `companies.activity` | identité | aucune (vidée au premier chargement) | aucun | non |
| `companies.source` | identité | création et portes d'ajout et de retrait | aucun | non |
| `companies.deleted_at` | identité | portes d'ajout et de retrait, purge | aucun | non |
| `companies.latitude` | identité | groupe `geocodage` | aucun | non |
| `companies.longitude` | identité | groupe `geocodage` | aucun | non |
| `companies.geocodage_source` | identité | groupe `geocodage` | aucun | non |
| `companies.geocodage_maj_le` | identité | groupe `geocodage` | aucun | non |
| `companies.geocodage_echec_le` | identité | BAN | aucun | non |
| `companies.geocodage_adresse` | identité | BAN ; vidée par l'écriture d'identité quand l'adresse change | aucun | non |
| `bodacc_scan.code_naf` | identité | SIRENE | aucun | non |
| `bodacc_scan.tranche_effectif` | identité | SIRENE | aucun | non |
| `bodacc_scan.forme_juridique` | identité | SIRENE | aucun | non |
| `bodacc_scan.date_creation_entreprise` | identité | SIRENE | aucun | non |
| `bodacc_scan.enriched_at` | identité | SIRENE | aucun | non |
| `sirene_entreprises.siren` | identité | SIRENE | aucun | non |
| `sirene_entreprises.raison_sociale` | identité | SIRENE | aucun | non |
| `sirene_entreprises.sigle` | identité | SIRENE | aucun | non |
| `sirene_entreprises.categorie_juridique` | identité | SIRENE | aucun | non |
| `sirene_entreprises.forme_juridique` | identité | SIRENE | aucun | non |
| `sirene_entreprises.code_naf` | identité | SIRENE | aucun | non |
| `sirene_entreprises.code_naf_25` | identité | SIRENE | aucun | non |
| `sirene_entreprises.famille` | identité | SIRENE | aucun | non |
| `sirene_entreprises.date_creation` | identité | SIRENE | aucun | non |
| `sirene_entreprises.tranche_effectif` | identité | SIRENE | aucun | non |
| `sirene_entreprises.effectif_approx` | identité | SIRENE | aucun | non |
| `sirene_entreprises.annee_effectif` | identité | SIRENE | aucun | non |
| `sirene_entreprises.categorie_entreprise` | identité | SIRENE | aucun | non |
| `sirene_entreprises.est_employeur` | identité | SIRENE | aucun | non |
| `sirene_entreprises.economie_sociale` | identité | SIRENE | aucun | non |
| `sirene_entreprises.societe_mission` | identité | SIRENE | aucun | non |
| `sirene_entreprises.nic_siege` | identité | SIRENE | aucun | non |
| `sirene_entreprises.date_derniere_maj` | identité | SIRENE | aucun | non |
| `sirene_entreprises.siret` | identité | SIRENE | aucun | non |
| `sirene_entreprises.adresse` | identité | SIRENE | aucun | non |
| `sirene_entreprises.code_postal` | identité | SIRENE | aucun | non |
| `sirene_entreprises.ville` | identité | SIRENE | aucun | non |
| `sirene_entreprises.code_commune` | identité | SIRENE | aucun | non |
| `sirene_entreprises.departement` | identité | SIRENE | aucun | non |
| `sirene_entreprises.enseigne` | identité | SIRENE | aucun | non |
| `sirene_entreprises.imported_at` | identité | SIRENE | aucun | non |
| `sirene_unites_stage.siren` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.raison_sociale` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.sigle` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.categorie_juridique` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.forme_juridique` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.code_naf` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.code_naf_25` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.famille` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.date_creation` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.tranche_effectif` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.effectif_approx` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.annee_effectif` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.categorie_entreprise` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.est_employeur` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.economie_sociale` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.societe_mission` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.nic_siege` | identité | SIRENE (transit) | aucun | non |
| `sirene_unites_stage.date_derniere_maj` | identité | SIRENE (transit) | aucun | non |
| `sirene_sieges.siren` | identité | SIRENE (transit) | aucun | non |
| `sirene_sieges.siret` | identité | SIRENE (transit) | aucun | non |
| `sirene_sieges.adresse` | identité | SIRENE (transit) | aucun | non |
| `sirene_sieges.code_postal` | identité | SIRENE (transit) | aucun | non |
| `sirene_sieges.ville` | identité | SIRENE (transit) | aucun | non |
| `sirene_sieges.code_commune` | identité | SIRENE (transit) | aucun | non |
| `sirene_sieges.departement` | identité | SIRENE (transit) | aucun | non |
| `sirene_sieges.enseigne` | identité | SIRENE (transit) | aucun | non |
| `sirene_sieges.employeur` | identité | SIRENE (transit) | aucun | non |
| `sirene_entreprises_chargement` (les colonnes de `sirene_entreprises`) | identité | SIRENE (table jumelle, échangée avec le stock) | aucun | non |
| `rattachements_en_attente.identite_essai_le` | identité | appel INSEE | aucun | non |
| `company_officers.siren` | dirigeants | groupe `dirigeants` (RNE) | Recherche d'entreprises, SIREN sans mandat `rne` | oui (la table est l'historique) |
| `company_officers.company_id` | dirigeants | rattachement par SIREN | aucun | oui (la table est l'historique) |
| `company_officers.name` | dirigeants | groupe `dirigeants` (RNE) | Recherche d'entreprises, SIREN sans mandat `rne` | oui (la table est l'historique) |
| `company_officers.role_code` | dirigeants | groupe `dirigeants` (RNE) | Recherche d'entreprises, SIREN sans mandat `rne` | oui (la table est l'historique) |
| `company_officers.role` | dirigeants | groupe `dirigeants` (table des fonctions de l'ADR-015) | Recherche d'entreprises, SIREN sans mandat `rne` | oui (la table est l'historique) |
| `company_officers.role_type` | dirigeants | groupe `dirigeants` (table des fonctions de l'ADR-015) | Recherche d'entreprises, SIREN sans mandat `rne` | oui (la table est l'historique) |
| `company_officers.type` | dirigeants | groupe `dirigeants` (RNE) | Recherche d'entreprises, SIREN sans mandat `rne` | oui (la table est l'historique) |
| `company_officers.appointment_date` | dirigeants | groupe `dirigeants` (RNE) | aucun | oui (la table est l'historique) |
| `company_officers.removal_date` | dirigeants | groupe `dirigeants` (mandat absent d'une fiche relue) | aucun | oui (la table est l'historique) |
| `company_officers.is_active` | dirigeants | groupe `dirigeants` (mandat absent d'une fiche relue) | Recherche d'entreprises, SIREN sans mandat `rne` | oui (la table est l'historique) |
| `company_officers.birth_date` | dirigeants | groupe `dirigeants` (RNE) | Recherche d'entreprises, SIREN sans mandat `rne` | oui (la table est l'historique) |
| `company_officers.personne_cle` | dirigeants | groupe `dirigeants` (RNE) | Recherche d'entreprises, SIREN sans mandat `rne` | oui (la table est l'historique) |
| `company_officers.dirigeants_source` | dirigeants | groupe `dirigeants` | Recherche d'entreprises, SIREN sans mandat `rne` | oui (la table est l'historique) |
| `company_officers.dirigeants_maj_le` | dirigeants | groupe `dirigeants` | Recherche d'entreprises, SIREN sans mandat `rne` | oui (la table est l'historique) |
| `company_officers.source` | dirigeants | groupe `dirigeants` (même valeur que `dirigeants_source`) | Recherche d'entreprises, SIREN sans mandat `rne` | oui (la table est l'historique) |
| `rne_entreprises.siren` | dirigeants | RNE | aucun | non |
| `rne_entreprises.company_id` | dirigeants | rattachement par SIREN | aucun | non |
| `rne_entreprises.capital` | dirigeants | groupe `rne` | aucun | non |
| `rne_entreprises.devise_capital` | dirigeants | groupe `rne` | aucun | non |
| `rne_entreprises.opposition_prospection` | dirigeants | groupe `rne` | aucun | non |
| `rne_entreprises.rne_source` | dirigeants | groupe `rne` | aucun | non |
| `rne_entreprises.rne_maj_le` | dirigeants | groupe `rne` | aucun | non |
| `rne_entreprises.rne_introuvable_le` | dirigeants | appel RNE | aucun | non |
| `rne_entreprises.annuaire_essai_le` | dirigeants | appel Recherche d'entreprises | aucun | non |
| `companies.capital` | dirigeants | groupe `rne` | aucun | non |
| `companies.rne_source` | dirigeants | groupe `rne` | aucun | non |
| `companies.rne_maj_le` | dirigeants | groupe `rne` | aucun | non |
| `bodacc_scan.nom_dirigeant` | dirigeants | RNE (dirigeant principal) | aucun | non |
| `bodacc_scan.fonction_dirigeant` | dirigeants | RNE (dirigeant principal) | aucun | non |
| `bodacc_scan.date_naissance_dirigeant` | dirigeants | RNE (dirigeant principal) | aucun | non |
| `bodacc_scan.capital_social` | dirigeants | RNE | aucun | non |
| `bodacc_scan.inpi_enriched_at` | dirigeants | RNE | aucun | non |
| `financial_data.siren` | comptes | ratios BCE / INPI, stock des comptes de l'INPI | `pdf` (exercice connu du seul PDF) | non |
| `financial_data.company_id` | comptes | rattachement par SIREN | aucun | non |
| `financial_data.fiscal_year_end` | comptes | ratios BCE / INPI, stock des comptes de l'INPI | `pdf` (exercice connu du seul PDF) | non |
| `financial_data.fiscal_year` | comptes | année de `fiscal_year_end` | aucun | non |
| `financial_data.revenue` | comptes | groupe `compte_resultat` (ratios BCE / INPI) | `pdf` | non |
| `financial_data.profit` | comptes | groupe `compte_resultat` (ratios BCE / INPI) | `pdf` | non |
| `financial_data.ebitda` | comptes | groupe `compte_resultat` (ratios BCE / INPI) | aucun | non |
| `financial_data.total_assets` | comptes | groupe `bilan` (stock des comptes de l'INPI) | `pdf` | non |
| `financial_data.equity` | comptes | groupe `bilan` (stock des comptes de l'INPI) | `pdf` | non |
| `financial_data.compte_resultat_source` | comptes | groupe `compte_resultat` | aucun | non |
| `financial_data.compte_resultat_maj_le` | comptes | groupe `compte_resultat` | aucun | non |
| `financial_data.bilan_source` | comptes | groupe `bilan` | aucun | non |
| `financial_data.bilan_maj_le` | comptes | groupe `bilan` | aucun | non |
| `financial_data.revenue_source` | comptes | complément `pdf` | aucun | non |
| `financial_data.revenue_maj_le` | comptes | complément `pdf` | aucun | non |
| `financial_data.profit_source` | comptes | complément `pdf` | aucun | non |
| `financial_data.profit_maj_le` | comptes | complément `pdf` | aucun | non |
| `financial_data.total_assets_source` | comptes | complément `pdf` | aucun | non |
| `financial_data.total_assets_maj_le` | comptes | complément `pdf` | aucun | non |
| `financial_data.equity_source` | comptes | complément `pdf` | aucun | non |
| `financial_data.equity_maj_le` | comptes | complément `pdf` | aucun | non |
| `financial_data.source` | comptes | source du groupe `compte_resultat`, sinon `bilan`, sinon `pdf` | aucun | non |
| `depots_comptes.annonce_id` | comptes | BODACC (famille `dpc`) | aucun | non |
| `depots_comptes.siren` | comptes | BODACC (famille `dpc`) | aucun | non |
| `depots_comptes.company_id` | comptes | rattachement par SIREN | aucun | non |
| `depots_comptes.date_cloture` | comptes | BODACC (famille `dpc`) | aucun | non |
| `depots_comptes.type_depot` | comptes | BODACC (famille `dpc`) | aucun | non |
| `depots_comptes.confidentialite` | comptes | BODACC (famille `dpc`) | aucun | non |
| `depots_comptes.date_parution` | comptes | BODACC (famille `dpc`) | aucun | non |
| `comptes_pdf.siren` | comptes | RNE (liste des bilans) | aucun | non |
| `comptes_pdf.company_id` | comptes | rattachement par SIREN | aucun | non |
| `comptes_pdf.bilan_id` | comptes | RNE (liste des bilans) | aucun | non |
| `comptes_pdf.date_cloture` | comptes | RNE (liste des bilans) | aucun | non |
| `comptes_pdf.etat` | comptes | téléchargement et lecture des PDF | aucun | non |
| `companies.tranche_effectif` | effectifs | groupe `effectifs` (SIRENE) | aucun | oui (`historique_tranches_effectif`) |
| `companies.annee_effectif` | effectifs | groupe `effectifs` (SIRENE) | aucun | oui (`historique_tranches_effectif`) |
| `companies.effectifs` | effectifs | groupe `effectifs` (`TrancheEffectif::approxHeadcount()` de la tranche) | aucun | non |
| `companies.effectifs_source` | effectifs | groupe `effectifs` | aucun | non |
| `companies.effectifs_maj_le` | effectifs | groupe `effectifs` | aucun | non |
| `historique_tranches_effectif.siren` | effectifs | SIRENE | aucun | oui (la table est l'historique) |
| `historique_tranches_effectif.tranche_effectif` | effectifs | SIRENE | aucun | oui (la table est l'historique) |
| `historique_tranches_effectif.annee_effectif` | effectifs | SIRENE | aucun | oui (la table est l'historique) |
| `historique_tranches_effectif.source` | effectifs | SIRENE | aucun | oui (la table est l'historique) |
| `historique_tranches_effectif.debut_le` | effectifs | SIRENE (date du fichier) | aucun | oui (la table est l'historique) |
| `historique_tranches_effectif.fin_le` | effectifs | SIRENE (date du fichier qui apporte une autre valeur) | aucun | oui (la table est l'historique) |
| `companies.scores_source` | scores | calcul (groupe `scores`, ADR-016) | aucun | non |
| `companies.scores_maj_le` | scores | calcul (groupe `scores`, ADR-016) | aucun | non |
| `ventes.siren` | scores | calcul | aucun | non |
| `ventes.preuve` | scores | calcul | aucun | non |
| `ventes.vendue_le` | scores | calcul | aucun | non |
| `ventes.reference` | scores | calcul | aucun | non |
| `opportunity_scores.company_id` | scores | calcul | aucun | non |
| `opportunity_scores.score` | scores | calcul | aucun | non |
| `opportunity_scores.level` | scores | calcul | aucun | non |
| `opportunity_scores.confidence` | scores | calcul | aucun | non |
| `opportunity_scores.criteria_details` | scores | calcul | aucun | non |
| `opportunity_scores.recommendation` | scores | calcul | aucun | non |
| `opportunity_scores.calculated_at` | scores | calcul | aucun | non |
| `opportunity_scores.empreinte` | scores | calcul | aucun | non |
| `vendeur_scores.siren` | scores | calcul | aucun | non |
| `vendeur_scores.score` | scores | calcul | aucun | non |
| `vendeur_scores.level` | scores | calcul | aucun | non |
| `vendeur_scores.confidence` | scores | calcul | aucun | non |
| `vendeur_scores.details` | scores | calcul | aucun | non |
| `vendeur_scores.recommendation` | scores | calcul | aucun | non |
| `vendeur_scores.calculated_at` | scores | calcul | aucun | non |
| `vendeur_scores.empreinte` | scores | calcul | aucun | non |
| `company_valuations.siren` | scores | calcul | aucun | non |
| `company_valuations.company_id` | scores | calcul (entreprise de ce SIREN dans `companies`, vide sinon) | aucun | non |
| `company_valuations.valuation_min` | scores | calcul | aucun | non |
| `company_valuations.valuation_median` | scores | calcul | aucun | non |
| `company_valuations.valuation_max` | scores | calcul | aucun | non |
| `company_valuations.confidence` | scores | calcul | aucun | non |
| `company_valuations.methods_used` | scores | calcul | aucun | non |
| `company_valuations.explanation` | scores | calcul | aucun | non |
| `company_valuations.details` | scores | calcul | aucun | non |
| `company_valuations.calculated_at` | scores | calcul | aucun | non |
| `company_valuations.empreinte` | scores | calcul | aucun | non |
| `company_valuations.base` | scores | calcul | aucun | non |
| `vendeur_potentiels.siren` | scores | calcul | aucun | non |
| `vendeur_potentiels.raison_sociale` | scores | calcul | aucun | non |
| `vendeur_potentiels.code_naf` | scores | calcul | aucun | non |
| `vendeur_potentiels.famille` | scores | calcul | aucun | non |
| `vendeur_potentiels.code_postal` | scores | calcul | aucun | non |
| `vendeur_potentiels.ville` | scores | calcul | aucun | non |
| `vendeur_potentiels.departement_carte` | scores | calcul | aucun | non |
| `vendeur_potentiels.date_naissance_dirigeant` | scores | calcul | aucun | non |
| `vendeur_potentiels.age_dirigeant` | scores | calcul | aucun | non |
| `vendeur_potentiels.nom_dirigeant` | scores | calcul | aucun | non |
| `vendeur_potentiels.fonction_dirigeant` | scores | calcul | aucun | non |
| `vendeur_potentiels.nb_signaux` | scores | calcul | aucun | non |
| `vendeur_potentiels.dernier_signal` | scores | calcul | aucun | non |
| `vendeur_potentiels.types_signaux` | scores | calcul | aucun | non |
| `vendeur_potentiels.signal_direction` | scores | calcul | aucun | non |
| `vendeur_potentiels.signal_capital` | scores | calcul | aucun | non |
| `vendeur_potentiels.signal_siege` | scores | calcul | aucun | non |
| `vendeur_potentiels.en_dissolution` | scores | calcul | aucun | non |
| `vendeur_potentiels.company_id` | scores | calcul | aucun | non |
| `vendeur_potentiels.health_status` | scores | calcul | aucun | non |
| `vendeur_potentiels.effectifs` | scores | calcul | aucun | non |
| `vendeur_potentiels.opportunity_score` | scores | calcul | aucun | non |
| `vendeur_potentiels.opportunity_level` | scores | calcul | aucun | non |
| `vendeur_potentiels.vendeur_score` | scores | calcul | aucun | non |
| `vendeur_potentiels.vendeur_level` | scores | calcul | aucun | non |
| `vendeur_potentiels.vendeur_confidence` | scores | calcul | aucun | non |
| `vendeur_potentiels.valuation_median` | scores | calcul | aucun | non |
| `vendeur_potentiels.has_active_listing` | scores | calcul | aucun | non |
| `vendeur_potentiels.has_official_listing` | scores | calcul | aucun | non |
| `vendeur_potentiels.is_patrimonial` | scores | calcul | aucun | non |
| `vendeur_potentiels.rebuilt_at` | scores | calcul | aucun | non |
| `vendeur_potentiels.fragile` | scores | calcul | aucun | non |
| `vendeur_potentiels.a_vendu_le` | scores | calcul | aucun | non |
| `vendeur_potentiels.base_valorisation` | scores | calcul | aucun | non |
| `vendeur_potentiels.empreinte` | scores | calcul | aucun | non |
| `public_contracts.siren` | marchés publics | DECP (data.gouv.fr) | aucun | non |
| `public_contracts.uid` | marchés publics | DECP (data.gouv.fr) | aucun | non |
| `public_contracts.montant` | marchés publics | DECP (data.gouv.fr) | aucun | non |
| `public_contracts.duree_mois` | marchés publics | DECP (data.gouv.fr) | aucun | non |
| `public_contracts.date_notification` | marchés publics | DECP (data.gouv.fr) | aucun | non |
| `public_contracts.date_fin_estimee` | marchés publics | DECP (data.gouv.fr) | aucun | non |
| `public_contracts.objet` | marchés publics | DECP (data.gouv.fr) | aucun | non |
| `public_contracts.acheteur_siret` | marchés publics | DECP (data.gouv.fr) | aucun | non |
| `public_contracts.modification_id` | marchés publics | DECP (data.gouv.fr) | aucun | non |
| `public_contracts_chargement` (les colonnes de `public_contracts`) | marchés publics | DECP (table jumelle, échangée avec la table) | aucun | non |
| `ma_news.source` | presse | flux RSS | aucun | non |
| `ma_news.external_id` | presse | flux RSS | aucun | non |
| `ma_news.url` | presse | flux RSS | aucun | non |
| `ma_news.titre` | presse | flux RSS | aucun | non |
| `ma_news.resume` | presse | flux RSS | aucun | non |
| `ma_news.date_publication` | presse | flux RSS | aucun | non |
| `ma_news.fetched_at` | presse | flux RSS | aucun | non |
| `ma_news.is_relevant` | presse | analyse Claude | aucun | non |
| `ma_news.type_operation` | presse | analyse Claude | aucun | non |
| `ma_news.montant_euros` | presse | analyse Claude | aucun | non |
| `ma_news.acheteur` | presse | analyse Claude | aucun | non |
| `ma_news.cible` | presse | analyse Claude | aucun | non |
| `ma_news.ville` | presse | analyse Claude | aucun | non |
| `ma_news.secteur` | presse | analyse Claude | aucun | non |
| `ma_news.is_pme` | presse | analyse Claude | aucun | non |
| `ma_news.pays_acheteur` | presse | analyse Claude | aucun | non |
| `ma_news.entreprises_raw` | presse | analyse Claude | aucun | non |
| `ma_news.claude_processed` | presse | analyse Claude | aucun | non |
| `ma_news.siren` | presse | rattachement par le nom | aucun | non |
| `ma_news.siren_confidence` | presse | rattachement par le nom | aucun | non |
| `ma_news.siren_resolved_at` | presse | rattachement par le nom | aucun | non |
| `ma_news.analyse_essais` | presse | analyse Claude | aucun | non |
| `ma_news.lot_claude` | presse | analyse Claude | aucun | non |
| `ma_news.siren_essai_le` | presse | rattachement par le nom | aucun | non |
| `listings.source` | mises en vente | site d'annonces | aucun | non |
| `listings.external_id` | mises en vente | site d'annonces | aucun | non |
| `listings.url` | mises en vente | site d'annonces | aucun | non |
| `listings.titre` | mises en vente | site d'annonces | aucun | non |
| `listings.secteur_raw` | mises en vente | site d'annonces | aucun | non |
| `listings.commune` | mises en vente | site d'annonces | aucun | non |
| `listings.departement` | mises en vente | site d'annonces | aucun | non |
| `listings.region` | mises en vente | site d'annonces | aucun | non |
| `listings.ca_min` | mises en vente | site d'annonces | aucun | non |
| `listings.ca_max` | mises en vente | site d'annonces | aucun | non |
| `listings.prix_demande` | mises en vente | site d'annonces | aucun | non |
| `listings.motif_cession` | mises en vente | site d'annonces | aucun | non |
| `listings.date_publication` | mises en vente | site d'annonces | aucun | non |
| `listings.is_active` | mises en vente | site d'annonces | aucun | non |
| `listings.scraped_at` | mises en vente | site d'annonces | aucun | non |
| `listings.siren` | mises en vente | contrôle des annonces : vide, les annonces relevées étant anonymes | aucun | non |
| `listings.siren_confidence` | mises en vente | contrôle des annonces : vide, les annonces relevées étant anonymes | aucun | non |
| `listings.siren_resolved_at` | mises en vente | contrôle des annonces : vide, les annonces relevées étant anonymes | aucun | non |
| `listings.latitude` | mises en vente | BAN | aucun | non |
| `listings.longitude` | mises en vente | BAN | aucun | non |
| `listings.geocoded_at` | mises en vente | BAN | aucun | non |
| `listings.controle_le` | mises en vente | contrôle des annonces | aucun | non |

**Alternatives écartées.**
- Rangement : `app/Refonte/` (nom faux après la bascule) ; les dossiers actuels (`app/Services/…`),
  où rien ne sépare le neuf de l'ancien.
- Exceptions : reprendre dès le lot 3 ces règles dans `app/Domaines/Commun/` (double l'ancien
  pendant la transition).
- Sources : une source strictement unique, sans complément ; plusieurs sources classées par rang ;
  « la plus récente gagne ».
- Historique : aucun historique avant le lot 8 (le passé perdu d'ici là ne se retrouve pas) ; tout
  garder ; une table d'historique commune à toutes les données (valeurs en texte, mal
  interrogeable) ; un historique dans les journaux.
- Reprise : progression dans un fichier (`--resume` des commandes `ImportSirene*`), perdue au
  redéploiement ; marquage `*_enriched_at` seul, qui ne recalcule jamais une ligne.
- Échec visible : journaux seuls (personne ne les lit) ; un service externe de suivi des erreurs
  (coût, données hors du VPS).
- Tableau des propriétaires : un fichier par domaine dans son dossier (un conflit entre deux
  domaines sur une même colonne ne se verrait pas).

**Conséquences.** Le lot 3 construit les pièces nommées aux lignes « Outillée par » ; chaque lot de
domaine (4 à 9) remplit d'abord ses lignes du tableau des propriétaires, puis écrit son code dans
`app/Domaines/<Domaine>/` ; l'ancien code d'un domaine sort à sa bascule, et une exception sort
quand un domaine reprend sa règle.

---

## ADR-011 · Pièces communes du code réécrit

Date : 2026-11-07 · Statut : ⏳ décidée, construite par le lot 3 (`gh issue list --label lot:pieces-communes --state all --limit 200`)

**Contexte.** L'ADR-010 renvoie à des pièces communes les règles qu'un domaine ne peut pas tenir seul (lignes « Outillée par »). Au cadrage du lot 3, le 2026-11-07, l'utilisateur a fixé que le lot ne corrige pas l'ancien code : il construit dans `app/Domaines/Commun/` les pièces dont les domaines réécrits (lots 4 à 9) se servent, et chaque réparation de l'ancien code va au lot qui réécrit ce code.

**Décision.**
- **Appels externes** (`App\Domaines\Commun\AppelsExternes\Porte`, règle 2). Un service se déclare dans `config/appels_externes.php` (envois par minute, nombre d'envois, pause de base) ; un service non déclaré est refusé. La porte ne garde aucune réponse en cache. Hors production, elle refuse tout envoi (`appels_externes.actifs`, faux par défaut, vrai dans `docker-compose.prod.yml` et `phpunit.xml`), comme le client des fichiers de l'INPI, et les tâches planifiées qui appellent l'extérieur ne partent pas : le développement appelait avec les clés de la production et consommait ses quotas, ce qui a fait refuser par l'INSEE les appels de la production en novembre 2026 (#481). Elle relance par la boucle de `send()` de Saloon (`tries`, `handleRetry`) les seules erreurs réseau, 429 et 5xx, jusqu'au nombre d'envois déclaré, après une pause qui double à chaque essai, ou après le `Retry-After` d'un 429 s'il est plus long, plafonné à 60 s ; un service peut déclarer `pause_refus_ms`, pause au moins après un 429 dans une tâche ou un job (une requête web garde la pause doublée). La limite de débit passe par `RateLimiter`, donc par le cache `database`, partagé entre `app`, `scheduler` et `queue` ; limite atteinte, la porte attend. Un service peut nommer un `frontal`, déclaré avec ses envois par minute : l'appel attend alors aussi la limite commune à tous les services de ce frontal (data.gouv.fr bloque l'adresse du serveur pour tous ses services à la fois, #485). Une limite par minute se compte par fenêtres fixes et laisse passer une rafale, jusqu'au double du quota en quelques secondes à cheval sur deux fenêtres (#481) : un service ou un frontal peut aussi déclarer `espacement_ms`, délai minimal entre deux envois. Une réponse est rendue si son statut est réussi et si chaque champ attendu est présent (un appel qui déclare `champsOmissibles` accepte tout JSON décodé en tableau, vide compris : l'API de l'INPI omet une liste vide et rend `[]` pour une entreprise sans document) ; un statut déclaré introuvable (404 par défaut) rend une réponse introuvable ; tout le reste lève `EchecAppelExterne`, jamais une valeur vide. Un service sans API JSON (pages HTML ou XML d'Actify, #585) se lit par `lireTexte()` : le corps est rendu si le statut est réussi, le type accepté et le corps non vide ; un statut introuvable rend `null` ; le reste est un échec. Le client d'un service se range sous `AppelsExternes/<Service>/`, écrit par le lot qui en a besoin. La limite ne voit que les appels du code réécrit : tant que l'ancien code appelle le même service, le lot qui planifie un appel le cale hors des créneaux de l'ancien (`grep -n 'delay=' bootstrap/app.php`). Hors de la porte, le test d'architecture refuse aussi le raccourci `Http::` et les fonctions réseau natives (`curl_init`, `curl_exec`, `curl_multi_init`, `curl_multi_exec`, `fsockopen`, `pfsockopen`, `stream_socket_client`, `get_headers`) ; seule cette liste est vérifiée : `file_get_contents`, qui lit aussi des fichiers locaux, ne l'est pas.
- **Tâches** (`App\Domaines\Commun\Taches\Tache`, règles 4 et 5). Toute classe du dossier `Taches/` d'un domaine étend `Tache` (test d'architecture `tâches · par la pièce d'enchaînement`). Une tâche garde où elle en est dans `taches_avancement` (dernière clé traitée ou dernier jour couvert) et repart de là ; `--depuis-le-debut` efface ce point. Elle parcourt par clé (`parcourirParCle()` : clés triées seules, lignes chargées ensuite, #589), jamais par décalage, et un parcours terminé repart du début au passage suivant ; une fenêtre de jours part du lendemain du dernier jour couvert. Elle compte ses échecs, attrape et compte une exception, et sort avec le code 1 si elle a des échecs.
- **Enchaînement** (`taches:enchainer {chaine}`). Une tâche nomme sa chaîne et les tâches qu'elle attend ; la commande les lance dans l'ordre des dépendances, refuse un cycle ou une dépendance hors de la chaîne sans rien lancer, ne lance pas une tâche qu'une dépendance bloque, et sort avec le code 1 au moindre échec. Une dépendance bloque quand elle n'a pas été lancée, quand elle s'est arrêtée hors de son exécution (exception levée par `run()`), ou quand elle finit en échec sans rien avoir traité ; une tâche en échec qui a traité des lignes laisse passer la suite, ses lignes en échec restant à traiter au passage suivant (#610 : quelques refus de l'INSEE sur des milliers de lignes sautaient chaque nuit les rattachements et les scores). Une tâche dont l'échec laisse intactes les données que lisent ses suivantes se déclare non bloquante (`Tache::echecBloquant()`) : le chargement du stock SIRENE, dont la jumelle ne remplace le stock qu'une fois remplie, et la création des entreprises en attente, dont un SIREN en échec reste en attente pour le passage suivant. Une chaîne a un seul départ planifié dans `bootstrap/app.php`, à `->timezone('Europe/Paris')` et avec un verrou ; la première y entre avec la première tâche réécrite, au lot 4. Une seule chaîne planifiée tant que `cron_runs` nomme le passage d'une commande sans son argument : deux chaînes s'y confondraient. Les commandes de `app/Domaines/*/Taches` sont découvertes par `->withCommands()` de `bootstrap/app.php`.
- **Surveillance** (règle 5). Chaque tâche lancée par une chaîne a sa ligne dans `cron_runs` : nom de la commande, stable et sans argument ; statut `success`, `failed` ou `ignored` (non lancée, la dépendance qui l'a bloquée nommée dans le message) ; durée ; traités ; échecs ; premier message d'erreur. Le récapitulatif quotidien (`monitor:cron-digest`) montre les échecs avec leur message et les tâches non lancées, à l'heure de Paris.
- **Source et date** (`App\Domaines\Commun\Provenance\Provenance`, règle 1). Les colonnes qu'une même source écrit ensemble forment un groupe, qui porte `<groupe>_source` et `<groupe>_maj_le`. Une colonne qu'une source de complément peut remplir porte en plus `<colonne>_source` et `<colonne>_maj_le` ; le complément ne remplit qu'une valeur vide ; la source principale qui écrit une valeur reprend la colonne et vide ces deux colonnes ; une valeur vide de la source principale n'efface pas le complément. Groupes et compléments s'écrivent au tableau des propriétaires (ADR-010).
- **Historique** (`App\Domaines\Commun\Provenance\Historique`, règle 3). Une table d'historique porte les colonnes de sa clé, ses valeurs, `source`, `debut_le` et `fin_le` (vide pour la valeur en cours). Une valeur inchangée n'écrit rien ; une valeur changée ferme la ligne ouverte et en ouvre une ; une date antérieure à la ligne ouverte est refusée.
- **Rattachement** (`App\Domaines\Commun\Rattachement\Rattachement`, règle 1). Une donnée qui porte un SIREN va à l'entreprise de ce SIREN, retirée comprise (`withTrashed()`). Un SIREN mal formé (il faut neuf chiffres après retrait des espaces et une clé de Luhn juste ; `000000000` est refusé) lève `SirenInvalide`, que l'appelant compte : à part pour la lecture du BODACC (ADR-012). Un SIREN sans entreprise est mis en attente dans `rattachements_en_attente`, une ligne par SIREN et par domaine, avec ses dates de première et de dernière vue ; la donnée attend, et le lot 5 (identité) crée ces entreprises. Aucune exception à l'ADR-010 : le code réécrit ne crée pas d'entreprise par l'ancien code.
- **Banc de comparaison** (`domaines:comparer {domaine}`, `App\Domaines\Commun\Comparaison`). Un domaine décrit sa comparaison par le contrat `Comparable` et l'inscrit dans `config/comparaison.php`. Pour chaque clé de l'échantillon, l'état écrit par l'ancien code est lu ; les données sont préparées hors transaction, porte permise ; ce que le nouveau code écrirait est calculé dans une transaction courte, toujours annulée, porte refusée. Le banc compte les écarts par colonne, en montre quelques exemples et ne garde rien en base.
- `config/appels_externes.php` et `config/comparaison.php` ne portent que des valeurs scalaires, des tableaux et des noms de classe (`deploy.sh` lance `config:cache`).

**Alternatives écartées.**
- Corriger aussi l'ancien code (contrôle INSEE et BODACC de `database/audit/brouillons/D13.md`, étape 1, décidé le 2026-11-03) : travail fait deux fois, l'ancien sortant à la bascule de son domaine.
- Relances : une boucle propre à la porte, quand Saloon en a une ; `sendAndRetry()`, déprécié dans Saloon 4 ; les relances de Saloon sur toute erreur (un 400 ou un 404 se relanceraient).
- Limite : une pause fixe par commande (`usleep`), propre à chaque process.
- Enchaînement : chaque tâche garde son heure et vérifie au départ que ses dépendances ont réussi le jour même.
- Source et date : deux colonnes par colonne (tables très larges) ; une table commune à toutes les valeurs (mal interrogeable).
- Rattachement : créer l'entreprise par l'ancien synchroniseur, en exception à l'ADR-010 jusqu'au lot 5 ; créer une fiche réduite au SIREN (fiches sans nom à l'écran).
- Banc : écrire dans des tables parallèles (deux jeux de tables à tenir) ; une transaction unique pour tout l'échantillon (lignes de prod verrouillées, compteurs de la limite annulés).

**Conséquences.** Le lot 4 planifie la première chaîne, hors des crons SIRENE de l'ancien code, et inscrit sa comparaison ; le lot 5 crée les entreprises en attente et vide leur file ; chaque lot qui appelle un service le déclare et écrit son client ; les réparations que `database/audit/reparations.md` rangeait dans ces pièces sont rendues aux lots qui réécrivent leur code (2026-11-07).

---

## ADR-012 · Domaine des procédures collectives

Date : 2026-11-08 · Statut : ⏳ décidée, construite par le lot 4 (`gh issue list --label lot:procedures --state all --limit 200`)

**Contexte.** L'audit (`audit-base.md`, § Population A) mesure qu'en 2026-09 l'app ne montre chez leur entreprise que 22.1 % des procédures collectives publiées, garde pour cibles des entreprises dont la procédure est close, et reconnaît la procédure aux mots du texte. Le lot 4 réécrit dans `app/Domaines/Procedures/` la lecture du BODACC et ce qui s'en déduit, selon l'ADR-010 et sur les pièces de l'ADR-011. Choix de l'utilisateur au découpage (2026-11-08) : rattrapage depuis le 2022-01-01 ; toutes les modifications et radiations gardées ; une raison de difficulté datée de la parution de l'annonce qui la révèle ; une procédure sans jugement qui en fixe le type est en cours, de type inconnu, et l'entreprise est cible.

**Décision.**
- **Lecture.** Une tâche lit le BODACC (API opendatasoft v1, `records/1.0/search`, jeu `annonces-commerciales`) jour par jour et famille par famille (`familleavis` : `collective`, `modification`, `radiation`, `vente`), sans INSEE ni mot-clé, du lendemain du dernier jour couvert à la veille, au plus 365 jours par passage, à partir du 2022-01-01. Un jour au-dessus de 10000 résultats, plafond d'une requête, se relit par département (`numerodepartement`) ; une tranche encore au-dessus est un échec et le jour reste non couvert. Une annonce sans SIREN (personne non inscrite) n'est pas écrite et n'est pas un échec : elle est comptée à part. Une annonce au SIREN mal formé (faute de saisie du BODACC) non plus : comptée à part et journalisée avec son identifiant, elle ne fait plus échouer la tâche, ce qui arrêtait la chaîne de nuit à chaque passage (2026-11-22, #474). Service `bodacc` de `config/appels_externes.php` : 60 envois par minute, 3 envois, pause de 1000 ms.
- **Procédures.** `bodacc_announcements` garde une ligne par annonce de la famille `collective`, clé `external_id`, calculée comme l'ancien code (`md5` du type d'avis, de la date de parution et du contenu), unique après la reprise du lot. Colonnes ajoutées : `siren`, `annonce_id` (champ `id` de l'annonce), `numero_annonce` (`numeroannonce`), `famille_avis`, `nature_jugement`, `date_jugement`, `tribunal`, `complement_jugement` ; `company_id` devient nullable : une annonce d'un SIREN sans entreprise garde son SIREN, `company_id` vide, et le SIREN attend par `Rattachement` ; elle reçoit son `company_id` quand l'entreprise existe. `content` garde le format de l'ancien code, que la fiche lit.
- **Registre.** `bodacc_scan` reçoit les annonces des familles `modification`, `radiation` et `vente`, avec ses seules colonnes BODACC ; `scan_year` vaut l'année de parution, `source` `bodacc_<année>`. Colonne ajoutée `annonce_id` (champ `id` de l'annonce), unique à la bascule à la place de `(siren, type_annonce, date_publication, scan_year)`. `numero_annonce` reçoit `numeroannonce`. `bodacc_raw` ne garde que les clés que lisent encore les lecteurs actuels : `id`, `numeroannonce`, `modificationsgenerales`, `commercant`, `denomination`, `nomprenom`, `acte`, `listepersonnes`, `listeprecedentproprietaire`, `typeavis`, `typeavis_lib`, `familleavis_lib`, `registre`, `listeetablissements`, `activiteprincipaleetablissement`, sous l'enveloppe `fields` ; l'extraction en colonnes et le vidage restent le chantier B1 de la table, après le retrait de ces lecteurs (lot 8, I4).
- **Noms du registre.** `bodacc_scan.raison_sociale` a pour source le BODACC (dénomination, ou nom et prénoms, de `listepersonnes`, sinon `commercant`) ; complément : le nom SIRENE que l'ancien `enrichWithSirene()` pose dans une valeur vide. Le nouvel écrivain n'efface jamais un nom par une valeur vide. Exception jusqu'au lot 5 : ce complément ne porte pas encore `raison_sociale_source` ni `raison_sociale_maj_le`. Les colonnes SIRENE et INPI de `bodacc_scan` relèvent des lots 5 et 7 et restent écrites par l'ancien enrichissement jusque-là.
- **État de procédure.** Règle de la mesure MD1 (`database/audit/mesures-metier.sql`, en-tête « État de procédure »), écrite dans `App\Domaines\Procedures\Regles` : la dernière annonce de la famille `collective` dont le jugement change l'état donne l'état. Une nature générique (« Autre jugement et ordonnance », « Autre jugement prononçant ») se lit au début du complément du jugement (« Ouvre la procédure de redressement », « Prononce la liquidation judiciaire »…). Une rétractation d'un prononcé annule la conversion, pas la procédure ; un plan de traitement de sortie de crise est un plan ; une entreprise dont les seules annonces de la famille ne changent pas l'état est en procédure de type inconnu. Colonnes de `companies` : `is_target` (en procédure) ; `procedure_etat` (`en_cours`, `sous_plan`, `close`, vide sans procédure) ; `procedure_type` (`sauvegarde`, `redressement`, `liquidation`, `inconnu`, gardé sous plan, vide si close ou sans procédure) ; `procedure_date` (date du jugement qui fixe l'état, vide si close ou sans procédure) ; `health_status` (`liquidation`, `judicial_recovery`, `collective_procedure` pour sauvegarde et type inconnu, `in_difficulty` sous plan, `unknown` close ou sans procédure ; jamais `healthy`) ; groupe de provenance `procedure` (`procedure_source`, `procedure_maj_le`), écrit par `Provenance::ecrire()`. Vente préparée par le tribunal (`Regles\MiseEnVenteJudiciaire`, décision 1 de `database/audit/etude-sources-cessions.md`) : `procedure_maintien_jusqu_au` (fin du maintien de l'activité autorisé) et `procedure_offres_avant_le` (date limite, ou délai, de dépôt des offres), lues dans le complément des annonces de la procédure en cours, datées du jugement qui fixe l'état ou après (toutes, si aucune annonce ne fixe l'état ; après une rétractation, celles datées de la rétractation ou après, choix de simplicité sans cas vu en dev) ; la plus récente mention l'emporte, une date illisible laisse la colonne vide ; vides hors procédure en cours. La poursuite d'activité d'une période d'observation n'est pas lue. `health_status` a pour propriétaire le domaine procédures jusqu'au lot 8, qui y ajoute les comptes (niveau fragile, `METIER.md`).
- **Recalcul.** La tâche `QualifierEntreprises` parcourt par clé les entreprises dont une annonce de procédure a changé (`updated_at`) après leur `procedure_maj_le`, qui n'en ont pas, ou dont la dernière écriture vient d'une reprise (`procedure_source` différent de `bodacc`) : annonce nouvelle, annonce rattachée après coup, premier passage, reprise des états. `procedure_maj_le` est le moment de l'écriture ; un calcul ajouté qui doit couvrir les entreprises déjà qualifiées vide leur `procedure_maj_le` par migration (`2026_12_02_000005_recalculer_procedures_en_cours.php`). Elle applique une liste de calculs : état, chronologie et contact, raisons de difficulté.
- **Chronologie et contact.** `procedure_timeline` est reconstruite par entreprise, un événement par jugement, son type tiré de la nature ; une annonce sans date de jugement ni de parution ne donne ni événement ni contact, et n'est pas un échec (leurs colonnes de date sont `NOT NULL`, #420) ; colonne ajoutée `bodacc_announcement_id`, d'où se lisent tribunal et numéro. Table nouvelle `contacts_judiciaires` : une ligne par personne que nomme une annonce (rôle, nom, désignation, annonce, date) ; le contact en cours est celui de la dernière annonce qui en nomme un.
- **Raisons de difficulté.** Recalculées par entreprise depuis ses annonces de procédure ; `detected_date` est la date de parution de l'annonce qui révèle la raison ; « cessation des paiements », qui définit la procédure, ne donne plus `insolvency`.
- **Provenance des annonces.** Une ligne d'annonce est une donnée publiée : sa source est le BODACC et sa date celle de la parution ; `bodacc_announcements` et `bodacc_scan` n'ont pas de groupe `_source` / `_maj_le`. `procedure_timeline` et `contacts_judiciaires` renvoient à leur annonce ; `difficulty_reasons` garde l'extrait et la date de parution de l'annonce qui révèle la raison.
- **Offres de reprise** (#585, décision 2 de `database/audit/etude-sources-cessions.md`). `procedures:relever-offres`, à 23:00 hors de la chaîne de nuit, lit les plans de site d'Actify (pages HTML et XML, service `actify`, par `Porte::lireTexte()`), puis chaque fiche nouvelle ou dont le plan annonce une modification après la dernière lecture, la plus récente d'abord, 1 500 au plus par passage. `offres_reprise` garde une ligne par fiche, clé l'adresse de la fiche : référence, titre, statut, dates de publication et limite des offres, tranches de chiffre d'affaires et d'effectif telles qu'écrites, code postal et commune. Ni la rue, ni l'étude, ni ses contacts (données personnelles), ni les PDF (interdits par `robots.txt`). La fiche ne porte pas de SIREN : `Regles\RattachementOffre` cherche un seul nom égal (dénomination, sigle ou enseigne, formes juridiques retirées) au stock SIRENE du même code postal, sinon, faute de tout candidat au stock, parmi les entreprises en procédure (`is_target`) du même département ; deux candidats ou plus n'en rattachent aucun ; la méthode est gardée dans la ligne. Une fiche n'est relue que si Actify la modifie : `procedures:rattacher-offres`, chaque dimanche à 20:00, refait le rattachement de toutes les offres sur les entreprises en procédure et le stock du moment, sans appel externe. Aucune entreprise n'est créée pour un SIREN rattaché. Une fiche retirée du site garde sa ligne et son dernier statut, sans date de retrait : un écran qui lira la table devra d'abord noter le retrait. Usage personnel de l'utilisateur : à revoir si les offres sont montrées à des tiers.
- **Aucune entreprise créée** (ADR-011) : de la bascule au lot 5, une procédure d'un SIREN inconnu attend dans `rattachements_en_attente`, domaine `procedures`.
- **Ordre de fin de lot**, celui de #342 : comparaison sur la prod, bascule en deux livraisons (arrêt de l'ancien code et reprises, puis index uniques et chaîne de nuit), retrait de l'ancien code. Entre les deux livraisons, le BODACC n'est pas lu ; le rattrapage remplit ensuite les jours manqués. Tribunal et numéro des annonces d'avant 2022, absents du contenu gardé, ne sont pas relus.
- **Réparations.** R10 passe au domaine identité (colonnes SIRENE de `bodacc_scan`) ; R3 est tenu par cette décision et par la reprise des noms et numéros d'annonce ; R13 est sans objet (plus de lecture par SIREN plafonnée) ; R89 ne dépend plus de R21 (aucun appel INSEE) ; R27 est sans objet pour ce domaine, qui ne crée pas d'entreprise.

**Alternatives écartées.**
- Lecture : par SIREN (plafond de 50 annonces, R13 ; un appel par entreprise) ; par mot-clé (troncature, R2) ; par mois (plafond de 10000, #297).
- Annonces sans entreprise : une table d'attente à part (deux tables à tenir) ; les jeter et relire le BODACC à la création de l'entreprise (appels en plus, passé perdu au-delà de la fenêtre).
- Registre : garder l'unique `(siren, type_annonce, date_publication, scan_year)` (deux annonces d'un SIREN le même jour se fondent) ; garder le JSON entier (environ 4 fois plus de lignes à garder) ; extraire tout de suite les clés en colonnes (réécrire les lecteurs que le lot 8 et I4 remplacent).
- État : un ENUM `health_status` nouveau (lecteurs des scores et des écrans à changer avant le lot 8) ; les mots du texte (R19, R91).
- Recalcul : une tâche par calcul (trois positions à tenir pour la même entreprise) ; un passage complet chaque nuit.

**Conséquences.** Le lot 4 écrit `app/Domaines/Procedures/` et les colonnes ci-dessus ; le lot 5 crée les entreprises en attente, puis `RattacherAnnonces` leur rend leurs annonces ; le lot 8 reprend `health_status` ; le chantier B1 du JSON brut de `bodacc_scan` attend le retrait de ses lecteurs.

---

## ADR-013 · Domaine de l'identité des entreprises

Date : 2026-11-20 · Statut : ⏳ décidée, construite par le lot 5 (`gh issue list --label lot:identite --state all --limit 200`)

**Contexte.** L'audit (`audit-base.md`, fiches `companies` et `sirene_entreprises`) mesure en 2026-10 une entreprise au SIREN vide qui portait 102058 annonces, 1427 adresses effacées par la synchronisation INSEE, des colonnes hors de leur sens (`activity` « NAFRev2 », `status` « O »), 7619 codes postaux `[NON-DIFFUSIBLE]`, 1154 dates de création au 1900-01-01, 22522 cibles sans point sur la carte, et un stock SIRENE figé au 2026-07-31, sans employeur et aux anciens codes NAF mal classés (R1, R10, R21 à R26, R61 à R64, R85). Le lot 5 réécrit dans `app/Domaines/Identite/` ce qui donne à une entreprise son identité, selon l'ADR-010 et sur les pièces de l'ADR-011, et crée les entreprises que le lot 4 a mises en attente. Choix de l'utilisateur au découpage (2026-11-20) : l'identité de toutes les entreprises est relue chaque mois dans le fichier complet de l'INSEE ; une entreprise que l'INSEE dit fermée est gardée, marquée fermée ; le stock des entreprises actives garde les sociétés commerciales, les entrepreneurs individuels et les sociétés civiles.

**Décision.**
- **Rangement.** `app/Domaines/Identite/` : `Regles/`, `Ecriture/`, `Taches/`, `Comparaison/` et `Portes/`. L'ancien code (contrôleurs, dépôts) n'appelle que `Portes/`, et `Regles/` pour une règle sans écriture (comme `Procedures\Regles\LectureAnnonce`, lue par `CompanyEnrichmentController`) ; `Ecriture/` reste réservé au domaine (test `règle 1 · propriétaire des colonnes`). Clients sous `app/Domaines/Commun/AppelsExternes/Insee/`, `…/DataGouv/` et `…/Ban/`. Les tables du stock ont leurs modèles (`SireneEntreprise`, `SireneSiege`, `SireneUniteStage`).
- **Source.** Une seule source, le répertoire SIRENE de l'INSEE, par deux voies qui passent par les mêmes règles : le fichier mensuel (`StockUniteLegale` et `StockEtablissement` du jeu `base-sirene-des-entreprises-et-de-leurs-etablissements-siren-siret` de data.gouv.fr, trouvés par l'API de data.gouv.fr, leur adresse changeant chaque mois) ; l'API Sirene 3.11 (`/siren/{siren}`, puis `/siret/{siren}{nicSiegeUniteLegale}` pour l'adresse du siège, que `/siren` ne porte pas : cause de R21) pour un SIREN à créer entre deux fichiers. Statuts introuvables de l'API : 404 et 403 (unité non diffusible) ; un SIREN mal formé (`SirenInvalide`) est introuvable pour les portes. L'Annuaire des entreprises, Pappers, l'INPI et DataInfogreffe n'écrivent plus les colonnes d'identité ; ils gardent dirigeants, comptes et effectifs jusqu'au lot 7. Services de `config/appels_externes.php` : `insee` (30 envois par minute, 2 envois, pause de 2000 ms, envois espacés de 2100 ms et pause de 60 s après un refus dans une tâche, #481, délai de 15 s par envoi ; en requête web, l'attente de la limite et la pause d'une relance sont bornées par `appels_externes.attente_web_max_s`, au-delà l'appel échoue : une page qui attend l'INSEE répond en moins de 120 s, délai de nginx), `datagouv` (60, 3, 1000), `datagouv_fichiers` (2, 3, 5000), `ban` (600, 3, 500). Clé INSEE lue par `config('services.insee.cle')`.
- **Règles.** Écrites une fois dans `App\Domaines\Identite\Regles`, sur les variables INSEE à plat (mêmes noms dans le fichier et dans l'API, qu'`IdentiteSirene::depuisApi()` aplatit) : nom = `denominationUniteLegale`, sinon prénom usuel suivi du nom d'usage, ou du nom de naissance ; une valeur `[ND]` ou `[NON-DIFFUSIBLE]` est vide, et `diffusion` reçoit `statutDiffusionUniteLegale` (`O` ou `P`) ; une date de création avant le 1900-01-02 ou après le jour de l'écriture est vide ; `status` vaut `active` ou `closed` d'après `etatAdministratifUniteLegale`, et `fermee_le` la date de début de la période fermée ; `naf_code` est canonique (`NafService::toCanonical()`), `naf_nomenclature` reçoit `nomenclatureActivitePrincipaleUniteLegale`, et famille et libellé (`NafService::getLibelle()`) ne se calculent que pour la nomenclature `NAFRev2` ; `legal_form` est le code de catégorie juridique ; le département vient du code commune (`20` pour la Corse, trois caractères pour l'outre-mer et les collectivités), sinon du code postal, et chaque code rendu est une clé de `resources/js/lib/departmentCoordinates.ts`.
- **Champ absent ou non diffusé.** Un champ absent de la réponse garde la valeur stockée ; un champ présent à `[ND]` ou `[NON-DIFFUSIBLE]` écrit vide et efface la valeur stockée.
- **Écriture des entreprises.** Une seule règle de création (`IdentiteEntreprise::creer()`), employée par l'API et par le fichier ; `source` vaut `bodacc` pour un SIREN en attente du domaine procédures, `manual` pour un ajout. Une mise à jour, par le fichier ou par l'API, ne restaure jamais une entreprise retirée : elle met à jour ses colonnes et la laisse retirée. Seule la porte d'ajout restaure une entreprise retirée et passe en `manual` une entreprise déjà présente ; la porte de retrait retire une entreprise `manual` qui n'est pas cible (`is_target`), et repasse une cible en `bodacc`. Colonnes de `companies` (groupe de provenance `identite` : `identite_source` = `sirene`, `identite_maj_le` = date du fichier ou moment de l'appel) : `name` (nullable), `legal_form`, `category`, `creation_date`, `naf_code`, `naf_nomenclature`, `ape_label`, `status`, `fermee_le`, `diffusion`, `address`, `postal_code`, `city`, `code_commune`, `departement` ; hors groupe : `siren`, `source`, `deleted_at`. `activity` n'a plus de source : le premier chargement la vide. `effectifs` relève du lot 7, `last_synced_at` du lot 8.
- **Registre.** Les colonnes SIRENE de `bodacc_scan` (`code_naf`, `tranche_effectif`, `forme_juridique`, `date_creation_entreprise`) appartiennent à l'identité, source SIRENE seule ; `enriched_at` est leur date, nom gardé pour ses lecteurs ; `sirene_raw` n'est plus écrite. Le complément SIRENE de `bodacc_scan.raison_sociale` (ADR-012, « jusqu'au lot 5 ») est retiré : la colonne garde la seule source BODACC. Chaque mois, le fichier donne leur identité aux lignes de chaque SIREN de `bodacc_scan` ; chaque jour, `identite:completer-registre` donne aux lignes nouvelles l'identité déjà présente dans `sirene_entreprises`, sans appel.
- **Stock des entreprises actives.** `sirene_entreprises` est reconstruit à chaque fichier : unités actives des catégories juridiques `1…`, `5…` et `6…`, diffusibles (`O`) ou partiellement diffusibles (`P`, valeurs `[ND]` vidées) ; les unités non diffusibles en sont absentes, l'INSEE en interdisant la rediffusion. `est_employeur` est vrai quand `caractereEmployeurUniteLegale` vaut `O`, quand la tranche d'effectif est salariée (`01` à `53`), ou quand le siège est employeur (`caractereEmployeurEtablissement`) ; la famille est un slug, calculé pour la seule nomenclature `NAFRev2` ; la forme juridique se lit dans `config/formes_juridiques.php` (abrégé de `courts`, sinon libellé de `libelles`, complété de la nomenclature des catégories juridiques de l'INSEE, fichier `cj_septembre_2022.xls`, niveau III, sinon libellé du niveau II pour un code absent du niveau III), règle unique `Regles\FormesJuridiques::libelle()` ; département `20` pour la Corse ; `imported_at` est la date du fichier. Le chargement, sous un verrou (`Cache::lock`, un seul à la fois), remplit une table jumelle, `sirene_entreprises_chargement`, aux colonnes et index identiques, puis l'échange avec le stock par trois `Schema::rename()` : un chargement interrompu laisse le stock précédent intact. Des noms d'index identiques sur deux tables ne valent que sous MySQL : la migration vers PostgreSQL (#348, ADR-009) les renommera. Les tables de transit (`sirene_sieges`, `sirene_unites_stage`) sont vidées au début et à la fin ; aucune question interactive ; les fichiers sont dans un volume Docker monté sur `app` et `scheduler`. Une génération du stock, dans `App\Support\CacheKeys`, invalide les caches du Marché et des Entreprises actives ; `naf:recompute-familles` ne traite plus `sirene_entreprises`.
- **Fichier mensuel.** Une tâche, `identite:charger-stock-sirene`, trouve le fichier du mois par l'API de data.gouv.fr, le télécharge par `Porte::telecharger()` (même limite et mêmes relances que les appels, statut, type et taille contrôlés, fichier temporaire renommé à la fin, redirections suivies vers data.gouv.fr en https seulement), et ne fait rien si le mois est déjà chargé (`taches_avancement`). Une archive déjà présente, de la taille annoncée par data.gouv.fr, n'est pas retéléchargée : un chargement échoué la relit au passage suivant. Une seule lecture du fichier écrit le stock, l'identité de chaque SIREN de `companies`, retirées comprises, la création des SIREN en attente trouvés, et les colonnes SIRENE de chaque SIREN de `bodacc_scan`.
- **Entreprises en attente.** Créées par le fichier mensuel, puis chaque nuit par l'API pour le reste (`identite:creer-entreprises-en-attente`, au plus 3000 SIREN par passage) ; un SIREN introuvable n'est réessayé qu'après 30 jours (`rattachements_en_attente.identite_essai_le`) ; `procedures:rattacher-annonces` leur rend leurs annonces la nuit suivante.
- **Purge.** `identite:purger-entreprises-retirees` supprime définitivement les entreprises retirées depuis plus de 90 jours, à la place de `companies:purge`.
- **Géocodage.** `identite:geocoder-entreprises` interroge la BAN (`api-adresse.data.gouv.fr/search/`, code commune en `citycode`) pour les entreprises dont l'adresse n'a jamais été essayée : sans point, avec un point de l'ancien code (regéocodé une fois, un échec laissant le point), ou dont l'écriture d'identité a changé l'adresse, ce qui vide l'empreinte essayée ; un résultat sous le score de 0.5 est un échec ; un échec est daté (`geocodage_echec_le`) avec l'empreinte de l'adresse essayée (`geocodage_adresse`), et n'est réessayé que si l'adresse change ; au plus 30000 entreprises par passage, parcourues par clé. Groupe de provenance `geocodage` (`latitude`, `longitude`, `geocodage_source` = `ban`, `geocodage_maj_le`).
- **Chaîne.** Les tâches de l'identité déclarent la chaîne `identite`, non planifiée, jusqu'à la bascule, qui renomme la chaîne planifiée `procedures` en `nuit` : `procedures:lire-annonces-bodacc`, puis `procedures:rattacher-annonces` et `procedures:qualifier-entreprises`, puis les cinq tâches `identite:*`, chacune après `procedures:qualifier-entreprises`, sans dépendance entre elles. Un échec INSEE ou BAN n'arrête ni le rattachement ni la qualification ; un échec du BODACC qui n'a lu aucune annonce saute l'identité cette nuit-là. La chaîne part à 01:15, heure de Paris, après les calculs de 00:00 à 01:00 (#480) : partie à 21:00, elle croisait l'`INSERT … SELECT` de `vendeur:rebuild-potentiels`, qui verrouille les lignes lues de `bodacc_scan`. Ces calculs lisent donc la qualification et l'identité de la nuit précédente : une cible nouvelle attend son score jusqu'au minuit suivant.
- **Portes.** `EntrepriseDuSiren` (fiche `/entreprise/{siren}`, enrichissement du module Vendeur), `AjouterEntreprise` (`/api/lookup/add`), `RetirerEntreprise` (retrait du suivi de Mes données), `RegistreDuSiren` (bouton « Enrichir SIRENE » de la fiche cession). Les routes `POST /companies/{siren}/sync`, `POST /companies/search` et `GET /api/companies/{siren}`, qu'aucun écran n'appelle, sont supprimées. Une tâche qui appelle un service, comme le banc de comparaison, s'arrête après trois pannes de suite (aucune réponse, limite atteinte, 429 ou 5xx), comptées ; un refus propre à une ligne (autre 4xx, réponse mal formée) est un échec compté qui n'arrête rien.
- **Écrans gardés** (décision du 2026-11-03) : la carte d'accueil lit `companies.departement` pour ses cercles, son filtre et sa ligne, avec repli sur le code postal tant que la colonne est vide, et affiche la forme juridique en libellé. Les autres écrans restent tels quels jusqu'à la phase I.
- **Réparations.** R1 et R89 (entreprises absentes), R10, R21 à R26, R61 à R64 et R85 sont tenues par cette décision ; la reprise des données (R10, R21 à R25) est le premier chargement complet du fichier, et la ligne au SIREN vide est supprimée ; R23 est reprise ici, son code (`bodacc:sync-vendeurs`) relève du lot 8 ; R84 tombe avec l'écran que la phase I éteint.

**Alternatives écartées.**
- Source : l'API seule pour toutes les entreprises (un quota de 30 appels par minute, partagé, pour plus de 400000 entreprises) ; l'Annuaire des entreprises (même donnée, refus fréquents, R40) ; plusieurs sources classées par rang (règle 1 de l'ADR-010).
- Fréquence : à la création et à la demande seulement (fermetures et déménagements jamais vus).
- Stock : sociétés commerciales seules (un entrepreneur individuel employeur est un vendeur possible, `METIER.md`) ; toutes les catégories (associations et personnes publiques noieraient la recherche) ; vidage puis remplissage en place (stock vide pendant des heures, ou perdu sur un chargement interrompu).
- Entreprise fermée : retirée puis supprimée (perte de ses procédures et de son historique).
- Restauration à chaque mise à jour (comme l'ancien `upsertFromDto()`) : un retrait de l'utilisateur annulé chaque mois.
- Chaîne : identité avant les procédures (procédures en retard sur les scores de minuit) ; identité sans dépendance (tâches rangées par nom, avant la lecture du BODACC).
- Géocodage : coordonnées Lambert du fichier des établissements (projection à écrire, outre-mer à part) ; envoi par lots en CSV à la BAN (réponse hors du contrôle de la porte).

**Conséquences.** Le lot 5 écrit `app/Domaines/Identite/` et les colonnes ci-dessus ; l'ancien code de l'identité sort à la fin du lot ; le lot 7 reprend dirigeants, comptes et effectifs des sources qui gardent ces données ; la phase I affiche les valeurs non diffusées et les colonnes nouvelles ; le lot 9 réemploie `Porte::telecharger()` pour les fichiers de data.gouv.fr.

---

## ADR-014 · Sources des comptes, des dirigeants et des contacts : sources publiques gratuites, comptes des cibles lus en PDF

Date : 2026-11-26 · Statut : ✅ livrée par le lot 7 (`gh issue list --label lot:dirigeants-comptes --state all --limit 200`)

**Contexte.** Le lot 6 mesure ce que la base sait des comptes, puis ce que chaque source rend pour ses entreprises. Mesures de #470 : `database/audit/mesures-sources-prod.txt` (prod, 2026-11-25) : 1481 des 35592 cibles et 9730 des 382226 vendeurs ont en base un dernier exercice de moins de 24 mois (MS1, MS2) ; `database/audit/mesure-comptes-inpi.txt` : à l'INPI, 75 cibles et 116 vendeurs sur 400 ont un bilan clos dans les 36 mois, dont 32 et 30 au moins un non public (MI1, MI2). Données d'entreprise : `database/audit/etude-sources-entreprise.md` (#471) ; coordonnées : `database/audit/etude-sources-contacts.md` (#472) ; ES<n> et EC<n> renvoient aux lignes de leurs sorties d'essai, sur 100 cibles et 100 vendeurs (EC4 et EC5 : sur les 1101 mandataires de la dev). Seules les sources gratuites y sont essayées : la couverture des sources payantes n'est qu'annoncée, leurs essais attendent un budget (#524). Choix de l'utilisateur (2026-11-26) : sources publiques gratuites ; comptes en PDF lus pour les seules cibles ; aucune source payante avant les essais de #524 ; coordonnées gardées en interne, jamais montrées à des tiers (`etude-sources-contacts.md`, § Recommandation).

**Décision.** Par donnée, la source retenue :
- **Compte de résultat.** Jeu « Ratios financiers BCE / INPI » de data.economie.gouv.fr (`ratios_inpi_bce`, Licence Ouverte 2.0) : chiffre d'affaires, marge brute, EBE, EBIT et résultat net par SIREN et exercice, calculés à partir des comptes publics de l'INPI ; trouvé pour 45 cibles et 26 vendeurs sur 100, compte de moins de 24 mois pour 12 et 15 (ES7, ES8). Pour une cible, les comptes en PDF le complètent.
- **Bilan.** Stock des comptes annuels de l'INPI (comptes saisis, postes de la liasse), gratuit, licence RNE : total du bilan et capitaux propres des comptes publics, pour toute entreprise. Il a été importé une fois, du 2026-04-24 au 2026-05-01 (`inpi:import-comptes`, `audit-base.md`, fiche `financial_data`), mais avec de faux codes de liasse (`BACKLOG.md`, D2) ; que son accès soit encore ouvert n'est pas vérifié : le lot 7 le vérifie, et sans accès le bilan hors des cibles reste sans source. Pour une cible (`is_target`), ses comptes en PDF lus par Claude le complètent : chiffre d'affaires, résultat net, total du bilan, capitaux propres ; à l'essai, 151 montants lus sur 164 ; le chiffre d'affaires et le résultat net sont justes à 1 % près pour 55 sur 59 contre le jeu des ratios, qui ne porte ni total du bilan ni capitaux propres : la justesse de ces deux montants n'est pas mesurée (`etude-sources-entreprise.md`, § Comptes en PDF).
- **Comptes en PDF.** API du RNE de l'INPI (`GET /api/bilans/{id}/download`), gratuite, licence RNE (réutilisation commerciale permise, prospection interdite) : le dernier bilan clos dans les 36 mois de chaque cible, scans compris ; quota de 10000 appels par jour et coupure en 401 vers 250 appels, donc une collecte en passes avec reprise ; un bilan que l'INPI marque `deleted` sort de la copie. Un compte confidentiel ne porte pas le compte de résultat : la lecture ne rend que ce que l'entreprise a publié.
- **Structure juridique.** Forme juridique : répertoire SIRENE, écrit par le domaine identité (ADR-013) ; capital : RNE (`montantCapital`, 93 cibles et 76 vendeurs sur 100, ES1, ES2). Actionnaires et bénéficiaires effectifs : aucune source retenue. Unités non diffusibles absentes de `companies` : aucune source retenue, l'INSEE en interdisant la rediffusion (ADR-013, § Stock des entreprises actives).
- **Dirigeants.** RNE, source principale : identité, rôle, mois et année de naissance, date d'effet et historique des pouvoirs ; dirigeant daté pour 93 cibles et 90 vendeurs sur 100 (ES1, ES2). Complément : l'API Recherche d'entreprises (identité, qualité, mois de naissance, sans date de mandat ; 92 et 87 sur 100, ES3, ES4) pour une entreprise que le RNE n'a pas encore rendue, selon la règle des compléments de l'ADR-011 (« Source et date »).
- **Effectifs.** Tranche du répertoire SIRENE, chargée chaque mois dans `sirene_entreprises` (59 cibles et 32 vendeurs sur 100, ES9, ES10). Baisse des effectifs : aucune source retenue.
- **Risques.** BODACC : procédure collective, retard de dépôt des comptes (date de clôture du dernier dépôt, famille des dépôts des comptes, BODACC C, que la lecture de nuit de l'ADR-012 ne prend pas encore), changements de dirigeant (annonces de modification), vente d'un fonds dont l'entreprise est le précédent propriétaire (ES5, ES6) ; vente partielle et vente totale y restent indistinctes. Scores de défaillance, comportements de paiement, privilèges : aucune source retenue.
- **Coordonnées du dirigeant.** Aucune source retenue : aucune source gratuite n'en donne (EC1) ; reste l'adresse du siège (répertoire SIRENE). L'opposition à la prospection inscrite au RNE (`diffusionCommerciale`, article R. 123-320 ; rendue par l'API Recherche d'entreprises en `opposition_diffusion_commerciale`, 65 vendeurs sur 100, EC1) se lit pour chaque entreprise, avec ses dirigeants, depuis le RNE ; ce qu'elle interdit relève de la conformité (`etude-sources-contacts.md`, § Données personnelles).
- **Coordonnées du mandataire.** BODACC : nom, étude et adresse postale de la désignation, déjà gardés dans `contacts_judiciaires` (ADR-012) ; adresse pour 994 des 1101 mandataires de la dev (EC4). Téléphone et e-mail : aucune source retenue tant que le CNAJMJ n'a pas donné son accord écrit de reproduction, que l'utilisateur lui demande ; d'ici là, la fiche renvoie à la fiche du professionnel sur l'annuaire du CNAJMJ, dont seule l'URL se garde, sans son contenu (lien supposé permis, `etude-sources-contacts.md`, § Consulter sans copier).
- **Budget.** Lecture des PDF des cibles par l'API Claude, par lots (Batch), un PDF par cible : environ 6700 PDF (75 sur 400 rapportés aux 35592 cibles) à 0,039 $ (0,079 $ divisé par deux), soit environ 260 $ pour le premier passage, puis environ 260 $ par an pour les nouveaux dépôts (supposé : un dépôt par an et par cible, proportion de l'échantillon étendue à la prod). Aucun abonnement.

**Alternatives écartées.**
- Lecture des PDF de toutes les entreprises suivies : environ 117000 PDF, 4600 $ par lots, budget refusé ; aucune lecture : bilan et capitaux propres des cibles sans source.
- Comptes saisis de l'INPI (`bilansSaisis`) : refusés en 403 au niveau d'accès de Cimeo ; l'habilitation qui les ouvre reste à demander à l'INPI : elle ne coûte rien et rendrait la lecture des PDF inutile pour les comptes publics (supposé, `etude-sources-entreprise.md`, § Recommandation). Données financières détaillées (Signaux Faibles) : fichier de 2,6 Go non essayé, mis à jour en février 2026. Open data DataInfogreffe : chiffres clés retirés (404). API Entreprise : réservée aux administrations.
- Pappers, Infogreffe (offre payante), Société.com, Societeinfo, Ellisphere, Altares, Creditsafe, Corporama : payants, couverture annoncée et jamais mesurée, essais reportés faute de budget (#524) ; Pappers, Société.com et Altares interdisent en outre de montrer leurs données à des tiers sans accord. Pappers, déjà branché : 30 € par mois pour 500 fiches, loin de la population. Verif.com : sans API. Allianz Trade : réservé à ses assurés.
- Dirigeants par l'API Recherche d'entreprises seule : ni date de mandat ni historique, que le lot 7 garde pour la prédiction (#345).
- Coordonnées : copier l'annuaire du CNAJMJ sans accord (interdit par ses mentions légales, § 5) ; OpenStreetMap (aucune étude) ; Pages Jaunes (fiches interdites aux robots) ; liste nationale des administrateurs et mandataires judiciaires (aucun jeu ouvert) ; Google Places (seules latitude et longitude se gardent, 30 jours) ; Société.com (extraction et stockage interdits) ; Societeinfo, Dropcontact et Lusha (payants, essais reportés, #524) ; Kompass et Corporama (sur devis, couverture annoncée, conditions non lues) ; Kaspr (API à partir d'une URL LinkedIn, sanctionné par la CNIL).

**Conséquences.**
- Le lot 7 (#345) branche le jeu des ratios, le stock des comptes de l'INPI s'il est encore ouvert, à la place de `inpi:import-comptes` (bons codes de liasse, D2 ; ses 43514 lignes de faux chiffre d'affaires refaites), la lecture des PDF des cibles (téléchargement par le RNE, lecture par lots, reprise après une coupure), les dirigeants, le capital et l'opposition à la prospection du RNE avec le complément de l'API Recherche d'entreprises, les effectifs de `sirene_entreprises`, et la lecture de la famille des dépôts des comptes du BODACC. Les signaux du BODACC (retard de dépôt, changements de dirigeant) entrent avec le niveau fragile, après une nouvelle validation (`METIER.md`, § Entreprise en difficulté).
- Le lot 7 retire Infogreffe (`enrich:infogreffe`, `app/Http/Integrations/Infogreffe`, `InfogreffeService`), l'import DataInfogreffe (`datainfogreffe:import-chiffres-cles`) et Pappers (`app/Http/Integrations/Pappers`, `PappersService`) ; le sort des montants que ces sources ont déjà écrits dans `financial_data` se décide au lot 7.
- Les sept colonnes de `financial_data` que seul Pappers écrivait (`gross_profit`, `gross_result`, `ebitda`, `total_liabilities`, `debt_ratio`, `profitability_ratio`, `solvency_ratio`) : aucune source retenue ne les donne telles que Pappers les calculait ; leur sort est un chantier du lot 7, qui les remplit depuis le jeu des ratios (marge brute, EBE, EBIT, taux d'endettement, autonomie financière ; Pappers écrivait `gross_profit` depuis son résultat d'exploitation) ou depuis le stock s'il en vérifie les définitions, ou les supprime.
- Hors des cibles, les signaux « perte » et « capitaux propres négatifs » au dernier exercice du niveau fragile (`METIER.md`) n'ont pour source que les comptes publics (jeu des ratios, stock de l'INPI) : sans le stock, les capitaux propres y sont sans source.
- Les sources payantes se rechoisissent après les essais de #524, par une nouvelle décision.

---

## ADR-015 · Domaines des dirigeants, des comptes et des effectifs

Date : 2026-11-26 · Statut : ✅ livrée par le lot 7 (`gh issue list --label lot:dirigeants-comptes --state all --limit 200`)

**Contexte.** L'ADR-014 choisit les sources ; l'audit (`audit-base.md`, fiches `company_officers` et `financial_data`) mesure des fonctions de dirigeant fausses ou masquées, le liquidateur pris pour le dirigeant, aucune fin de mandat, des dates de naissance implausibles, un faux chiffre d'affaires de l'INPI, une source de comptes qui réécrit l'autre, deux exercices sous une même année et des comptes figés depuis le 2026-08-20 (R31, R34 à R36, R38, #193, #194) ; le jeton de l'INPI est gardé en clair dans le cache (R80) et `companies.effectifs` reçoit trois sources (#195). Le lot 7 réécrit dans `app/Domaines/Dirigeants/`, `Comptes/` et `Effectifs/` ce qui écrit ces données, selon l'ADR-010 et sur les pièces de l'ADR-011. Les règles ci-dessous sont les choix de cadrage du 2026-11-26 (#529), dont l'utilisateur a confié trois à Claude, et leur application ; la table des fonctions et l'ordre du dirigeant principal sont écrits au 2026-11-29.

**Décision.**
- **Périmètre suivi** (`App\Domaines\Commun\Regles\PerimetreSuivi`, #530). Toute entreprise de `companies`, retirées comprises, et toute unité de `sirene_entreprises` à `est_employeur` vrai : cibles et vendeurs de la définition de `METIER.md`, dont 1108907 des 1119431 vendeurs ont un salarié (MV1, `METIER.md`, § mesures). Dirigeants, capital, opposition, comptes et historique des tranches s'y gardent par SIREN ; les dépôts des comptes du BODACC et les PDF des cibles n'y sont pas filtrés (toutes les annonces `dpc`, toutes les cibles). Aucune entreprise n'est créée pour un dirigeant ou un compte.
- **Rattachement.** `App\Domaines\Commun\Rattachement\Rattachement` rend la correspondance SIREN → id par lot (`correspondances()`, après `valider()` de chaque SIREN, `withTrashed()`), sans rien écrire. `company_id` s'écrit par `Dirigeants\Ecriture` (`company_officers`, `rne_entreprises`) et `Comptes\Ecriture` (`financial_data`, `depots_comptes`, `comptes_pdf`) : à l'écriture quand l'entreprise existe, puis chaque nuit par `dirigeants:rattacher` et `comptes:rattacher` pour une entreprise créée plus tard. Exception à l'ADR-011 (« Rattachement ») : un SIREN sans entreprise n'est pas mis en attente dans `rattachements_en_attente` ; sa donnée s'écrit par SIREN, `company_id` vide.
- **Clés.** `company_officers` et `financial_data` reçoivent `siren` ; sur ces deux tables comme sur `rne_entreprises`, `depots_comptes` et `comptes_pdf`, `company_id` est nullable, en `nullOnDelete()` : la purge d'une entreprise retirée garde les données de son SIREN. `siren` est `NOT NULL` sur `company_officers` et `financial_data` depuis le retrait de l'ancien code, qui l'ignorait (#536). `financial_data` est unique sur `(siren, fiscal_year_end)` ; le code réécrit n'y écrit aucune ligne sans date de clôture. L'ancien index unique `(company_id, fiscal_year_end)` est retiré avec lui, et les gardes « clôture déjà prise par une autre ligne de l'entreprise » des écritures des comptes (#544) aussi : une entreprise peut porter une clôture sous deux SIREN.
- **Dirigeants.** Une ligne de `company_officers` par mandat (personne, fonction). `appointment_date` = date d'effet du RNE (`dateEffet` du pouvoir, sinon `dateDebut`) ; un mandat absent d'une fiche relue est fermé (`removal_date` = date de lecture, `is_active = false`), jamais supprimé : la table est l'historique des mandats (règle 3 de l'ADR-010). `role_code` garde le code du RNE, `role` son libellé, `role_type` son type, lus dans la table des fonctions ; un code absent de la table reste en code (`role_code`), libellé « Fonction non reconnue », type `board`. Un entrepreneur individuel (fiche `personnePhysique`, sans pouvoir) prend le code `101`, avec le libellé et le type de la table (« Entrepreneur », `executive`) : un code, un libellé. `type` vaut `pp` (personne physique) ou `pm` (personne morale dirigeante, sans date de naissance). Date de naissance au mois (`birth_date` au 1er du mois), écrite vide quand `App\Support\AgeDirigeant::plausible()` refuse l'âge qu'elle donne. Personne : `personne_cle` = nom, prénoms et mois de naissance normalisés (majuscules, sans accents ni espaces doubles), qui reconnaît un mandat d'une lecture à l'autre avec `role_code`, ou avec `role` pour un mandat sans code. Groupe de provenance `dirigeants` : `dirigeants_source` (`rne` ou `recherche_entreprises`) et `dirigeants_maj_le` ; `source` reçoit la même valeur, gardée pour ses lecteurs ; depuis #534, aucun écran ne la lit. `nationality` et `address` ne sont plus écrites. Un mandat `rne` écrit ferme les mandats actifs des autres sources du SIREN (`recherche_entreprises`, `annuaire`, `inpi`, `inpi_formalites`, `pappers`) : une personne ne figure qu'une fois parmi les mandats actifs.
- **Table des fonctions.** Source : feuille `roleEntreprise` du « Dictionnaire de données juin 2026 » de l'INPI (fichier `inpi_dictionnaire-données-mandataire_06-2026.xlsx`, créé le 2026-05-15, lu le 2026-11-27), publié sur la page « Accès aux API Guichet unique » (`https://www.inpi.fr/ressources/formalites-dentreprises/acces-aux-api-guichet-unique`, lien `https://www.inpi.fr/inpi-block/download-document?id=1928`) ; la classe `BlocPouvoir` y porte `roleEntreprise`. La documentation de l'API formalités du RNE (version 4.0, juin 2025, annexe 1) décrit le même champ de `BlocPouvoir` sans en donner la liste : que le RNE emploie ce référentiel est supposé (même modèle, mêmes codes dans ses exemples). Recopiée en entier, libellés tels quels, dans l'ordre du fichier (`secondRoleEntreprise` porte la même liste) ; le type est fixé ici : `executive` direction, `board` conseils, associés et autres membres, `officer` contrôle et mandats de service, `legal` mandats de justice. Un code que la source ne documente pas n'y entre pas.

  | Code | Libellé | Type |
  |---|---|---|
  | 11 | Membre | board |
  | 13 | Contrôleur de gestion | officer |
  | 14 | Contrôleur des comptes | officer |
  | 23 | Autre associé majoritaire | board |
  | 28 | Gérant et associé indéfiniment et solidairement responsable | executive |
  | 29 | Gérant et associé indéfiniment responsable | executive |
  | 30 | Gérant | executive |
  | 40 | Liquidateur | legal |
  | 41 | Associé unique (qui participe à l’activité EURL) | board |
  | 51 | Président du conseil d’administration | executive |
  | 52 | Président du directoire | executive |
  | 53 | Directeur Général | executive |
  | 55 | Dirigeant à l’étranger d’une personne morale étrangère | executive |
  | 56 | Dirigeant en France d’une personne morale étrangère | executive |
  | 60 | Président du conseil d’administration et directeur général | executive |
  | 61 | Président du conseil de surveillance | board |
  | 63 | Membre du directoire | executive |
  | 64 | Membre du conseil de surveillance | board |
  | 65 | Administrateur | board |
  | 66 | Personne ayant le pouvoir d’engager à titre habituel la société | executive |
  | 67 | Personne ayant le pouvoir d’engager l'établissement | executive |
  | 69 | Directeur général unique de SA à directoire | executive |
  | 70 | Directeur général délégué | executive |
  | 71 | Commissaire aux comptes titulaire | officer |
  | 72 | Commissaire aux comptes suppléant | officer |
  | 73 | Président de SAS | executive |
  | 74 | Associé indéfiniment et solidairement responsable | board |
  | 75 | Associé indéfiniment responsable | board |
  | 76 | Représentant social d’une entreprise personne étrangère sans établissement en France | executive |
  | 77 | Représentant fiscal d’une entreprise étrangère sans établissement en France | officer |
  | 82 | Indivisaire | board |
  | 86 | Exploitant pour le compte de l’indivision | executive |
  | 90 | Personne physique, exploitant en commun | executive |
  | 97 | Mandataire ad hoc | legal |
  | 98 | Administrateur provisoire | legal |
  | 99 | Autre | board |
  | 94 | Membre non salarié participant aux travaux | board |
  | 95 | Associé qui participe à la gestion | board |
  | 96 | Associé non salarié | board |
  | 100 | Repreneur | board |
  | 101 | Entrepreneur | executive |
  | 103 | Suppléant | board |
  | 104 | Personne chargée du contrôle | officer |
  | 105 | Personne décisionnaire désignée | executive |
  | 106 | Comptable | officer |
  | 107 | Héritier indivisaire | board |
  | 108 | Loueur | board |
  | 109 | Mandataire fiscal | officer |
  | 110 | Vice-Président | board |
  | 111 | Vice-Président du Directoire | executive |
  | 120 | Vice-Président du Conseil d'Orientation et de Surveillance | board |
  | 121 | Président du Conseil d'Orientation et de Surveillance | board |
  | 122 | Membre du Conseil d'Orientation et de Surveillance | board |
  | 130 | Associé unique qui récupère le patrimoine | board |
  | 131 | Associé commandité | board |
  | 132 | Associé commanditaire | board |
  | 135 | Administrateurs représentant les salariés | board |
  | 140 | Président de l'EPIC | executive |
  | 150 | Avocat | officer |
  | 231 | Gouverneur | executive |
  | 232 | Premier sous-gouverneur | executive |
  | 233 | Deuxième sous-gouverneur | executive |
  | 234 | Conseiller général | board |
  | 200 | Fiduciaire | officer |
  | 201 | Dirigeant | executive |
  | 202 | Représentant de l'assujetti unique | officer |
  | 203 | Membre bénéficiant d'un mandat général d'administration | executive |
  | 204 | Personne capable d'engager l'entité | executive |
  | 205 | Président | executive |
  | 206 | Directeur | executive |
  | 209 | Secrétaire général | board |
  | 210 | Membre du conseil syndical | board |
  | 211 | Président du conseil syndical | board |
  | 207 | Trésorier | board |
  | 208 | Secrétaire | board |
  | 212 | Personne désignée par les statuts | executive |
  | 213 | Vice-Président du conseil de surveillance | board |
  | 215 | Personne ayant le pouvoir de représenter l’entité | executive |
  | 216 | Trésorier adjoint | board |
  | 217 | Secrétaire adjoint | board |
  | 218 | Membre de l’organe collégial de contrôle | officer |
  | 219 | Président de l’organe collégial de contrôle | officer |
  | 214 | Personne ayant le pouvoir d’engager à titre habituel l’entité | executive |
  | 220 | Auditeur de durabilité | officer |

- **Dirigeant principal** (`Dirigeants\Regles\DirigeantPrincipal`). Le premier mandat actif d'une personne physique (`type` `pp`), dans cet ordre de rangs : (1) président : `73`, `60`, `51`, `52`, `205`, `140` ; (2) gérant : `30`, `28`, `29` ; (3) directeur général : `53`, `69` ; (4) entrepreneur : `101` ; (5) tout autre code de type `executive`. Jamais un mandat de type `board`, `officer` ou `legal` (liquidateur, mandataire ad hoc, administrateur provisoire, commissaire aux comptes), ni un code hors de la table. Dans un même rang : la date d'effet la plus ancienne, une date vide en dernier, puis `id`. Aucun mandat retenu : pas de dirigeant principal.
- **Capital et opposition.** Table `rne_entreprises` : `siren` unique, `company_id`, `capital`, `devise_capital`, `opposition_prospection` (vrai quand `diffusionCommerciale` vaut `false`), groupe `rne` (`rne_source` = `rne`, `rne_maj_le`) ; dates d'essai `rne_introuvable_le` (le RNE ignore le SIREN) et `annuaire_essai_le` (la Recherche d'entreprises ne le rend pas). Un capital à 0 s'écrit vide. `companies.capital` reste écrit, même source, avec son groupe `rne` sur `companies` (`companies.rne_source`, `companies.rne_maj_le`) ; l'opposition n'a pas de colonne sur `companies`.
- **Complément.** La Recherche d'entreprises ne remplit les dirigeants que d'un SIREN sans aucun mandat `rne` ; la tâche de nuit `dirigeants:completer-annuaire` essaie chaque SIREN de `companies` sans mandat du nouveau code (aucun mandat, ou seulement des mandats de l'ancien code, #552), les cibles d'abord ; un passage du RNE qui rend des mandats les remplace en fermant ceux du complément. Exception à l'ADR-011 (« Source et date ») : le complément des dirigeants écrit des lignes entières, reconnues par `dirigeants_source` = `recherche_entreprises`, et ne remplit jamais une colonne d'une ligne `rne` ; aucune colonne `<colonne>_source` ni `<colonne>_maj_le` sur `company_officers`. Un mandat du complément prend le code de la table dont le libellé égale sa qualité (sans casse, accents ni différence entre apostrophes droite et typographique), avec son libellé et son type ; sans égal, `role_code` vide, `role` = la qualité, type `board`. Un SIREN que le RNE ignore (`rne_introuvable_le`) ou que la Recherche d'entreprises ne rend pas (`annuaire_essai_le`) n'est réessayé qu'après 30 jours, comme `rattachements_en_attente.identite_essai_le` (R40).
- **Appels au RNE hors de la chaîne.** La coupure de l'INPI en 401 vers 250 appels, rendue sous une heure (#470), ne tient pas dans un passage de nuit. Exception à l'ADR-011 (« un seul départ planifié ») : `dirigeants:rafraichir-modifies` (par jour d'annonce de modification), `dirigeants:rafraichir-cibles` (par clé) et `comptes:telecharger-bilans-pdf` sont planifiés chacun toutes les heures sur son créneau (un seul à la fois sur une heure, aucun pendant la chaîne de nuit), hors de la chaîne, avec verrou et `->timezone('Europe/Paris')`, chaque passage sous 200 appels. Délais attendus (supposés, à mesurer en #534) : dirigeants des 35592 cibles sans mandat `rne` en environ 30 jours (8 passages de 150 par jour), liste et PDF de toutes les cibles en environ 55 jours (8 passages de 80).
- **Connexion au RNE.** IPv4 forcé et proxy facultatif `config('services.inpi.proxy')` gardés, comme l'ancien connecteur, retiré par #536 (« utile si l'IP du serveur est bloquée par l'INPI ») ; le jeton vit le temps d'un passage, jamais en cache ni en base (R80).
- **Registre.** `bodacc_scan.nom_dirigeant`, `fonction_dirigeant`, `date_naissance_dirigeant` (dirigeant principal) et `capital_social` ont pour source le RNE et pour date `bodacc_scan.inpi_enriched_at`, nom gardé pour ses lecteurs (précédent d'`enriched_at`, ADR-013). `bodacc_scan.devise_capital`, `forme_juridique_inpi`, `nb_etablissements`, `nb_representants`, `inpi_has_bilans_pdf` et `inpi_raw`, comme `companies.forme_juridique_inpi`, `nb_etablissements`, `nb_representants`, `inpi_has_bilans_pdf`, `inpi_raw` et `inpi_enriched_at`, ne sont plus écrites après la bascule (#534) ; leur retrait relève du chantier B1 de leur table.
- **Comptes.** Une ligne de `financial_data` par SIREN et exercice ; un exercice par année de clôture, la clôture la plus tardive gardée (R38), une seule règle pour tous les écrivains, quelle que soit la source de la ligne déjà écrite (`Comptes\Regles\ExerciceDeLAnnee`) : la ligne retenue d'une année est celle de la clôture la plus tardive, une ligne sans clôture après toute ligne datée ; les autres lignes de l'année, écrites par l'ancien code, s'effacent quand un écrivain passe sur l'année, et chaque nuit par `comptes:reprendre-exercices-en-double` pour les années qu'aucune source ne réécrit (#550) ; une clôture plus tardive tient l'année et l'exercice plus ancien n'écrit rien ; une ligne plus ancienne ou sans clôture est reprise, et perd tous les montants de son ancien exercice (`revenue`, `profit`, `ebitda`, `total_assets`, `equity`), de toute source, sources non retenues comprises (`datainfogreffe`, ancien code), avec leurs groupes et compléments, avant de prendre la nouvelle clôture (`ExercicesDesSirens::changerDeCloture()`) ; les autres colonnes de l'ancien code (ratios de Pappers…) ne sont plus écrites. Groupe `compte_resultat` (`revenue`, `profit`, `ebitda` = EBE), source `ratios_bce_inpi` (`compte_resultat_source`, `compte_resultat_maj_le`) ; groupe `bilan` (`total_assets`, `equity`), source `inpi_stock` (`bilan_source`, `bilan_maj_le`) ; complément par colonne `pdf` pour les quatre colonnes que lit la lecture des PDF (`revenue_source` et `revenue_maj_le`, `profit_source` et `profit_maj_le`, `total_assets_source` et `total_assets_maj_le`, `equity_source` et `equity_maj_le`). `fiscal_year` = année de `fiscal_year_end`. Un exercice que seul le PDF d'une cible fait connaître : la lecture des PDF crée sa ligne (`siren`, `company_id`, `fiscal_year_end` = `comptes_pdf.date_cloture`, `fiscal_year`), sous la même règle d'un exercice par année, puis la complète ; une source principale qui écrit ensuite cet exercice reprend ses colonnes (ADR-011, « Source et date »). `debt_ratio`, `solvency_ratio`, `gross_profit` et les autres colonnes de Pappers (`gross_result`, `total_liabilities`, `profitability_ratio`), comme `liquidity_ratio`, `revenue_trend`, `profit_trend`, `employees` et `source_url`, ne sont pas écrites : unité et définition des ratios à fixer avec R39 (lot 8), les lecteurs de la valorisation les comparant à des fractions. Ce point précise l'ADR-014 (§ Conséquences, sept colonnes de Pappers) : `ebitda` reçoit l'EBE du jeu des ratios, les six autres attendent le lot 8. `source` est gardée pour ses lecteurs : source du groupe `compte_resultat`, sinon `bilan`, sinon `pdf`. Une ligne `datainfogreffe` reste jusqu'à ce qu'une source retenue écrive son exercice ; les lignes `inpi` de l'ancien import et tout `total_assets` / `equity` qu'il a écrit sont effacés à la bascule (#534).
- **Effectifs.** Entreprise présente dans `sirene_entreprises` : `companies.tranche_effectif`, `annee_effectif` et `effectifs` (`TrancheEffectif::approxHeadcount()`), groupe `effectifs` (`effectifs_source` = `sirene`, `effectifs_maj_le` = date du fichier) ; absente : valeurs stockées gardées. Table `historique_tranches_effectif` (pièce `Historique`, clé `siren`, valeurs `tranche_effectif` et `annee_effectif`) pour le périmètre suivi. Sens des codes, écrit ici une fois, d'après la documentation de l'API Sirene 3.11 de l'INSEE (« 3.1 - Les variables de l'API Sirene - Unité légale », `https://portail-api.insee.fr/catalog/api/2ba0e549-5587-3ef1-9082-99cd865de66f/doc`, page mise à jour le 2026-11-16, lue le 2026-11-27) : `NN` unité non employeuse ou présumée non employeuse (faute de déclaration reçue) ; `00` aucun salarié au 31 décembre de l'année `annee_effectif`, mais des salariés employés au cours de cette année ; `01` à `53` tranche salariée (`01` 1 ou 2 salariés … `53` 10 000 salariés et plus) ; vide inconnue (l'INSEE écrit `NN` à la place des valeurs vides depuis la version 3.11.79 du 2025-09-22). Une seule année (`annee_effectif`) est présente à la fois dans le répertoire, diffusée deux ans après. `CLAUDE.md`, `METIER.md` et `TrancheEffectif` s'y alignent (#536).
- **Dépôts des comptes.** Famille `dpc` du BODACC, lue jour par jour depuis le 2022-01-01 (`comptes:lire-depots-bodacc`) ; une ligne de `depots_comptes` par annonce (`annonce_id` unique) : `siren`, `company_id`, `date_cloture`, `type_depot`, `confidentialite`, `date_parution`. Comme pour `bodacc_scan` (ADR-012, § Provenance des annonces), une ligne est une donnée publiée, sans groupe `_source` / `_maj_le`.
- **PDF des cibles.** Disque `entreprises` (volume `app_entreprises`, monté sur `app` et `scheduler`, à `www-data`) ; `comptes_pdf` suit chaque bilan : `siren`, `company_id`, `bilan_id` (identifiant du bilan au RNE, unique), `date_cloture`, `etat` (`a_lire`, `lu`, `refuse`, `supprime`). Lecture par l'API des lots de Claude, un plafond de PDF par passage lu en configuration.
- **Fichiers de l'INPI.** Accès vérifié le 2026-11-30 (#535) : serveur `ftp://www.inpi.net/`, FTP sans chiffrement (`AUTH TLS` refusé avant l'identification, port 22 fermé, alors que la page du compte data.inpi.fr l'appelle « Accès SFTP RNE ») ; identifiants propres au serveur, affichés sur cette page (onglet « Accès SFTP RNE »), distincts de ceux de l'API, lus par `config('services.inpi_fichiers.*')` (`INPI_FICHIERS_UTILISATEUR`, `INPI_FICHIERS_MOT_DE_PASSE`). Lu par l'extension curl de PHP, qui sait le FTP : ni paquet de protocole, ni extension ajoutée. Exception à l'ADR-011 (« une seule porte ») : `Porte` passe par Saloon, qui ne parle que le HTTP ; `ClientInpiFichiers` en reprend la limite partagée (`LimiteDebit`, service `inpi_fichiers`), la relance bornée à pause doublée et les échecs (`EchecAppelExterne`, un refus du serveur rendu en 403, une coupure sans statut), sans plafond de pause (trois envois au plus, 15 s d'attente en tout) ni `sansAppels()`, aucun banc de comparaison ne lisant ces stocks. Le dossier racine porte un `readme.txt` et un stock complet par jeu, sans flux quotidien : `stock_RNE_formalites_NIVEAU1_20260304_1400.zip` (15 135 083 838 octets, déposé le 2026-10-19) et `stock_RNE_comptes_annuels_NIVEAU1_20260320_1400.zip` (4 298 343 268 octets, déposé le 2026-03-24) ; le `readme.txt` dit qu'un stock corrigé paraît sous un autre nom (suffixe `_v2`) : un stock se reconnaît à son nom, le plus grand dans l'ordre des noms étant le plus récent, et sa date est celle qu'il porte (`AAAAMMJJ`). Débit mesuré en dev : 50 Mo en 7 s. Chaque archive contient des fichiers `stock_NNNNNN.json`, chacun un tableau JSON : 5000 fiches de 21 à 26 Mo pour les formalités, de la forme de la réponse de l'API v4 (`formality.siren`, `formality.content`), lues par `FicheRne::depuis()` ; environ 11 500 comptes de 80 Mo pour les comptes annuels (`siren`, `deleted`, `bilanSaisi.bilan.identite`, `bilanSaisi.bilan.detail.pages[].liasses[]` de champs `code`, `m1` à `m4`). Un fichier de 80 Mo décodé d'un bloc prend 792 Mo : lecture en flux, fiche par fiche (`halaxa/json-machine`, PHP pur ; 178 Mo et 6,7 s pour ce fichier), entrée par entrée de l'archive, sans extraction. Codes retenus, d'après les liasses fiscales 2050-2051 (complète, `codeTypeBilan` `C`) et 2033-A (simplifiée, `S`), vérifiés sur les 11 190 comptes du premier fichier : total du bilan `CO` colonne `m3` (net de l'exercice) et capitaux propres `DL` colonne `m1` pour la complète ; total `110` colonne `m3` et capitaux propres `142` colonne `m3` pour la simplifiée ; le total de l'actif égale celui du passif (`EE` `m1`, `180` `m3`) pour 10 190 des 10 302 complètes (à un euro près pour les autres) et pour chaque simplifiée. `EE` est le total du passif, `DI` le résultat de l'exercice : jamais lus pour le bilan (l'ancien import prenait `EE` pour le chiffre d'affaires, `DL` pour le total actif et `DI` pour les capitaux propres, #193). Les liasses consolidées (`K`), de banque et d'assurance (`B`, `A`, `AC`), 304 comptes du premier fichier, ne s'écrivent pas : elles décrivent un groupe ou suivent un autre plan. `codeConfidentialite` 0, 2, 3 et 4, que le champ `confidentiality` du même compte nomme « Public », « Partiellement confidentiel », « Publication simplifiee » et « Partiellement confidentiel (RAPCAC) », publient le bilan, qui s'écrit : dans le premier fichier, 2 168 comptes 2 ou 4 et 5 comptes 3, de liasse complète ou simplifiée, en portent les postes ; tout autre code, et un compte `deleted`, n'écrit rien. Cadence : `dirigeants:charger-stock-rne` et `comptes:charger-stock-inpi`, dans la chaîne `nuit` après `procedures:qualifier-entreprises`, listent chaque nuit le dossier (un appel) et ne font rien tant que le stock le plus récent est celui déjà lu ; un stock nouveau est téléchargé sur le disque `entreprises` (fichier `.partiel` renommé quand sa taille égale celle du listage, archive déjà présente à la bonne taille non retéléchargée), lu entrée par entrée, la position (`nom|entrées lues`) posée après chaque entrée, puis supprimé quand toutes sont lues ; tout autre fichier du jeu sur le disque (stock précédent, `.partiel` ou archive d'un passage tué) est supprimé avant le téléchargement et à chaque passage d'un stock déjà lu : deux stocks d'un jeu ne tiennent jamais ensemble sur le disque ; un passage s'arrête après le temps donné par `--minutes` (120 par défaut), le suivant reprend à l'entrée d'après. La nuit d'un stock nouveau, les tâches que `taches:enchainer` range après elles attendent cette lecture : retard accepté, un stock ne paraissant que quelques fois par an. Un JSON coupé en cours d'entrée garde les fiches lues avant la coupure. Au premier chargement en production (2026-11-30), 40 des 1 437 entrées des comptes se terminaient par `},` au lieu de `}]`, la dernière fiche complète (#559 ; mesuré sur l'archive retéléchargée : `stock_000050.json` et `stock_000500.json` donnent 8 552 et 11 482 fiches, autant lues avant l'erreur qu'une fois `]` ajouté) : une virgule finale tient lieu du crochet manquant, sans échec ; une entrée coupée au milieu d'une fiche reste un échec. La devise du capital s'écrit en code ISO à trois lettres : des fiches anciennes du stock des formalités l'écrivent en toutes lettres (« Franc Français », « Francs »), lues `FRF` ; tout autre texte s'écrit vide. Seuls les SIREN du périmètre suivi s'écrivent ; une fiche mal formée est un échec compté qui n'arrête pas la lecture. Les dirigeants d'un SIREN que l'API a relus depuis la date du stock (`rne_entreprises.rne_maj_le` postérieur ou égal) ne sont pas réécrits : le stock est plus ancien que cette lecture ; les autres s'écrivent datés du jour du stock. Le bilan s'écrit par `Comptes\Ecriture\Bilan`, source `inpi_stock`, daté du jour du stock.
- **Bouton des fiches.** Les boutons « Annuaire » et « INPI » deviennent un bouton « Dirigeants » (RNE, puis complément) par la porte `Dirigeants\Portes\DirigeantsDuSiren` ; SIREN absent de `companies` : dirigeants écrits par SIREN, aucune entreprise créée ; SIREN que le RNE et la Recherche d'entreprises ignorent : 404 ; RNE en panne : 503.
- **Chaîne.** Les tâches sans appel au RNE déclarent la chaîne `dirigeants-comptes`, non planifiée, jusqu'à la bascule (#534), qui les range dans la chaîne `nuit` : `dirigeants:rattacher` et `comptes:rattacher` après `identite:creer-entreprises-en-attente`, `effectifs:ecrire-tranches` après `identite:charger-stock-sirene`.
- **Reprise de l'ancien code** (#552). Sur un SIREN qui a un mandat du nouveau code (`rne` ou `recherche_entreprises`), le nouveau code fait foi : tous les mandats de l'ancien code (`annuaire`, `inpi`, `inpi_formalites`, `pappers`) s'effacent, actifs compris. Ils ne sont pas l'historique de la règle 3 de l'ADR-010, qui ne porte que sur les mandats que le nouveau code a lus ; un mandat de l'ancien code encore actif doublerait la personne que le nouveau code écrit. `dirigeants:reprendre-anciens` le fait chaque nuit, dans la chaîne `nuit`, après `dirigeants:rattacher` ; elle passe après `dirigeants:completer-annuaire` sans dépendre de son succès, qu'un seul échec d'entreprise lui ôte. Elle se retire (#555) quand plus aucun mandat de l'ancien code n'est effaçable et que le complément a essayé toutes les entreprises ; restent alors les mandats anciens d'un SIREN que ni le RNE ni la Recherche d'entreprises ne couvrent (mesure M7, `database/audit/mesures-lot7.sql`), dont #555 tranche le sort. Alternative écartée : attendre que le RNE ferme ces mandats (huit passages de 150 fiches par jour : environ 80 jours pour les cibles, plus d'un an pour les autres SIREN, `database/audit/reprise-dirigeants-prod.txt`, section 4).
- **Lecteurs anciens renvoyés.** `is_patrimonial` sur `MAX(revenue)` et le dirigeant de `vendeur_potentiels` en trois `MAX()` (`RebuildVendeurPotentielsCommand`), « Aucun employé » à 5 points (`SizeCriterion`) → lot 8 (#346) ; filtre `effectifs_max` (`CompanyRepository`) → I1 (#201).
- **Réparations.** R31, R34, R35, R36, R38, R40 (Annuaire) et R80 sont tenues par cette décision ; R33 l'est pour les mandats actifs, la fiche qui les liste étant refaite par I2 ; R39 reste au lot 8.

**Alternatives écartées.**
- Périmètre : les seules entreprises de `companies` (125166 vendeurs sur 1119431, MV1 : le lot 8 classerait la plupart des vendeurs sans âge du dirigeant) ; créer l'entreprise de chaque dirigeant ou compte (un million de fiches sans procédure).
- Rattachement : mise en attente dans `rattachements_en_attente` (le lot 5 créerait ces entreprises) ; écriture de `company_id` par `Rattachement` (règle 1 de l'ADR-010 : chaque domaine écrit ses colonnes).
- Dirigeants : une ligne par personne et par source (doublons de R33) ; supprimer les mandats absents d'une fiche relue (historique perdu, R34) ; la table de fonctions de l'ancien code, écrite sans source (`app/Support/RoleDirigeant.php`) ; masquer un code inconnu.
- Dirigeant principal : le premier pouvoir d'une personne physique, quelle que soit sa fonction (R31) ; le dirigeant le plus âgé.
- Appels au RNE : dans la chaîne de nuit (coupure vers 250 appels) ; une tâche par jour à heure fixe (8 fois plus lent).
- Comptes : plusieurs exercices par année (R38) ; les ratios de Pappers recalculés sans définition fixée.
- Effectifs : `effectifs` seul, sans la tranche (`0` confond « non renseigné » et « aucun salarié », #195) ; historique sur les seules entreprises de `companies`.

**Conséquences.** #530 crée colonnes, tables et clés ci-dessus ; #531 écrit les dirigeants, #532 les comptes publiés, les dépôts et les effectifs, #533 les PDF des cibles ; #534 compare, planifie et bascule ; #535 charge les fichiers en masse de l'INPI et écrit ici leur format et leur accès ; #536 retire l'ancien code, rend `siren` `NOT NULL` et passe les ADR-014 et ADR-015 en « livrée ».

---

## ADR-016 · Domaine des scores et de la prédiction de vente

Date : 2026-12-01 · Statut : ✅ livrée par le lot 8 (`gh issue list --label lot:scores-prediction --state all --limit 200`)

**Contexte.** Le lot 8 réécrit dans `app/Domaines/Scores/` ce qui note les entreprises, selon l'ADR-010 et sur les pièces de l'ADR-011 : la population des vendeurs, la marque « fragile », les ventes, le score reprise, le score vendeur et la valorisation. L'ADR-006 garde dans le périmètre vendeur les sociétés de détention qui ont un salarié ou un CA (sa règle de substance, `App\Support\SocietePatrimoniale`) et les montre sur filtre ; la définition du vendeur (`METIER.md`, § Vendeur, validée le 2026-11-04) exclut toute société de détention, de toute taille. L'ancien code retire de la population vendeur les acquéreurs de 2024 et 2025 au lieu des cédants (R11), note à 0 ou à 5 les critères du score vendeur sans donnée (R55), applique un malus sur `liquidity_ratio`, que personne n'écrit (R39), pagine ses passes de nuit par décalage (R41) et réécrit `calculated_at` à chaque mise à jour (R42). Choix de l'utilisateur au cadrage du lot (2026-12-01), appliqués ci-dessous.

**Décision.**
- **Rangement.** `app/Domaines/Scores/` : `Regles/` (règles pures, qui reçoivent leurs données), `Ecriture/` (seul code qui lit et écrit la base, lecture à une date comprise), `Taches/`, `Comparaison/` et `Portes/` (ADR-010).
- **Ventes.** Une entreprise a vendu quand une preuve publiée le dit (`METIER.md`, § Entreprise qui a vendu), datée de sa publication : article de presse (`ma_news`, quatre opérations), jugement qui arrête un plan de cession non suivi de sa résolution (`bodacc_announcements`), vente de fonds dont l'entreprise est le cédant (`bodacc_raw`, `listeprecedentproprietaire`), suivie de sa radiation. Table `ventes`, une ligne par preuve : `siren`, `preuve` (`presse`, `tribunal`, `fonds`), `vendue_le`, `reference` (référence de la preuve). Écrite par `scores:ecrire-ventes`. Elle remplace le « déjà cédé » qui retire les acquéreurs de 2024 et 2025 (R11).
- **Population vendeur** (`METIER.md`, § Vendeur) : en activité, au moins un salarié (tranche d'effectif salariée) ou un CA positif au dernier exercice, hors procédure, hors société de détention de toute taille, hors vente de moins de deux ans. Sources : `sirene_entreprises` (employeurs) et `companies`. Les sociétés de détention restent dans `vendeur_potentiels`, marquées `is_patrimonial = 1`, sans score vendeur. Cette règle remplace la règle d'entrée de l'ADR-006 (détention sans salarié ni CA) et renverse son alternative écartée « ne pas scorer les patrimoniales » : elles ne sont plus scorées ; le drapeau et la règle de détention (`App\Domaines\Scores\Regles\SocieteDeDetention`) restent.
- **Marque « fragile ».** Le domaine `Scores` devient propriétaire de `companies.health_status`, que l'ADR-012 lui annonçait. Il la calcule depuis `procedure_etat` et `procedure_type` (lus ; les procédures les écrivent) et les comptes. Les valeurs écrites pour les écrans restent celles de l'ADR-012 ; `in_difficulty` vaut fragile (plan en cours, perte ou capitaux propres négatifs au dernier exercice connu), `unknown` vaut sans difficulté connue. Groupe de provenance `scores` : `companies.scores_source`, `companies.scores_maj_le`.
- **Signaux lus à une date.** Âge du dirigeant principal, changements de dirigeant, retard de dépôt des comptes, tranche d'effectif et sa baisse, CA et perte, ancienneté, secteur, dissolution amiable, changements de capital et de siège : chaque signal se lit à une date donnée, sans aucune donnée datée après elle. La même lecture sert la mesure, le score et sa vérification.
- **Mesure sur le passé.** `scores:mesurer-signaux` : horizon de 24 mois ; ventes des trois preuves, et résultat à part pour presse et tribunal ; lancée en prod par l'utilisateur. Limites, à lire avec ses résultats : les candidats sont le stock SIRENE d'aujourd'hui et les entreprises de `companies` fermées depuis la date ; une entreprise radiée depuis, absente des deux, n'est pas mesurée, alors qu'une vente de fonds n'est prouvée que par la radiation du cédant : la preuve « fonds » est sous-comptée, d'où le résultat à part pour presse et tribunal. Un exercice de `financial_data` est connu à la date dès sa clôture, faute de date de dépôt : le retard de dépôt y est sous-estimé. Une tranche ou une baisse d'effectif absente de l'historique est un palier « inconnu », jamais « aucun salarié » ; mais pour entrer dans la population, une entreprise sans tranche à la date n'a pas de salarié déclaré et n'entre que par son chiffre d'affaires. L'historique des tranches n'est tenu que depuis le premier fichier SIRENE lu par le lot 7 (fin novembre 2026) : à une date antérieure, la population mesurée se réduit aux entreprises à chiffre d'affaires positif connu. La sortie donne les candidats lus, les exclus par motif et la part des paliers « inconnu » ; #571 tranche sur les chiffres de la prod.
- **Barème du score vendeur.** Proposé par la mesure, validé par l'utilisateur le 2026-12-03 (#572) : section « Barème du score vendeur » ci-dessous. Il retire le critère secteur et les paliers d'âge, et règle R55.
- **Vérification sur le passé.** `scores:verifier-vendeur` : part des entreprises vendues dans les 24 mois parmi les mieux notées, comparée à la population.
- **Score reprise.** Réécrit selon sa définition, sans vérification sur le passé ; mêmes cinq critères et mêmes bornes de niveau (`NiveauOpportunite`) ; effectif lu en tranche (ADR-015 : `00` vaut « aucun employé », 5 points ; tranche vide ou `NN`, que l'INSEE écrit à la place des valeurs vides, vaut « effectifs inconnus », 10 points) ; « aucune raison identifiée » vaut « inconnu » ; `insolvency` et `fraud` sont les raisons graves (#604) ; l'empreinte contient le nombre de mois écoulés depuis le dernier événement, pour que la fraîcheur décroisse (D6) ; le score d'une entreprise qui n'est plus cible est retiré.
- **Valorisation** des cibles et des vendeurs, sur la meilleure base disponible, dans cet ordre : comptes de moins de 24 mois, comptes plus anciens, effectif × secteur. Une seule base, pas de moyenne. Fourchette, base, confiance et date ; « non estimable » seulement sans base. Une entreprise sans difficulté connue (`unknown`, ou santé vide) est valorisée comme saine, sans décote ; un vendeur sans ligne `companies` prend la santé de `MarqueFragile` (perte au dernier exercice clos : fragile) ; « aucune raison identifiée » ne décote pas, la procédure décotant déjà ; aucune borne de la fourchette ne dépasse le plafond de 500 M€ ; une entreprise de `companies` se lit là seule, le stock ne servant qu'aux vendeurs qui n'y sont pas (décisions du 2026-12-03, #604). `debt_ratio` et `liquidity_ratio`, jamais écrits, ne sont plus lus (R39). Aucun bonus des marchés publics (R67) : le lot 9 ne le rend pas (ADR-017). Une valorisation dont l'entreprise sort des cibles et des vendeurs est retirée (R48). Une ligne par SIREN : `company_valuations.siren` est unique, et R51 (unicité de `company_id`) passe à `siren`. `company_id` devient facultatif : rempli quand l'entreprise existe dans `companies`, vide sinon ; aucune entreprise n'est créée ni mise en attente pour un vendeur (ADR-011, « Rattachement » : la mise en attente créerait des centaines de milliers d'entreprises, le stock `sirene_entreprises` portant la plupart des vendeurs).
- **Recalcul au changement.** Chaque ligne des trois tables de scores (`opportunity_scores`, `vendeur_scores`, `company_valuations`) garde l'empreinte de ses entrées (brique `App\Domaines\Commun\Regles\Empreinte`, à créer par le premier ticket du lot qui s'en sert, et qui remplace l'empreinte écrite à part dans `App\Domaines\Identite\Ecriture\Geocodage`). L'empreinte contient la `VERSION` de la règle, incrémentée à chaque changement de règle ou de barème, et toute grandeur qui dépend de la date du calcul, arrondie à son pas : âge du dirigeant en années, ancienneté, mois de retard de dépôt, base des comptes (moins de 24 mois ou plus ancienne), fin des deux ans qui suivent une vente, mois écoulés depuis le dernier événement. Sans cela, un score ne se recalculerait jamais quand le temps seul passe. Une tâche ne recalcule que les lignes dont l'empreinte a changé et retire celles sorties du périmètre ; ses lots se parcourent par clé (R41, règle 4 de l'ADR-010). Plus de passe hebdomadaire `--force` (R52). `ventes` (une ligne par preuve) et `companies.health_status` (daté par `scores_maj_le`) n'ont pas d'empreinte.
- **Table `vendeur_potentiels`.** Modèle `App\Models\VendeurPotentiel`, écrite ligne à ligne avec `vendeur_scores` par `scores:calculer-vendeurs` (`App\Domaines\Scores\Ecriture\Vendeurs`, empreinte comprise), qui retire les SIREN sortis de la population (décision de #573, 2026-12-01). Plus de reconstruction entière : l'ancien `vendeur:rebuild-potentiels` est retiré (#577).
- **Chaîne de nuit.** Dans la chaîne `nuit`, après les dirigeants, les comptes et les effectifs, dans cet ordre : `scores:ecrire-ventes`, `scores:marquer-difficultes` (écrit `health_status` et le groupe `scores`), `scores:valoriser`, `scores:calculer-reprise`, `scores:calculer-vendeurs`. Une génération des clés de cache des scores (`App\Support\CacheKeys`) s'incrémente à chaque écriture ; `vendeur:warm` (modèle des commandes `*:warm` de `CLAUDE.md`, TTL supérieur à l'intervalle de son cron), réchauffe les pages du module Vendeur après la chaîne.
- **Écritures.** `calculated_at` n'a pas de `ON UPDATE CURRENT_TIMESTAMP` (R42) ; la date de création d'un score est gardée à sa mise à jour (R54) ; le bouton « Recalculer » de la fiche vendeur passe par la porte `ScoreDuSiren`, même calcul que la nuit (R53).
- **Propriétaires.** Les colonnes que le domaine écrit sont au tableau des propriétaires (ADR-010) : `ventes`, `opportunity_scores`, `vendeur_scores`, `vendeur_potentiels`, `company_valuations`, `companies.health_status`, `companies.scores_source` et `companies.scores_maj_le`.
- **Fichier des décisions.** `DECISIONS.md` reste un seul fichier au-delà de 400 lignes (règle « Découpage d'un lot » de `CLAUDE.md`) : registre unique, cité par numéro d'ADR ; l'ADR-010 écarte un tableau par domaine.

**Barème du score vendeur.** Validé par l'utilisateur le 2026-12-03 (#572), d'après la mesure du 2026-12-02 (`database/audit/mesures-signaux-prod.txt`, section 3 ; « rapport » : taux de vente des porteurs d'un palier divisé par celui de la population, sur 24 mois). `Regles/ScoreVendeur` le code tel quel (#573) ; tout changement de points, de borne ou de signal incrémente sa `VERSION`.
- **Référence.** Les ventes d'entreprises entières, presse et tribunal (tableau « presse et tribunal seuls ») : les ventes de fonds sont au mieux une cible secondaire (`METIER.md`, § Entreprise qui a vendu), et tirent le tableau « toutes les preuves » vers le commerce et la restauration. Un palier entre au barème si son rapport atteint 1,25 en presse et tribunal, sur au moins 20 ventes, et dépasse 1 sur toutes les preuves ; sinon il vaut 0 point. Les signaux sortis du barème (ci-dessous) n'y entrent par aucun palier, même un palier qui passe ce seuil.
- **Points.** `arrondi(100 × (rapport − 1) / 8,81)`, rapport presse et tribunal ; 8,81 est la somme des (rapport − 1) des paliers les plus forts de chaque signal, d'où un total de 100. Les points s'additionnent :

  | Signal, lu à la date du calcul | Palier | Rapport presse et tribunal / toutes preuves | Points |
  |---|---|---|---|
  | Changement de capital publié (24 mois) | oui | 3,40 / 1,94 | 27 |
  | Changements de dirigeant publiés (24 mois) | 2 ou plus | 3,07 / 2,36 | 23 |
  | | 1 | 1,75 / 1,43 | 9 |
  | Chiffre d'affaires du dernier exercice | 2 M€ ou plus | 2,74 et 2,72 / 1,51 et 1,50 | 20 |
  | Résultat du dernier exercice | perte | 2,30 / 1,64 | 15 |
  | Changement de siège publié (24 mois) | oui | 1,71 / 1,30 | 8 |
  | Ancienneté | 20 ans ou plus | 1,59 / 1,20 | 7 |

  Paliers à 0 point : aucun changement de dirigeant (0,75 / 0,84), CA sous 500 k€ (0,22 / 0,75) et de 500 k€ à 2 M€ (1,20 / 1,11), bénéfice (0,60 / 0,80), moins de 20 ans (0,49 à 0,83 / 0,77 à 0,98).
- **Sortis du barème**, lus et montrés par les écrans sans donner de points :
  - Secteur : son effet s'inverse d'une preuve à l'autre (débits de boissons 0,88 / 2,76, finance et assurance 0,26 / 2,14, restauration rapide 0,21 / 1,34, hôtellerie 0,37 / 1,34), et 19 secteurs sur 25 ont moins de 20 ventes presse et tribunal. L'industrie (2,93 / 1,49), seul secteur qui passe le seuil, sort avec le critère entier, choix de l'utilisateur.
  - Âge du dirigeant : non mesurable sur le passé, aucun mandat RNE n'étant daté de sa nomination (section 4 de la mesure, #592) ; ses anciens paliers venaient des ventes de fonds, et son palier de 60 à 69 ans (1,26 / 1,02) se lit sur le dirigeant d'aujourd'hui. Il se remesure quand ces dates existent.
  - Retard de dépôt des comptes : un retard vend moins que la moyenne (0,65 à 0,82 / 0,76 à 0,91), des comptes à jour à peine plus (1,23 / 1,12).
  - Dissolution amiable : 0 vente presse et tribunal, 0,49 sur toutes preuves.
  - Effectif et sa baisse : non mesurables, l'historique des tranches commence le 2026-11-01 ; ils se mesurent quand il couvre 24 mois.
- **Signal sans donnée (R55).** Chiffre d'affaires, résultat ou ancienneté inconnus valent « inconnu » : 0 point, sans être comptés comme absence du signal. Les changements publiés au BODACC ne sont jamais inconnus (BODACC lu depuis le 2022-01-02). La confiance dit la part des 100 points dont le signal est connu : 100 `high`, 60 ou plus `medium` (CA et résultat inconnus : 65), en dessous `low`.
- **Annonce de mise en vente** : montrée sans point depuis le 2026-12-06 (#630, `VERSION` 2). Le bonus d'origine (+45 pour une annonce active du JAL ou du Greffe, +25 pour une autre) est retiré : l'étude des sources d'annonces (#628, ADR-017) montre que ces deux sites ne publient que des ventes de fonds et des dissolutions, et Transentreprise, seule source gardée, publie des offres anonymes, rattachées à aucune entreprise. Un bonus pour une offre de reprise en cours, borné à 180 jours, se rediscute une fois les offres rassemblées. Note finale plafonnée à 100.
- **Niveaux** : `tres_probable` dès 45 (le changement de capital et un autre signal fort, ou trois signaux), `probable` dès 25, `possible` dès 10, `faible` en dessous. `scores:verifier-vendeur` mesure la part des vendues par niveau ; une borne déplacée l'est ici d'abord. Un libellé qui cite une borne (`AdminStatusService`, « très probable (≥70) ») la lit de `ScoreVendeur` à la bascule (#576).

**Alternatives écartées.**
- Barème vendeur gardé tel quel : posé sans mesure, notes des critères sans donnée comprises (R55).
- Référence sur toutes les preuves : les ventes de fonds, trois ventes sur quatre, en décideraient.
- Critère secteur gardé, ou paliers d'âge en bonus (60 à 69 ans) : aucun effet mesuré stable ; l'utilisateur n'a pas retenu de bonus d'âge.
- Note normalisée sur les seuls signaux connus : une entreprise sans comptes serait notée sur ses seuls signaux publiés, et monterait au-dessus de celles dont les comptes sont connus.
- Valorisation par moyenne des méthodes : une base faible tire une base forte.
- Recalcul complet chaque nuit : 2,4 millions d'employeurs en dev.
- Colonne neuve pour la marque fragile : deux colonnes d'état pour les écrans.
- Sociétés de détention retirées de `vendeur_potentiels` : le filtre des écrans serait vidé.

**Conséquences.** Le lot 8 écrit `app/Domaines/Scores/` et les colonnes ci-dessus ; #572 écrit le barème du score vendeur. Une colonne que les tickets suivants ajoutent (la base et la date de la valorisation, par exemple) entre au tableau des propriétaires avant son code. L'ancien code des scores sort à la bascule du lot, et `health_status` cesse alors d'être écrit par les procédures. Les sociétés de détention gardent leur place dans `vendeur_potentiels` sans score vendeur : le filtre « inclure les patrimoniales » des écrans les montre sans note, et leur tri sur la note les met en fin ; la phase I décide de leur affichage.

---

## ADR-017 · Domaines des sources secondaires

Date : 2026-12-04 · Statut : ⏳ décidée, construite par le lot 9 (`gh issue list --label lot:sources-secondaires --state all --limit 200`)

**Contexte.** Le lot 9 réécrit, selon l'ADR-010 et sur les pièces de l'ADR-011, le code qui remplit trois tables : `public_contracts` (marchés publics), `ma_news` (articles de presse sur les opérations d'entreprises) et `listings` (annonces de cession d'entreprises). L'ADR-010 laissait au lot 9 le nom de leur dossier. L'audit de ces tables (`database/audit/reparations.md`) attribue à leur ancien code des défauts de rattachement (SIREN de l'acquéreur pris pour celui du cédant, R69), de reprise (lots de presse en échec devenus des résultats neutres, R75 ; rotations qui ne revoient jamais les mêmes lignes, R71 ; recherche des SIREN arrêtée par les refus de l'Annuaire des entreprises, R86) et de règle (marchés en double ou sans fin, R65 à R67 ; géocodage hors du département, R72 ; Corse absente des cartes, R73). L'ancien code n'était gardé que « si le module est gardé » (#200). Choix de l'utilisateur au cadrage du lot (2026-12-04), appliqués ci-dessous : presse et annonces gardées ; les sources d'annonces, gratuites et payantes, sont étudiées avant leur relevé, et l'étude décide du bonus du score vendeur (#628) ; le bonus des marchés publics dans la valorisation n'est pas rendu, les marchés s'affichant sur la fiche ; les données de secteur sont étudiées sans code (#633) ; aucune purge d'anciennes données dans le lot, #634 note celles qui ne servent plus pour le nettoyage d'avant le lot 10 (#549, #348).

**Décision.**
- **Rangement.** Trois domaines : `app/Domaines/MarchesPublics/` (`public_contracts`), `app/Domaines/Presse/` (`ma_news`) et `app/Domaines/MisesEnVente/` (`listings`). Chacun a `Regles/`, `Ecriture/` et `Taches/` ; la presse et les annonces ont aussi `Comparaison/` (ADR-010, ADR-011), les marchés publics se remplaçant par échange de table (ci-dessous).
- **Marchés publics.** Import hebdomadaire `marches:importer` du fichier consolidé des DECP de data.gouv.fr (`.csv.gz`), par la porte. La table jumelle se remplit, puis remplace la table : un marché absent du dernier fichier disparaît (R65). Une ligne par marché et par titulaire `(uid, siren)`, avec le montant, la durée et l'objet de la dernière modification, et la date de notification de la première ligne qui en porte une (R66). Seuls les SIREN de `companies` non supprimées sont gardés, comme aujourd'hui : exception à la règle de rattachement de l'ADR-011, qui garderait les entreprises retirées et mettrait en attente un SIREN sans entreprise ; un titulaire sans entreprise est ignoré, sans mise en attente, pour ne pas créer une entreprise par titulaire de marché. Les bornes de #626 s'appliquent. Aucun bonus de valorisation : R67 est sans objet.
- **Presse.** Collecte des flux RSS, analyse par lots chez Claude, SIREN de la cible trouvé par le nom. Un lot en échec est repris, jamais neutralisé (R75). Un titre déjà présent n'entre pas. Un article publié longtemps avant sa collecte reste : c'est une preuve de vente datée de sa publication (ADR-016) ; son affichage comme veille revient à la phase I (R76). Une recherche de SIREN interrompue par une panne reprend au passage suivant, sans repayer Claude (R86, #521).
- **Annonces.** Les sources et les rubriques sont fixées par l'étude de #628 ; Transentreprise est relevé dans tous les cas. L'étude (décision du 2026-12-06) ne garde que Transentreprise : le JAL (annonces-legales.fr) et le Greffe (lelegaliste.fr) ne publient aucune entreprise entière à vendre, la loi ne faisant publier une vente de parts qu'après coup ; sur 212 annonces lues dans leurs 23 rubriques, aucune offre de reprise et 6 % de PME. Les 571 annonces JAL et Greffe relevées en dev du 2025-07-12 au 2026-12-02 sont toutes des ventes de fonds ou des dissolutions amiables (compte du 2026-12-06, #630). Le contrôle passe inactive une annonce d'une source qui n'est plus relevée. Les offres de reprise (Actify, déjà relevé par les procédures ; Les Echos et les sites des administrateurs) se rassemblent hors de `listings`, dans un ticket à part ; la continuation de l'activité malgré les pertes, signal de difficulté absent du BODACC, est #646. Les annonces Transentreprise sont anonymes : aucune n'est rattachée à une entreprise, et le bonus « annonce » du score vendeur est retiré (choix du 2026-12-06, #630). Le SIREN est celui du cédant, jamais celui de l'acquéreur (R69). Le motif de cession se lit dans l'annonce, non dans la page entière (R70). Le contrôle des annonces tourne en rotation, les moins récemment contrôlées d'abord (R71, #519) ; aucun rattachement, les offres relevées étant anonymes. Un géocodage hors du département de l'annonce est rejeté (R72). Le département s'écrit sous les clés des cartes (R73, écriture ; les comptes des écrans sont refaits par la phase I, I1 et I4). Le bonus du score vendeur suit #628 (R74) : retiré (ADR-016, « Barème du score vendeur »).
- **Règles communes.** Le SIREN par le nom est une règle unique de `app/Domaines/Commun/`, tirée de `Procedures\Regles\RattachementOffre` : nom normalisé, formes juridiques retirées, un seul candidat, sinon aucun ; candidats pris dans le stock `sirene_entreprises` au code postal, sinon dans la Recherche d'entreprises par la porte. Le département s'écrit par `Identite\Regles\Departement`, étendue à un département écrit en toutes lettres. Les flux RSS passent par la porte (`Commun\AppelsExternes\Flux`). La règle du nom, l'extension de `Departement` et `Flux` n'existent pas encore : #625 les crée.
- **Cessions de fonds de `bodacc_scan`** (question de #348). Elles sont gardées : ce sont la preuve de vente « fonds » du score (ADR-016, `Scores\Ecriture\Ventes`). Leur volume se mesure avant le lot 10 (#549).
- **Tables de l'ancien lecteur du BODACC.** `scan_histories`, `bodacc_scan_jobs` et `bodacc_sync_queue` sont supprimées (#624) : plus aucun code ne les écrit.
- **Propriétaires.** Les colonnes des trois tables sont au tableau des propriétaires (ADR-010), chacune avec sa source. Une colonne qu'un ticket suivant ajoute entre au tableau dans ce ticket, avant son code.

**Alternatives écartées.**
- Retirer la presse : le score perdrait une preuve de vente.
- Retirer les annonces : le bonus « annonce » du score vendeur disparaîtrait sans étude.
- Rendre le bonus des marchés publics dans la valorisation : choix de l'utilisateur, les marchés restent affichés sur la fiche.
- Un seul domaine « sources secondaires » : trois tables sans règle commune, écrites par trois tâches distinctes.

**Conséquences.** #625 pose le socle commun, #626 écrit les marchés publics, #627 et #630 la presse et les annonces ; #629 et #631 les basculent après comparaison en prod ; #632 retire l'ancien code de la presse et des annonces à leur bascule ; les écrans restent inchangés jusqu'à la phase I. #634 passe l'ADR en « livrée » et donne aux réparations du lot leur sort « faite ».
