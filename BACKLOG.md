# Backlog

- Un problème connu tient en une ligne, avec sa commande ou sa preuve. Il est rangé sous le ticket
  qui le corrige.
- Un ticket livré est coché dans le suivi ; ses lignes sortent dans son commit. Le récit est dans
  `git log`.
- Un ticket se lance depuis son issue GitHub : `/ticket <numéro>`.

---

# Partie 1 — Plan de refonte

## Ligne directrice

**Cimeo est un outil interne de prospection : il dit à l'équipe qui contacter, pourquoi, et qui appeler.**

- Population A : entreprises en procédure collective. Contact : administrateur ou liquidateur.
- Population B : entreprises saines susceptibles d'être cédées. Contact : le dirigeant.
- Le reste (secteur, carte, presse) sert à comprendre ou à prioriser ces deux listes, ou sort.

Écrans cibles : une liste de prospection (A + B), la fiche entreprise, une page Secteur. La carte est
une vue de la liste. On garde le moteur de données (imports, crons) et la base ; l'interface est
reconstruite dans la même app, les anciennes pages s'éteignent à la fin.

Ordre des phases imposé ; dans une phase, l'ordre est conseillé. Ordre complet, décidé le
2026-10-06 : R (filet de sécurité) → 1 (supprimer) → T (tests) → 2 (données) → 3 (base) →
4 (interface) → 5 (recherche IA).

Phase R (filet de sécurité) : issues `phase:r`, à finir avant la phase 1. Ses compléments R3 et R4
sont ci-dessous, à planifier.

## Suivi

Taille : lignes du diff, fichiers supprimés entièrement exclus. Phases D, B et I : nature, taille et
mode fixés au plan de chaque phase.

| Ticket | Objet | État | Commits | Nature | Taille | Mode |
|---|---|---|---|---|---|---|
| S1 | Supprimer guides, présentation, documentation ; corriger le README | ☐ | | mécanique | ~40 | auto |
| S2 | Supprimer la page d'import CSV RCS | ☐ | | mécanique | ~30 | auto |
| S3a | Supprimer le module Acheteur et les pages orphelines | ☐ | | mécanique | ~30 | auto |
| S3b | Supprimer le code mort | ☐ | | mécanique | ~200 | auto |
| S4 | Supprimer Acheteurs actifs | ☐ | | mécanique | ~20 | auto |
| S5 | Supprimer les tables de sauvegarde | ☐ | | mécanique | ~15 | auto |
| R3 | Revue complète de Docker, dev et prod | ☐ | |
| R4 | Ordre des déploiements | ☐ | |
| T1 | Plan de couverture des tests | ☐ | |
| D1 | Audit de la base, table par table (lecture seule) | ☐ | |
| D2 | Comptes annuels justes | ☐ | |
| D3 | Dirigeants et âge | ☐ | |
| D4 | Effectifs | ☐ | |
| D5 | Identité et géographie | ☐ | |
| D6 | Fraîcheur des scores et des crons | ☐ | |
| D7 | Critère secteur recalculé sur le parc | ☐ | |
| D8 | Contact judiciaire extrait du BODACC | ☐ | |
| B1 | Refonte de la base selon l'audit D1 | ☐ | |
| I0 | Revue des modules, puis uniformisation du front | ☐ | |
| I1 | Liste de prospection | ☐ | |
| I2 | Fiche entreprise | ☐ | |
| I3 | Page Secteur | ☐ | |
| I4 | Extinction des anciennes pages | ☐ | |
| IA0 | Veille technique sur l'IA (utilisateur) | ☐ | |
| IA1 | Question en langage naturel traduite en filtres | ☐ | |
| IA2 | Recherche par le sens dans les textes | ☐ | |

## Phase R — compléments à planifier

### R3 — Revue complète de Docker, dev et prod

Jamais revu en entier, seulement corrigé au fil de l'eau. Images, compose, nginx, réglages PHP,
utilisateurs, secrets, santé des conteneurs. Points déjà connus :

- Un seul worker de queue et `upload_max_filesize 200M`, justifiés par l'import CSV que S2 supprime — `git grep -n "l'import CSV" -- docker-compose.yml docker-compose.prod.yml docker/Dockerfile.prod`
- `memory_limit 512M`, justifié par la page Acquéreurs que S4a supprime — `grep -n -i 'acqu' docker/Dockerfile.prod`

### R4 — Ordre des déploiements

- `ci.yml` n'a pas de `concurrency` : deux CI de push sur `main` finissent dans le désordre, et la plus ancienne remplace dans la file de `deploy.yml` le déploiement en attente du commit plus récent, qui reste non déployé jusqu'à une relance — `grep -c concurrency .github/workflows/ci.yml` (0)

## Phase 1 — Supprimer

Réduit la surface ; plusieurs problèmes connus tombent avec les pages.

### S1 — Guides, présentation, documentation

`Guide.tsx`, `ModuleVendeur/Guide.tsx`, `ModuleCessions/Guide.tsx`, `Presentation.tsx`,
`Documentation.tsx`, leurs routes et leurs entrées de sidebar ; la ligne `/guide` du `README.md`.

- Le guide du Module Cessions compte sur `BodaccScan2025` (scope `scan_year = 2025`) : total, enrichissement et date de dernière synchro restent figés sur 2025 — `git grep -n 'BodaccScan2025::' -- app/Http/Controllers/ModuleCessions/StatsController.php`
- `README.md` renvoie à `CLAUDE.md` §7 et §3-4, sections disparues avec la réécriture de la racine, et présente encore `CLAUDE.md` comme guide « commandes, crons, état du projet » — `grep -n 'CLAUDE.md' README.md; grep -n '^## ' CLAUDE.md`
- `README.md` installe par `docker-compose` (au lieu de `docker compose`) et lance `npm` dans `app`, dont l'image n'a pas Node — `grep -n -e 'docker-compose' -e 'npm' README.md; grep -c npm docker/Dockerfile` (0)
- `README.md` annonce MySQL 5.7 et PHP 8.3, et des chiffres figés en juin 2026 — `grep -n -e '5\.7' -e '8\.3' -e 'juin 2026' README.md; grep -n -e 'image: mysql' docker-compose.yml; grep -n '^FROM' docker/Dockerfile`

### S2 — Import CSV RCS

Page, contrôleur, routes, job d'import et entrée de sidebar (`route()` lève une exception sur une
route retirée). Les tables `rcs_changes_2025` et `csv_imports` (clé étrangère `import_batch_id`)
restent : le Tableau Entreprises et la fiche cession des Cessions, et le statut admin, lisent encore
`rcs_changes_2025` ; elles tombent avec l'extinction des pages Cessions (I4) —
`git grep -n 'rcs_changes_2025' -- app ':!app/Jobs' ':!app/Models'`.

- `CsvImport.tsx` charge l'historique des imports par `fetch` au montage : seul le suivi d'un import relève de l'exception de l'ADR-001 — `grep -n 'csv/history' resources/js/pages/ModuleCessions/CsvImport.tsx`

### S3a — Module Acheteur, pages orphelines

- Module Acheteur : son entrée du rail et ses trois items « bientôt », sans page — `grep -n -e "'acheteur'" -e acheteurItems resources/js/layouts/app-sidebar-layout.tsx`
- `pages/Opportunites.tsx` n'est rendue par aucun contrôleur — `git grep -n "'Opportunites'" -- app routes` (vide)

### S3b — Code mort

- Code et dépendances morts : `resources/js/ziggy.js` (importé par personne), `app/Console/Kernel.php` (lié nulle part), `routes/inpi.php` (require commenté), SSR activé sans `resources/js/ssr.tsx`, `@headlessui/react` et `input-otp` inutilisés, `LoadingSpinner` (importé par personne) — `git grep -n 'ziggy\.js' -- resources/js vite.config.ts tsconfig.json ':!*.md'` (vide), `grep -n "'enabled'" config/inertia.php`, `git grep -l -e '@headlessui' -e 'input-otp' -- resources/js` (vide), `git grep -l LoadingSpinner -- resources/js ':!*.md'` (sa seule définition)
- `ScanBodaccProceduresJob` n'est lancé nulle part — `git grep -n ScanBodaccProceduresJob -- '*.php'` (seule sa déclaration)
- `docker/nginx/active_slot.conf` n'est lu par aucune configuration nginx ni par `deploy.sh` — `git grep -n active_slot -- ':!*.md'` (vide)
- Composants importés par personne : `components/ui/sidebar.tsx`, `common/SearchBar.tsx`, `common/ThemeSelector.tsx`, `dashboard/RecentScansList.tsx`, `dashboard/StatsCardsGrid.tsx` — `git grep -n 'ui/sidebar' -- resources/js` (vide), `git grep -l -e SearchBar -e ThemeSelector -e RecentScansList -e StatsCardsGrid -- resources/js` (leurs seules définitions)
- `public/logo.svg` n'est cité nulle part (le logo affiché est `CimeoLogo.tsx`) — `git grep -n 'logo\.svg' -- ':!*.md'` (vide)
- `docker/nginx/conf.d/default.conf` ne contient que des commentaires et n'est monté ni copié nulle part — `git grep -n 'docker/nginx/conf\.d' -- ':!*.md'` (vide), `grep -v '^#' docker/nginx/conf.d/default.conf | grep -v '^\s*$'` (vide)

### S4 — Acheteurs actifs

Page, route, entrée de sidebar, `vendeur:warm-acquereurs` et son cron.

### S5 — Tables de sauvegarde

`vendeur_scores_avant_force`, `naf_format_migration_backup`. Les tables vides relèvent de D1.

## Phase T — Tests

Après la phase 1 : rien à tester dans le code supprimé. Avant la phase 2 : les tests protègent les
corrections de données.

### T1 — Plan de couverture

Lister ce qui reste après la phase 1 sans test (commandes d'import, scoring, repositories,
services), classer par risque (donnée fausse à l'écran, donnée perdue), et retenir les tests
pertinents, un ticket par zone. La liste est validée par l'utilisateur avant tout test écrit.
Point de départ : `ls tests/Feature tests/Unit`. Les tests front relèvent de la phase 4.

## Phase 2 — Données

Le cœur du plan. D1 d'abord, puis le point « réponse INSEE hors 2xx » de D5 : il crée une ligne
vide à chaque erreur, la corruption continue tant qu'il n'est pas corrigé. D2 à D8 ensuite, dans
l'ordre.

### D1 — Audit de la base (lecture seule)

Pour chaque table : rôle, commandes qui l'écrivent, pages qui la lisent, volume, couverture des
colonnes utiles, fiabilité, verdict (garder, fusionner, supprimer). Chiffres pris sur la prod.
Points déjà connus : `bodacc_scan` (9 Go de JSON brut), doublon possible avec
`bodacc_announcements`, `enrichment_logs` sans purge. Pour chaque table vide (`company_documents`,
`data_coverage_stats`, `saved_searches`, `sirene_sieges`, `sirene_unites_stage`) : qui l'écrit, qui
la lit, en prod aussi, avant de trancher. Population A : mesurer si les procédures collectives
sont complètes et à jour, ce qu'aucun ticket ne vérifie. Rendu : `audit-base.md`, qui nourrit B1.

### D2 — Comptes annuels justes

Puis réimport, et mesure : part des sociétés avec comptes publiés, part confidentielle. Les sources
payantes ne s'étudient qu'après cette mesure.

- `inpi:import-comptes` lit de mauvais codes de liasse : `EE` (total du passif) est stocké comme chiffre d'affaires, `DL` (capitaux propres) comme total actif, `DI` (résultat) comme capitaux propres ; le CA est `FL` (liasse complète) ou `210`+`214`+`218` (simplifiée). Constaté le 28/09/2026 sur 3 sociétés en recoupant l'API INPI : 43 514 lignes `financial_data` (source `inpi`, 11 324 sociétés) portent un faux CA — `grep -n "private const CODE_" app/Console/Commands/ImportInpiComptesCommand.php`
- `financial_data` : les imports INPI et DataInfogreffe font un `upsert` sur `(company_id, fiscal_year, source)` alors que l'index unique est `(company_id, fiscal_year_end)` : une source écrase l'autre pour un même exercice — `grep -n "'company_id', 'fiscal_year" app/Console/Commands/Import*.php database/migrations/2025_12_07_120000_create_financial_data_table.php`
- `enrich:infogreffe` échoue sur toute entreprise : l'API v1 `data.infogreffe.fr` (dataset `comptes-annuels`) répond 404 (343/424 appels le 25/09/2026, le reste en cURL 7), et le catalogue ouvert `opendata.datainfogreffe.fr` ne publie plus les chiffres clés — `grep -n "return '" app/Http/Integrations/Infogreffe/InfogreffeConnector.php app/Http/Integrations/Infogreffe/Requests/GetComptesAnnuelsRequest.php`
- `is_patrimonial` est calculé sur `MAX(revenue)` de tous les exercices, alors que `SocietePatrimoniale::sqlFlag()` attend le dernier CA connu (lu, non reproduit) — `grep -n 'MAX(revenue) AS dernier_ca' app/Console/Commands/RebuildVendeurPotentielsCommand.php; grep -n 'dernier CA connu' app/Support/SocietePatrimoniale.php`

### D3 — Dirigeants et âge

Mesurer la couverture de l'âge avant et après.

- `RoleDirigeant::CODES` traduit mal les codes INPI : croisés avec l'Annuaire sur 423 sociétés (25/09/2026), `30` est « Gérant » (220/221), pas « Président » ; `40` est « Liquidateur », pas « Directeur Général » ; `73` (« Président de SAS », 175/177) et `53` (« Directeur Général ») sont masqués — `grep -n "=> '" app/Support/RoleDirigeant.php`
- `companies:enrich-inpi` lit la date de naissance du dirigeant (`parseCompanyData`) mais ne l'écrit pas dans `company_officers.birth_date` : l'âge des sociétés enrichies par l'API reste inconnu à l'écran — `grep -n -A12 'CompanyOfficer::updateOrCreate' app/Services/InpiEnrichmentService.php`
- `vendeur_potentiels` : nom, date de naissance et fonction du dirigeant sont trois `MAX()` indépendants ; pour une entreprise qui a changé de dirigeant, ils peuvent venir de deux personnes (lu, non mesuré) — `grep -n -e 'MAX(m.date_naissance_dirigeant)' -e 'MAX(m.nom_dirigeant)' -e 'MAX(m.fonction_dirigeant)' app/Console/Commands/RebuildVendeurPotentielsCommand.php`
- Le cron `bodacc:enrich-inpi` passe un `--session-size` supérieur au seuil de blocage INPI documenté dans la commande : la pause n'arrive qu'après le blocage — `grep -n 'session-size=' bootstrap/app.php; grep -n -A2 'coupure nette' app/Console/Commands/EnrichBodaccInpiCommand.php`

### D4 — Effectifs

- `InseeDto` caste le code de tranche INSEE en entier, qui finit dans `companies.effectifs` ; `TrancheEffectif` annonce un correctif « traité à part » qu'aucun ticket ne porte — `grep -n 'trancheEffectifsUniteLegale' app/DTO/Insee/InseeDto.php; grep -n 'traité à part' app/Support/TrancheEffectif.php`
- `CompanyRepository` : un `effectifs_max` seul garde les lignes `effectifs = 0` (non renseigné), contrairement aux repositories Vendeur et Sirene et au commentaire voisin — `grep -n -A1 "'effectifs_max'))" app/Repository/CompanyRepository.php`
- Score Reprise : `effectifs = 0` (non renseigné) noté « Aucun employé » à 5 pts, sous « Effectifs inconnus » (10 pts) — `grep -n "effectifs === 0" app/Services/Scoring/Criteria/SizeCriterion.php`

### D5 — Identité et géographie

- Une réponse INSEE hors 2xx crée une ligne `companies` à `siren=''` : `InseeService::fetch()` ne teste pas le statut, `InseeDto` retombe sur une chaîne vide et `upsertFromDto` l'écrit — `grep -n -A3 'connector->send' app/Services/Insee/InseeService.php` puis `SELECT COUNT(*) FROM companies WHERE siren = ''`
- Ré-ajouter un SIREN retiré (soft delete) : `CompanyLookupController::add` cherche sans `withTrashed()` puis appelle `Company::create`, qui heurte l'index unique `siren` (lu, non reproduit) — `grep -nF -e "Company::where('siren', \$siren)->first()" -e 'Company::create([' app/Http/Controllers/Company/CompanyLookupController.php`
- `LEFT(code_postal, 2)` et `SUBSTRING(postal_code, 1, 2)` regroupent tous les DOM sous « 97 », clé que les cartes ignorent : agrégats Cessions et Vendeur, carte Analytics, liste des départements de `/entreprise`, et côté front la colonne département de `CompanyTable` — `git grep -n -E "(LEFT|SUBSTRING)\((companies\.)?(code_postal|postal_code), ?(1, )?2\) (AS|as) dep" -- app/Repository; grep -n 'postal_code?.substring(0, 2)' resources/js/components/entreprises/CompanyTable.tsx`

### D6 — Fraîcheur des scores et des crons

- Listes d'années écrites en dur, sans l'année courante (sélecteurs, validations, fenêtres du scoring vendeur) — `git grep -nE -e '\[\s*(0, )?202[0-9], 202[0-9]' -e 'IN \(202[0-9], 202[0-9]' -- app resources/js ':!*.md'`
- `scoring:calculate` n'a aucune passe `--force` alors que `TimelineCriterion` dépend de `now()` : le critère fraîcheur d'un score stocké ne décroît jamais — `grep -n "command('scoring:calculate" bootstrap/app.php; grep -n 'now()' app/Services/Scoring/Criteria/TimelineCriterion.php`
- `listings:resolve-sirens` et `bodacc:sync-vendeurs` écrivent `vendeur_scores` sans la clé `types_signaux` : le critère rend 0 point jusqu'à la passe `--force` hebdomadaire — `git grep -c 'AS types_signaux' -- app/Console/Commands/ResolveListingSirensCommand.php app/Console/Commands/SyncVendeursToCompaniesCommand.php` (vide)
- `bodacc:enrich-sirene` a `--delay=200` par défaut, sous le rythme que l'API SIRENE tolère (les crons passent 2000) — `grep -n '{--delay=' app/Console/Commands/EnrichBodaccSireneCommand.php`
- Le scheduler local ne tourne pas : service déclaré, conteneur absent — `grep -n 'schedule:work' docker-compose.yml` puis `docker compose ps -a scheduler` (vide)
- Commentaires faux sur les TTL : « ≥ 3× l'intervalle » et « 26 h ≥ 2× » face à des TTL de 26 h pour des crons quotidiens — `git grep -n -e '= 93600;' -e '26 h ≥ 2×' -e 'doit valoir ≥ 3×' -- app ':!*.md'`

### D7 — Critère secteur recalculé sur le parc

`SecteurCessionCriterion` est dérivé des cessions de fonds (biais commerce et restauration). Le
recalculer sur une mesure qui ne dépend pas du SIREN de l'acquéreur, ou le retirer du score.

- À confirmer avec l'utilisateur : le critère âge note par paliers fixes, posés sans mesure sur des cessions réelles (constat du 29/09/2026) ; le revoir avec le secteur, ou le garder — `grep -n "'score' =>" app/Services/Scoring/Criteria/Vendeur/AgeDirigeantCriterion.php`

### D8 — Contact judiciaire

Extraire administrateur et mandataire/liquidateur de `complementJugement` (annonces de procédure
de `bodacc_announcements`) et les rattacher à l'entreprise.

## Phase 3 — Base

### B1 — Refonte selon l'audit

Un ticket par chantier issu de `audit-base.md` (fusion, suppression, rétention du JSON brut, purge).
Chaque changement de table part avec le code qui la lit.

## Phase 4 — Interface

Les nouveaux écrans respectent l'ADR-001 et les invariants Front de `CLAUDE.md`, et ne reprennent
aucun des défauts ci-dessous. Ceux qui ne touchent que d'anciennes pages tombent avec I4.

Outillage qui manque à la phase, ajouté au fil des tickets et non avant (bilan du 2026-10-05,
comparé à Weeb) :

- Aucune convention d'écriture front (page Inertia, composant, formulaire, appel de données) : la
  skill s'écrit dans le premier ticket d'I1, d'après le code qu'il produit — `ls .claude/skills` (ni `front` ni `react`)
- Aucun test front : un test navigateur de non-régression des nouveaux écrans tourne avant I4 — `grep -c '"test' package.json` (0)

À solder pendant la phase (code partagé par les anciens et les nouveaux écrans) :

- `hsl(var(--x))` appliqué à des tokens `oklch(…)` donne une couleur invalide, ignorée (fond react-select, traits recharts, mode sombre) — `git grep -c 'hsl(var(--' -- resources/js`
- La plupart des `fetch` n'envoient pas `Accept: application/json` : une erreur serveur revient en page HTML et `res.json()` lève — `git grep -l "'Accept': 'application/json'" -- resources/js ':!*.md'` contre `git grep -l 'fetch(' -- resources/js ':!*.md'`
- Niveaux de score recopiés hors de `lib/utils.ts` : plages écrites en dur dans des pages, deux tables de couleurs locales qui diffèrent de `LEVEL_COLORS` — `git grep -n -E "≥ ?75|\([0-9]{2}-[0-9]{2,3} points\)" -- resources/js ':!*.md'; grep -n "case 'excellent'" resources/js/components/company/OpportunityScoreCard.tsx; grep -n "excellent: { color" resources/js/components/opportunites/OpportunitiesStatsBar.tsx`
- `OpportunityScore` et `Valuation` sont redéfinis localement au lieu d'être importés de `@/types` — `git grep -n -E "^interface (OpportunityScore|Valuation) " -- resources/js ':!*.md'`
- Numéros de page recalculés à la main au lieu de `CompanyPagination` — `git grep -n "pages: (number | 'ellipsis')\[\] = \[\]" -- resources/js ':!*.md'`
- Types TS plus stricts que le back, sans alerte de `tsc` : `city`, `postal_code`, `naf_code` typés `string` pour des colonnes `nullable` ; `date_min`/`date_max` d'`AnalyseSectorielle` typés `string`, émis `null` — `grep -n -E "^    (city|postal_code|naf_code): string;" resources/js/types/index.ts; grep -n -E "'(postal_code|city|naf_code)'\)->nullable" database/migrations/2025_12_07_142506_add_enrichment_fields_to_companies_table.php; grep -n "date_min: string" resources/js/pages/ModuleCessions/AnalyseSectorielle.tsx; grep -n "'date_min' *=> " app/Repository/CessionsRepository.php`
- Commentaires front contredits par le code : `types/index.ts` dit `savedSearches` absente sans cookie (le back envoie `[]`), qu'`is_known` conditionne le lien (c'est `in_companies`), `LAYER_PILLS` typé `Record` (c'est un tableau) ; `lib/utils.ts` dit que `location` vaut le code département sur la couche Vendeurs (c'est la ville) ; `toast.tsx` compte « 16 paquets Radix », `nafData.ts` « 22 séries » ; `Analyse.tsx` décrit `famille_ignoree` par le seul éclatement (trois raisons) — `grep -n -e 'absente tant qu' -e 'is_known. conditionne' -e 'typés .Record<CarteLayer' resources/js/types/index.ts` contre `grep -n -A6 'private function savedSearches' app/Http/Controllers/CarteController.php; grep -n -A1 'const LAYER_PILLS' resources/js/pages/Carte.tsx` ; `grep -n "vaut aujourd'hui le code département" resources/js/lib/utils.ts` contre `grep -n 'location.*r->ville' app/Http/Controllers/CarteController.php` ; `grep -n '16 paquets' resources/js/components/ui/toast.tsx` contre `grep -c '"@radix-ui/' package.json` ; `grep -n '22 séries' resources/js/utils/nafData.ts` contre `jq '.familles | length' resources/naf/familles.json` ; `grep -n -B3 "raison: 'scindee'" resources/js/pages/ModuleVendeur/Analyse.tsx`

### I0 — Revue des modules, puis uniformisation du front

1. Pour chaque page actuelle : garder, fondre dans un nouvel écran, ou éteindre. Décidé avec
   l'utilisateur, page par page, avant I1.
2. Puis composants communs et un modèle de page unique, appliqués aux seuls écrans qui restent.

Pages sans devenir écrit dans ce plan : Mes Données, la liste Reprise (`/entreprise`), et dans le
module Vendeur : Vue d'ensemble, Vendeurs potentiels, Analyse, Annonces officielles.

Désaccords entre les notes ci-dessous (24/09) et le plan (29/09), à trancher ici :
- Guides : une documentation générale (notes) ou l'explication du score là où il s'affiche (I2) ;
- Cessions : garder le module en fusionnant ses pages (notes) ou l'éteindre au profit de la page
  Secteur (I4, I3), ses données étant fausses (SIREN de l'acquéreur).

Notes de l'utilisateur, recopiées telles quelles : chaque point est une valeur à confirmer ou une
question à lui poser, pas une décision. « Carte horaire » : page ou composant non identifié dans le
code, à faire préciser.

> 24/09/2026 – Revue des pages de Civeo
>
> 1) Module vendeur :
> - Fusionner les pages Vue d'ensemble et Analyse, trop de choses, il faut essayer de simplifier.
> - Retirer page de guide.
> - Essayer de fusionner Annonces officielles et Veille presse ?
> - Même réfléchir à fusionner tous les modules.
>
> 2) Reprise :
> - Vue d'ensemble et Analyse fusionnées.
> - Guide mergé dans une doc générale du module Home.
> - Mes données mergé dans le module Home, pareil, prend en scope G.
>
> 3) Cession :
> - Revoir source des données.
> - Vue d'ensemble et Analyse et Comparaison = fusion.
> - Import CSV supprimer, inutile.
> - Guide merge doc.
>
> 4) Acheteur ???
>
> Page générale Onecio :
> - Ajouter un module Home qui regroupe la page générale.
> - Dans ce module se trouve la page accueil avec la carte et le super tableau.
> - Doc générale qui regroupe les docs de chaque module.
> - La page Mes données du module Reprise migre d'un point de vue général dans ce module.
> - Pareil, peut-être qu'une page Analyse générale est pertinente ?
>
> Question : je veux en faire beaucoup donc c'est peut-être inutile. Pourquoi ne pas laisser les
> demandes venir ?
>
> Design :
> - Fusionner : Dark mode et Thème.
> - Paramètres à revoir.
> - Revoir partie admin.
> - Carte horaire supprimer.
> - Repliant menu à déplacer comme dans Claude.

### I1 — Liste de prospection

Populations A et B, filtres, tri paginé avec départage, export, vue carte.

- Tris paginés sans départage (une ligne peut passer d'une page à l'autre) : `CompanyRepository::getPaginatedCompanies`, `ModuleCessions\EntreprisesController` — `git grep -n -F -e 'orderByRaw("CASE WHEN name IS NULL' -e 'orderByRaw("{$bodaccSortRaw} {$sortDir}")' -- app ':!*.md'`
- La carte d'accueil exclut les sociétés patrimoniales de ses compteurs vendeurs sans l'indiquer à l'écran (ADR-006) — `git grep -n -i patrimonial -- resources/js/pages/Carte.tsx resources/js/components/carte` (vide)

### I2 — Fiche entreprise

Score expliqué à l'endroit où il s'affiche (remplace les guides), contact judiciaire (D8),
documents déjà récupérés mais non affichés.

- `EntrepriseDetails.tsx` charge les données d'enrichissement de la page par `fetch` au montage, hors des exceptions de l'ADR-001 — `grep -n '/enrichment' resources/js/pages/EntrepriseDetails.tsx`
- `POST /companies/{siren}/sync` et `GET /api/companies/{siren}` ne valident pas le SIREN ; `sync` n'a ni throttle ni écran qui l'appelle — `grep -n '{siren}' routes/company.php; git grep -n -A3 -e 'public function sync(' -e 'public function showApi(' -- app/Http/Controllers/Company/CompanyController.php`

### I3 — Page Secteur

Âge des dirigeants par secteur calculé sur le parc, tendances datées et sourcées.

### I4 — Extinction des anciennes pages

Dashboards, Analytics, module Cessions, Entreprises actives en tant que module.

- `Entreprises.tsx` et `ModuleCessions/Entreprises.tsx` ne relisent que `x[]`, alors qu'après une visite Inertia l'URL porte `x[0]` : filtres multi-valeurs perdus au F5 (lu, non vu à l'écran) — `git grep -n "getAll('" -- resources/js ':!*.md'`
- `getLevelBadgeClass()` ne connaît que l'échelle M&A : les niveaux vendeur d'`Annonces.tsx` s'affichent tous en « medium » — `git grep -n 'getLevelBadgeClass(row.vendeur_level' -- resources/js ':!*.md'`
- Les exports Entreprises et Comparaison du Module Cessions chargent toute la sélection en mémoire (`->get()` sans chunk) — `git grep -n -F -e '->get();' -- app/Http/Controllers/ModuleCessions/EntreprisesController.php app/Http/Controllers/ModuleCessions/ComparaisonController.php`
- Le Module Cessions affiche la tranche d'effectif en code INSEE brut (« 12 » au lieu de « 20 à 49 salariés », lu, non vu à l'écran) — `git grep -n -E "tranche_effectif \?\? '—'" -- 'resources/js/*.tsx'; grep -n 'code INSEE' app/Console/Commands/BackfillEffectifsFromBodaccCommand.php`
- Sidebar : la fiche cession et la synthèse du Module Cessions n'allument aucun item, la sidebar retombe sur le dernier module cliqué dans le rail (lu, non vu à l'écran) — `grep -n -A2 "route('module-cessions.dashboard')" resources/js/layouts/app-sidebar-layout.tsx; grep -n -E "'/module-cessions/(cessions/\{siren\}|synthese)'" routes/module_cessions.php`
- Sidebar : module par défaut `'vendeur'`, mais `'opportunites'` si `localStorage` lève — `grep -n -E "'vendeur'$|return 'opportunites';" resources/js/layouts/app-sidebar-layout.tsx`
- `AnalyticsController::index` calcule et envoie `topOpportunities` (plus une requête sur les favoris), qu'`Analytics.tsx` ne lit plus — `grep -n topOpportunities app/Http/Controllers/AnalyticsController.php; grep -c topOpportunities resources/js/pages/Analytics.tsx` (0)
- Le jeu « plan de cession » du Module Vendeur (page Annonces, popup de la carte) se construit dans la requête HTTP à chaque expiration de son cache, par un `LIKE '%plan de cession%'` non indexable sur `bodacc_announcements`, et aucune commande ne le réchauffe (fiche `OPT-VA` : `git log -S OPT-VA`) — `grep -n -A2 'function buildAnnoncesBaseSet' app/Repository/VendeurRepository.php; git grep -n VENDEUR_ANNONCES_BASE -- app/Console` (vide)
- La vue d'ensemble du Module Cessions se calcule dans la requête HTTP à chaque expiration de son cache, sans commande de réchauffage (fiche `OPT-CV` : `git log -S OPT-CV`) — `grep -n 'Cache::remember(CacheKeys::cessionsVueEnsemble' app/Http/Controllers/ModuleCessions/StatsController.php; git grep -n cessionsVueEnsemble -- app/Console` (vide)
- Analyse sectorielle du Module Cessions filtrée par famille ou département : seules les vues par année sont réchauffées (plus le panneau « Top secteurs », commun aux familles), une vue filtrée se calcule en partie dans la requête HTTP au premier accès ; la table de stats envisagée n'existe pas (fiches `OPT-C1`, `OPT-C3` : `git log -S OPT-C3`) — `grep -n -A1 'foreach (CessionsRepository::warmYears()' app/Console/Commands/WarmAnalyseSectorielleCommand.php`
- Les listes d'`Entreprises.tsx` et d'`Opportunites.tsx` se chargent par `fetch` (`usePaginatedFetch`), hors des exceptions de l'ADR-001 — `git grep -n 'usePaginatedFetch<' -- resources/js`

## Phase 5 — Recherche intelligente (IA)

En dernier : une IA sur des données fausses répond faux avec assurance.

### IA0 — Veille technique (utilisateur)

Comprendre avant de décider : modèles de langage, recherche par le sens (embeddings, base
vectorielle), RAG, coût, données envoyées à un tiers. Rendu : les notes de l'utilisateur, puis le
choix entre IA1 et IA2.

### IA1 — Question en langage naturel traduite en filtres

Recommandé d'abord : la question devient des filtres de la liste de prospection (I1). Pas de
nouvelle base.

### IA2 — Recherche par le sens dans les textes

Annonces BODACC, presse : seulement si le besoin apparaît après IA1. MySQL 8.0 n'a pas de type
vectoriel : un outil s'ajoute — `grep -n 'image: mysql' docker-compose.yml`.

## Décisions ouvertes, à trancher avant I1

- Veille presse : garder si quelqu'un s'en sert.
- Coordonnées : aucune table ne stocke de téléphone ni d'email d'entreprise ou de dirigeant ; en faut-il, et de quelle source ? — `git grep -n -i -E "string\('(phone|telephone|email)" -- database/migrations` (la seule table `users`)
