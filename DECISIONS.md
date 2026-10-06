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

- suivi d'une tâche longue : l'avancement d'un import CSV (`CsvImport.tsx`, `/csv/import/{id}/status`) ;
- widget autonome : les statistiques de `ModuleCessions/Guide.tsx`, le statut des services d'`Admin.tsx` ;
- action ponctuelle de l'utilisateur (`POST`, `PATCH`, `DELETE`) : favoris et notes, enrichissement à
  la demande, ajout d'une entreprise, import CSV ;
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
- `/presentation`, aujourd'hui redirigée vers `/guide`, deviendrait publique ; `/admin` demanderait
  un middleware d'administration, qui n'existe pas.

---

## ADR-003 · Scan BODACC : table de staging plutôt que collecte en mémoire

Date : 2026-04-06 · Statut : ✅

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

**Conséquences.** Mémoire constante quel que soit le volume. Les SIREN `failed` restent en table
pour analyse ; l'avancement d'un scan se lit en SQL
(`SELECT status, COUNT(*) FROM bodacc_sync_queue WHERE scan_history_id = … GROUP BY status`).
`--limit` borne la phase 2. L'ancien chemin en mémoire, `scanRecentProcedures()`, n'a plus pour
appelant que `ScanBodaccProceduresJob`.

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

Date : 2026-08-17 · Statut : ✅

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
filtres : une ligne stockée se recalcule depuis son code NAF (`naf:recompute-familles`).
