# Définitions du métier

Ce document dit ce que Cimeo appelle une entreprise en difficulté, une cible, un vendeur et une entreprise qui a vendu. Chaque section décrit d'abord ce que le code fait aujourd'hui ; la définition validée par l'utilisateur vient ensuite (tickets A2 et A3 du lot 1). Une règle qui applique une de ces notions s'écrit d'après sa définition, jamais d'après le code actuel. Une relecture par une personne qualifiée reste possible plus tard, hors du lot 1. Chaque chiffre cite son fichier de mesure et son heure de lecture (`lu_utc`) ; un compte ponctuel de dev, hors fichier de mesure, cite sa requête et sa date.

Chiffres MT1 à MT6 : `database/audit/mesures-metier-a1-dev.txt`, base de dev, lus le 2026-11-03 de
15:26:55 à 15:26:56 UTC, requête `database/audit/mesures-metier.sql`. Aucune tâche qui écrit les
tables lues ne tournait : aucune n'est planifiée entre 15:10 et 15:27 UTC hors des tâches de
réchauffage du cache (`docker compose exec -T app php artisan schedule:list --timezone=UTC`), et la
dernière tâche d'écriture avant la mesure, `bodacc:reenrich-cession-naf` (15:00 UTC), s'était terminée à
15:10:09 UTC ; celles lancées la nuit précédente avaient fini avant 06:00 UTC (`bodacc:enrich-sirene`
à 04:48:48, `bodacc:fix-naf` à 05:40:52) (`SELECT command, ran_at FROM cron_runs WHERE ran_at >= '2026-11-02 20:00:00'` ;
`cron_runs` inscrit une tâche à sa fin), `companies` n'avait pas
été écrite depuis 11:00:09 UTC (`MAX(updated_at)`), `vendeur_potentiels` datait de la reconstruction
du 2026-11-02 à 23:45:00 UTC (`MAX(rebuilt_at)`) et la file d'attente était vide (`jobs`).

## Entreprise en difficulté

### Aujourd'hui dans le code

- Aucune règle ne définit « en difficulté » : la notion se lit dans `companies.health_status`, un
  ENUM à six valeurs, `healthy`, `in_difficulty`, `collective_procedure`, `judicial_recovery`,
  `liquidation` et `unknown`, par défaut `unknown` —
  `git grep -n -A7 "enum('health_status'" -- database/migrations/2025_12_04_210554_add_status_fields_to_companies_table.php`
- Trois valeurs sont des procédures collectives, posées par mots-clés sur le texte des annonces
  BODACC (section Cible) : `liquidation`, `judicial_recovery` (redressement) et
  `collective_procedure` (sauvegarde) —
  `git grep -n -E "detected = '" -- app/Services/Company/CompanyQualifier.php`
- `in_difficulty` a deux sens contraires. Le score d'opportunité le lit « en difficulté mais pas
  encore en procédure » et lui donne 18 points sur 25 —
  `git grep -n "'in_difficulty' =>" -- app/Services/Scoring/Criteria/HealthCriterion.php`.
  L'import Pappers l'écrit au contraire quand Pappers signale une procédure collective —
  `git grep -n -B1 "health_status = 'in_difficulty'" -- app/Services/PappersService.php`. Cet
  import ne tourne que sur demande, par le bouton Pappers de la fiche entreprise (route
  `POST /api/companies/{siren}/enrich/pappers`, `MesDonneesController::enrichPappers`) ou la
  commande `opportunities:enrich`, qui n'est pas planifiée —
  `git grep -n "enrich('pappers')" -- resources/js/pages/EntrepriseDetails.tsx` ;
  `git grep -n "enrich/pappers" -- routes/web.php` ;
  `git grep -n "opportunities:enrich" -- bootstrap/app.php` (vide).
- `healthy` se pose sans preuve de bonne santé. Le qualificateur l'écrit quand l'entreprise n'a
  aucune annonce BODACC, y compris quand le BODACC refuse l'appel par une réponse vide ou sans
  annonces, la réponse n'étant pas testée (une panne réseau ou un corps illisible lèvent une
  exception, et rien n'est écrit) — `git grep -n "json()" -- app/Services/Bodacc/BodaccService.php` ;
  `git grep -n -B2 "'health_status'\] = 'healthy'" -- app/Services/Company/CompanyQualifier.php` —
  réparation R92 (`database/audit/reparations.md`).
  `bodacc:sync-vendeurs` l'écrit d'office sur chaque entreprise qu'il crée depuis les annonces de
  modification —
  `git grep -n "'modification' =>" -- app/Console/Commands/SyncVendeursToCompaniesCommand.php`.
  La recherche par SIREN affiche `healthy` pour une entreprise active de l'Annuaire, sans l'écrire
  en base. Son bouton d'ajout crée la ligne à `unknown`, non cible, puis lance `SyncCompanyJob`, qui
  la requalifie par le qualificateur : `healthy` sans annonce BODACC, cible possible —
  `git grep -n -E "'health_status'|SyncCompanyJob::dispatch" -- app/Http/Controllers/Company/CompanyLookupController.php`
- Le statut réduit la valorisation : coefficient de 0.15 à 0.30 en liquidation selon la méthode,
  0.75 ou 0.85 en `in_difficulty`, 1.0 en `healthy`, 0.50 ou 0.60 pour un statut inconnu —
  `git grep -n -E "=> +[01]\.[0-9]+," -- app/Services/Valuation/HealthCoefficients.php`
- Les raisons de difficulté sont une donnée à part, `difficulty_reasons`, écrite par
  l'enrichissement Légifrance. Le score d'opportunité les compte (critère « Gravité des
  difficultés », sur 10) et pénalise `insolvency` —
  `git grep -n "DifficultyReason::updateOrCreate" -- app/Services` ;
  `git grep -n -E "reasonsCount =|whereIn\('reason'" -- app/Services/Scoring/Criteria/DifficultyCriterion.php`.
  La valorisation par les effectifs et par le chiffre d'affaires retire 5 % par raison, jusqu'à
  25 % — `git grep -n -E "penalty = min" -- app/Services/Valuation/Strategies`
- Dev (MT2, `lu_utc` 2026-11-03 15:26:55) : 240658 entreprises non supprimées, dont 29529
  `liquidation`, 14719 `judicial_recovery`, 1103 `collective_procedure`, 0 `in_difficulty`, 181922
  `healthy` et 13385 `unknown`. Aucune entreprise de dev n'est donc « en difficulté » au sens de
  `in_difficulty` ; les 45351 en procédure collective sont toutes des cibles (MT1). Prod (MT2,
  `database/audit/mesures-metier-a2-prod.txt`, `lu_utc` 2026-11-03 20:32:55) : 412598 entreprises,
  dont 31303 `liquidation`, 16744 `judicial_recovery`, 1317 `collective_procedure`, 0
  `in_difficulty`, 181660 `healthy` et 181574 `unknown` ; mêmes conditions de mesure que MD1
  (§ Donnée et source ci-dessous).

### Définition

Une entreprise est en difficulté à l'un de deux niveaux, toujours montrés à part :

- **En procédure** : le tribunal a ouvert une procédure collective (sauvegarde, redressement
  judiciaire ou liquidation judiciaire) qui est en cours. La dernière décision du tribunal donne le
  type : une conversion (de sauvegarde en redressement, de redressement en liquidation) ou la
  résolution d'un plan change le type, sans faire sortir de la procédure.
- **Fragile** : l'entreprise est en activité et aucune procédure n'est en cours, mais un signal la
  menace : un plan de sauvegarde ou de redressement en cours d'exécution, une perte au dernier
  exercice connu, ou des capitaux propres négatifs au dernier exercice connu. D'autres signaux
  (retard de dépôt des comptes, changements répétés de dirigeant, baisse des effectifs…)
  n'entreront qu'après l'étude des sources (lot 6, #344) et une nouvelle validation.

N'est pas en difficulté : une entreprise dont la procédure est close (clôture pour insuffisance
d'actif ou pour extinction du passif, fin de la procédure), une liquidation amiable ou une
dissolution décidée par les associés, sans tribunal. L'historique des procédures closes reste
gardé : il sert aux statistiques, à la prédiction et à ne pas recontacter une entreprise pour rien.
L'absence de procédure et de signal ne fait pas une entreprise saine : elle est « sans difficulté
connue ».

Validée par l'utilisateur le 2026-11-03.

### Donnée et source

- En procédure : les annonces du BODACC (Bulletin officiel des annonces civiles et commerciales),
  famille d'avis « Procédures collectives » (`familleavis_lib`), et la nature du jugement
  (`jugement`, JSON : `famille`, `nature`, `date`), qui dit ouverture, conversion, plan, résolution
  ou clôture. En base, `bodacc_announcements.content` en garde les deux, 2e et 3e segments —
  `git grep -n -E "'familleavis_lib'|'jugement'" -- app/DTO/Bodacc/BodaccAnnouncementDto.php`. La
  mesure MD1 (`database/audit/mesures-metier.sql`, en-tête « État de procédure ») écrit la règle :
  dernière annonce de la famille qui change l'état, et sa nature.
- Fragile, plan en cours : même source, nature « Jugement arrêtant le plan de sauvegarde »,
  « Jugement de plan de redressement » ou « Jugement modifiant le plan », sans résolution ni
  clôture ensuite.
- Fragile, comptes : `financial_data`, l'exercice au `fiscal_year_end` le plus récent, `profit < 0`
  ou `equity < 0`, écrits par les imports INPI (perte et capitaux propres) et Datainfogreffe (perte
  seule), lancés à la main, seules sources présentes en dev
  (`SELECT source, COUNT(*) FROM financial_data GROUP BY source`, 2026-11-03) ; Pappers et
  Infogreffe en écrivent aussi, sur demande —
  `git grep -n -E "'profit'|'equity'" -- app/Console/Commands/ImportInpiComptesCommand.php app/Console/Commands/ImportDatainfogreffeChiffresClesCommand.php`.
  Ces imports ne rattachent que les SIREN déjà dans `companies` (`CLAUDE.md`, § Pièges) : peu
  d'entreprises ont des comptes.
- En activité : `companies.status = 'active'`, posé par l'Annuaire des entreprises (état
  administratif `A`) ou par Pappers (inscrit au RCS) —
  `git grep -n -E "status = .*'active' : 'closed'" -- app/Services`.
- Chiffres (MD1) :

  | | dev | prod |
  |---|---|---|
  | entreprises (non supprimées, SIREN non vide) | 240657 | 412597 |
  | en procédure | 26913 | 28942 |
  | dont liquidation | 15622 | 16074 |
  | dont redressement | 10703 | 12175 |
  | dont sauvegarde | 545 | 649 |
  | dont type inconnu | 43 | 44 |
  | actives hors procédure | 160285 | 296438 |
  | dont avec au moins un exercice | 1930 | 65611 |
  | fragiles | 3918 | 23258 |
  | dont sous plan | 3502 | 3926 |
  | dont perte au dernier exercice | 611 | 19773 |
  | dont capitaux propres négatifs | 787 | 792 |

  Les trois signaux se recoupent : leur somme dépasse le total. Dev :
  `database/audit/mesures-metier-a2-dev.txt`, `lu_utc` 2026-11-03 19:28:15 ; aucune tâche
  d'écriture n'a tourné de 10:03 UTC à la mesure hors `enrich:annuaire` (11:00), `enrich:boamp`,
  `enrich:legifrance` et `bodacc:reenrich-cession-naf` ; `bodacc:scan-year` a fini après, à
  20:08:46 UTC (`SELECT command, ran_at FROM cron_runs WHERE ran_at >= '2026-11-03 10:00:00' AND command NOT LIKE '%warm%'`),
  `companies` n'avait pas été écrite depuis 11:00:09 UTC, `bodacc_announcements` depuis
  10:02:57 UTC, `financial_data` depuis le 2026-05-01 (`MAX(updated_at)`), et la file d'attente
  était vide (`jobs`). Prod : `database/audit/mesures-metier-a2-prod.txt`, `lu_utc` 2026-11-03
  20:32:56, lancée par Claude à la demande de l'utilisateur, hors du créneau de l'en-tête :
  `bodacc:scan-year 2026` démarre à 20:00 UTC et a pu tourner pendant la mesure ; il n'écrit que
  les lignes 2026 de `bodacc_scan`, que ne lisent ni MD1, ni MC1, ni MT6 (2024 et 2025) —
  `git grep -n "'scan_year' *=>" -- app/Services/BodaccScanService.php` (`currentYear`) ;
  `docker compose exec -T app php artisan schedule:list --timezone=UTC`.
  `enrich:annuaire`, lancée à 11:00 UTC et dont le verrou n'expire qu'après 16 heures
  (`withoutOverlapping(960)`), a pu écrire encore `companies.status`, et la file d'attente comme
  les écrans ont pu écrire `companies` : non vérifié, la commande accordée sur le serveur étant la
  seule mesure.
  L'écart de couverture des comptes entre dev (1930) et prod (65611) vient de la base : la dev est
  une copie de la prod du 2026-08-17 (`audit-base.md`, § Synthèse pour B1), et les imports de
  comptes y sont plus anciens (supposé, non mesuré).

### Écart avec le code

- Le niveau « fragile » n'existe pas. `in_difficulty`, que le score et la valorisation lisent comme
  « en difficulté mais pas encore en procédure », n'est écrit que par l'import Pappers, pour une
  procédure collective ; 0 en dev (MT2) —
  `git grep -n "'in_difficulty'" -- app` — aucune réparation encore (lot 4, #342, et lot 8, #346).
- Le statut ne lit pas les comptes : ni perte ni capitaux propres —
  `git grep -n -E "profit|equity|financial" -- app/Services/Company/CompanyQualifier.php app/Services/Scoring/Criteria/HealthCriterion.php`
  (vide) — aucune réparation encore.
- La procédure se reconnaît aux mots du texte, pas à la famille d'avis ni à la nature du jugement :
  une liquidation amiable devient `liquidation` — réparations R19 (`companies`) et R9
  (`bodacc_announcements`), `database/audit/reparations.md`.
- Une clôture pour insuffisance d'actif est lue comme une liquidation en cours ; une clôture pour
  extinction du passif l'est aussi le plus souvent (« liquidation » figure dans le complément du
  jugement), et sinon, sans mot-clé, elle est sautée au profit de l'annonce précédente —
  `git grep -n "clôture pour insuffisance" -- app/Services/Company/CompanyQualifier.php` —
  réparation R91.
- Un plan de continuation laisse l'entreprise en redressement (« continuation » est un mot-clé de
  redressement), alors que la définition la dit fragile —
  `git grep -n "'continuation'" -- app/Services/Company/CompanyQualifier.php` — aucune réparation
  encore.
- Une entreprise sans annonce est écrite `healthy`, alors que la définition ne connaît pas de niveau
  sain — `git grep -n -B2 "'health_status'\] = 'healthy'" -- app/Services/Company/CompanyQualifier.php` ;
  réparation R92 pour le seul cas d'une erreur du BODACC, aucune pour le reste.

## Cible

### Aujourd'hui dans le code

- Une cible est une ligne de `companies` à `is_target = 1`. Seul `CompanyQualifier` l'écrit à
  vrai ; `bodacc:sync-vendeurs` et la recherche par SIREN créent des lignes à 0 —
  `git grep -n -E "'is_target'\s*=>|->is_target\s*=[^=]|AS is_target" -- 'app/*.php'`
- Le qualificateur trie les annonces BODACC de l'entreprise de la plus récente à la plus ancienne et
  s'arrête à la première dont le texte (type, famille de l'avis et contenu, qui assemble le libellé
  du type, celui de la famille, le jugement et la liste des personnes) contient un mot-clé ; la
  lecture du contenu comme JSON ne sert jamais, aucun contenu n'étant du JSON (dev, 2026-11-03 :
  0 sur 334087, `SELECT SUM(JSON_VALID(content)), COUNT(*) FROM bodacc_announcements`) —
  `git grep -n -E "fullText = implode|function analyzeJsonContent" -- app/Services/Company/CompanyQualifier.php` ;
  `git grep -n "implode(' | '" -- app/DTO/Bodacc/BodaccAnnouncementDto.php`. Les mots-clés : « liquidation judiciaire », « liquidation » ou « clôture pour insuffisance d'actif »
  donnent `liquidation` ; sinon « redressement judiciaire », « redressement » ou « continuation »
  donnent `judicial_recovery` ; sinon « sauvegarde » donne `collective_procedure`. Cette annonce
  fixe le statut, le type et la date de la procédure, et fait de l'entreprise une cible —
  `git grep -n -E "LIQUIDATION_KEYWORDS|JUDICIAL_RECOVERY_KEYWORDS|SAFEGUARD_KEYWORDS|'is_target'\] = true" -- app/Services/Company/CompanyQualifier.php`.
  Il ne voit que les 50 annonces que rend l'API, sans tri demandé — réparation R13 (`database/audit/reparations.md`) ;
  `git grep -n "int \$rows = 50" -- app/Http/Integrations/Bodacc/GetBodaccAnnouncements.php`
- « La plus récente » est la plus récente qui contient un mot-clé, pas la dernière annonce : une
  annonce plus récente sans mot-clé est sautée —
  `git grep -n -E "sortByDesc|continue;|break;" -- app/Services/Company/CompanyQualifier.php`
- La qualification est réécrite à chaque synchronisation de l'entreprise : avec des annonces mais
  aucune à mot-clé, `is_target` repasse à 0 et le statut à `unknown` ; sans aucune annonce, à 0 et
  `healthy` (section Entreprise en difficulté) —
  `git grep -n -A8 "function updateCompanyStatus" -- app/Services/Company/CompanyQualifier.php`.
  La synchronisation passe par `CompanySynchronizer` : `bodacc:scan` (planifiée) ; la fiche
  entreprise et l'enrichissement du module Vendeur, pour un SIREN absent de la base seulement ;
  `SyncCompanyJob`, lancé par l'ajout de la recherche par SIREN ; deux routes que le front n'appelle
  pas, `POST /companies/search` et `POST /companies/{siren}/sync` —
  `git grep -n -E "CompanySynchronizer|SyncCompanyJob" -- app` ;
  `git grep -n -E 'if \(! \$company\)' -- app/Http/Controllers/Company/CompanyController.php app/Http/Controllers/ModuleVendeur/VendeurEnrichmentController.php` ;
  `git grep -n -E "companies/search|/sync'" -- routes/company.php` ;
  `git grep -n -E "companies/search|/sync" -- resources/js` (vide)
- Depuis `991fffb` (2026-03-17), seules les annonces à mot-clé sont gardées dans
  `bodacc_announcements`, par les mêmes listes —
  `git grep -n "announcementQualification\['is_collective_procedure'\]" -- app/Repository/CompanyRepository.php` ;
  `git show -s --format='%h %ad %s' --date=short 991fffb`. Les lignes plus anciennes restent : dev,
  221179 `other` et 31 sans catégorie, écrites du 2025-11-30 au 2026-03-08
  (`SELECT category, MIN(created_at), MAX(created_at), COUNT(*) FROM bodacc_announcements GROUP BY category`,
  2026-11-03).
- La règle ne se fonde pas sur la famille de l'avis : les mots-clés sont cherchés dans tout le
  texte, sans exiger la famille « Procédures collectives », et « liquidation » prend aussi une
  liquidation amiable ou une annonce hors procédure collective —
  réparation R19 (`database/audit/reparations.md`).
- Une clôture pour insuffisance d'actif est un mot-clé de liquidation : une entreprise dont la
  procédure est close reste cible — réparation R91 (`database/audit/reparations.md`). Prod
  (PA9b, `lu_utc` 2026-10-31 19:44:22) : 10264 des 49314 cibles ont une clôture pour dernière
  procédure en base — `database/audit/complement-population-a-cibles-closes-prod.txt` ;
  `audit-base.md`, § Population A.
- Être cible déclenche le score d'opportunité et la valorisation de nuit, qui ne calculent que les
  cibles —
  `git grep -n "is_target" -- app/Console/Commands/CalculateOpportunityScoresCommand.php app/Console/Commands/CalculateValuationsCommand.php` ;
  `git grep -n -E "command\('(scoring:calculate|valuation:calculate)" -- bootstrap/app.php`
  (`--only-targets`). Le score n'est calculé qu'une fois par cible, la passe tournant sans `--force` —
  `git grep -n "doesntHave('opportunityScore')" -- app/Console/Commands/CalculateOpportunityScoresCommand.php` ;
  #196. Une entreprise qui cesse d'être cible garde score et valorisation — réparation R48
  (`database/audit/reparations.md`).
- Dev (MT1, `lu_utc` 2026-11-03 15:26:55) : 45351 cibles, dont 29529 `liquidation`, 14719
  `judicial_recovery`, 1103 `collective_procedure`, et aucune `in_difficulty`, `healthy` ni
  `unknown`. Les comptes par statut égalent ceux de toutes les entreprises (MT2) : en dev, cible et
  procédure collective désignent les mêmes lignes. Prod (MT1, `database/audit/mesures-metier-a2-prod.txt`,
  `lu_utc` 2026-11-03 20:32:54) : 49364 cibles, dont 31303 `liquidation`, 16744
  `judicial_recovery`, 1317 `collective_procedure`, aucune autre ; mêmes comptes par statut que MT2 ;
  mêmes conditions de mesure que MD1 (section Entreprise en difficulté, § Donnée et source).

### Définition

Une cible est une entreprise en difficulté au niveau « en procédure » (section Entreprise en
difficulté) : une sauvegarde, un redressement judiciaire ou une liquidation judiciaire est en
cours. C'est l'entreprise à proposer aux investisseurs ; le contact passe par l'administrateur
judiciaire ou le mandataire (liquidateur) que nomme le jugement.

Une entreprise cesse d'être cible quand sa procédure est close (clôture pour insuffisance d'actif
ou pour extinction du passif, fin de la procédure) ou quand le tribunal arrête un plan de
sauvegarde ou de redressement : elle passe alors au niveau « fragile », et redevient cible si le
plan est résolu. Une entreprise fragile n'est pas une cible. L'historique d'une ancienne cible
reste gardé.

Validée par l'utilisateur le 2026-11-03.

### Donnée et source

- La même que le niveau « en procédure » : annonces BODACC de la famille « Procédures
  collectives » et nature du jugement, dans `bodacc_announcements.content` (section Entreprise en
  difficulté, § Donnée et source) ; règle écrite par la mesure MC1 (`database/audit/mesures-metier.sql`).
- Contact : le complément du jugement (`jugement.complementJugement`) nomme l'administrateur, le
  mandataire ou le liquidateur.
- Couverture : la base ne voit qu'une partie des procédures publiées (prod, 2026-09 : 22.1 % chez
  leur entreprise) — `audit-base.md`, § Population A ; réparations R1 et R2.
- Chiffres (MC1 ; mêmes fichiers et conditions que MD1, section Entreprise en difficulté ; dev
  `lu_utc` 2026-11-03 19:28:49, prod 20:33:48) :

  | | dev | prod |
  |---|---|---|
  | cibles selon la définition | 26913 | 28942 |
  | dont cibles du code | 26904 | 28933 |
  | cibles du code (`is_target = 1`) | 45351 | 49364 |
  | écartées : procédure close après liquidation (insuffisance d'actif) | 9421 | 10253 |
  | écartées : autre procédure close | 320 | 353 |
  | écartées : sous plan | 3761 | 4225 |
  | écartées : aucun jugement qui fixe l'état en base | 4945 | 5600 |

  En prod, 20431 des 49364 cibles du code (41.4 %) ne sont pas des cibles selon la définition
  appliquée aux annonces en base, et 9 entreprises en procédure ne sont pas cibles du code. La
  dernière ligne compte aussi des entreprises qui ont une annonce de procédure collective, mais
  dont aucun jugement ne fixe l'état (« Autre jugement et ordonnance », avis de dépôt des créances,
  arrêt d'appel) : dev, 2140 des 4945 (42546 cibles du code ont une annonce de la famille, 40406 un
  état), `SELECT COUNT(DISTINCT c.id) FROM companies c JOIN bodacc_announcements b ON b.company_id = c.id WHERE c.deleted_at IS NULL AND c.siren <> '' AND c.is_target = 1 AND SUBSTRING_INDEX(SUBSTRING_INDEX(b.content, ' | ', 2), ' | ', -1) LIKE 'Proc_dures collectives'`,
  2026-11-03 ; non mesuré en prod. Le lot 4 (#342) dira si une telle entreprise est en procédure
  de type inconnu.

### Écart avec le code

- La cible est `companies.is_target`, posée par les mots-clés du texte, sans famille d'avis ni
  nature du jugement — réparation R19 (`database/audit/reparations.md`) ; la requalification des
  cibles calculées avant la règle « annonce la plus récente », réparation R20.
- Une procédure close reste cible — réparation R91.
- Une entreprise sous plan de sauvegarde ou de redressement reste cible : le plan n'est pas lu,
  « continuation » est même un mot-clé de redressement —
  `git grep -n "'continuation'" -- app/Services/Company/CompanyQualifier.php` — aucune réparation
  encore.
- Seules les 50 annonces que rend l'API sont lues — réparation R13.
- Une partie des procédures publiées n'arrive jamais en base — réparations R1 et R2.
- Une entreprise qui cesse d'être cible garde son score et sa valorisation — réparation R48.

## Vendeur

### Aujourd'hui dans le code

- Un vendeur potentiel est un SIREN qui a au moins une annonce BODACC de modification
  (`type_annonce = 'modification'` : dirigeant, capital, siège, activité…) publiée depuis 24 mois,
  seuil en date, sur l'année de scan en cours et les deux précédentes —
  `git grep -n -E "subMonths\(24\)|'modification'|function resolveScanYears" -- app/Console/Commands/CalculateVendeurScoresCommand.php`
- La population ne lit ni la santé ni la cible : un vendeur peut être en procédure collective —
  `git grep -n -E "health_status|is_target" -- app/Console/Commands/CalculateVendeurScoresCommand.php`
  (vide).
- Elle retire les SIREN d'une cession de fonds de 2024 ou 2025, années écrites en dur, par la même
  règle dans le calcul des scores et la reconstruction de la liste —
  `git grep -n -A2 "'cession_fonds'" -- app/Console/Commands/CalculateVendeurScoresCommand.php app/Console/Commands/RebuildVendeurPotentielsCommand.php`.
  Ce retrait vise les entreprises déjà cédées, mais le SIREN d'une annonce de cession est celui de
  l'acquéreur (`CLAUDE.md`, § Pièges) —
  `git grep -n "ACHETEUR" -- app/Console/Commands/SyncVendeursToCompaniesCommand.php`. Il retire
  donc des acquéreurs et garde les cédants — réparation R11 (`database/audit/reparations.md`) ;
  prod : 7861 des 8052 SIREN retirés sont des acquéreurs (mesure M23,
  `database/audit/complement-scores-relecture-prod.txt`, lue le 2026-10-25 de 03:52:33 à 03:54:50
  UTC, sortie sans `lu_utc`, heure dans `database/audit/preuves/vendeur_scores.md` ; `audit-base.md`,
  fiche `vendeur_scores`, défaut (6)).
- Chaque vendeur doit recevoir un score de probabilité de cession, qui le classe sans décider de la
  population —
  `git grep -n "description = " -- app/Console/Commands/CalculateVendeurScoresCommand.php`. La passe
  de nuit en saute une partie, rattrapée par la passe du dimanche — réparation R41
  (`database/audit/reparations.md`) : dev, 3110 des 258867 lignes de `vendeur_potentiels` sans
  score (`SELECT SUM(vendeur_score IS NULL) FROM vendeur_potentiels`, 2026-11-03) ; prod, 1680 SIREN
  de la population sans score (M11a, ci-dessous).
- La liste servie est `vendeur_potentiels`, recréée chaque nuit sur la même population. Elle
  marque `is_patrimonial` les sociétés de détention (SCI, foncières, holdings) : forme juridique de
  détention ou NAF de holding ou de gestion de fonds, et ni salarié ni chiffre d'affaires connu (ADR-006 de
  `DECISIONS.md`) —
  `git grep -n -E "FORMES_DE_DETENTION = |NAF_DE_DETENTION = |COALESCE" -- app/Support/SocietePatrimoniale.php`.
  Les lectures de `vendeur_potentiels` du module les écartent (`is_patrimonial = 0`), sauf filtre
  explicite et sauf la recherche rapide, volontairement sans ce filtre —
  `git grep -n -E "is_patrimonial|SANS filtre patrimonial" -- app/Repository/VendeurRepository.php`.
  La fiche vendeur, lue sur `bodacc_scan`, ne passe pas par ce filtre —
  `git grep -n "function getVendeurDetail" -- app/Repository/VendeurRepository.php`. Le chiffre
  d'affaires lu est le plus grand de tous les exercices, pas le dernier — `git grep -n "MAX(revenue)" -- app/Console/Commands/RebuildVendeurPotentielsCommand.php` ; #193.
- Dev (MT3, `lu_utc` 2026-11-03 15:26:55) : 258867 lignes dans `vendeur_potentiels`, dont 39741
  patrimoniales et 1645 en procédure collective selon le statut copié de l'entreprise liée à la
  reconstruction du 2026-11-02 à 23:45 UTC, patrimoniales comprises. MT4 (même heure) : 219126
  vendeurs non patrimoniaux, dont 1496 sont des cibles.
- Prod : 300645 SIREN dans la population (mesure M11a,
  `database/audit/complement-scores-fusion-prod.txt`, lue le 2026-10-24 de 16:38:31 à 16:42:45 UTC,
  sortie sans `lu_utc`, heure dans `database/audit/preuves/vendeur_scores.md` ; `audit-base.md`,
  fiche `vendeur_scores`).

## Entreprise qui a vendu

### Aujourd'hui dans le code

- Aucune règle ne dit qu'une entreprise a vendu : ni colonne, ni drapeau lu comme une vente faite —
  `git grep -n -i -E "a_vendu|has_sold|is_sold|deja_cede|already_sold|sold_at|cede_le" -- app database/migrations`
  (vide).
- Deux règles s'en approchent :
  - le retrait des cessions de fonds de la population vendeur (section Vendeur), qui retire des
    acquéreurs au lieu des cédants — réparation R11 (`database/audit/reparations.md`) ;
  - le « plan de cession ouvert » (vente judiciaire en cours) : les SIREN dont une annonce de
    `bodacc_announcements` contient « plan de cession ». Le code l'appelle ouvert sans le vérifier :
    ni borne de date ni nature du jugement, clôtures et résolutions comprises — réparation R12
    (`database/audit/reparations.md`) ; `audit-base.md`, fiche `bodacc_announcements`, défaut (6).
    Dev : 530 annonces pour 368 SIREN, publiées du 2008-10-08 au 2026-10-22, dont 414 classées
    `other` (écrites avant `991fffb`) et 23 qui citent une clôture pour insuffisance d'actif
    (`SELECT COUNT(*), COUNT(DISTINCT c.siren), MIN(a.date), MAX(a.date), SUM(a.category = 'other'), SUM(a.content LIKE '%clôture pour insuffisance%') FROM bodacc_announcements a JOIN companies c ON c.id = a.company_id WHERE a.content LIKE '%plan de cession%'`,
    2026-11-03). C'est la seule donnée de vente que le code rattache au SIREN de l'entreprise
    cédée ; d'autres la portent sans être lues comme telles (annonces greffe et JAL, cédant du JSON
    des cessions, presse, ci-dessous). Elle donne un drapeau sur la fiche, la carte et les
    Opportunités (filtre `plan_cession_only`) —
    `git grep -n -E "function getPlanCessionSirens|'%plan de cession%'" -- app/Repository/VendeurRepository.php` ;
    `git grep -n "plan_cession_only" -- app/Repository/CompanyRepository.php`. Non mesuré par MT1 à
    MT6 (#354).
- Quatre données d'une vente existent déjà :
  - `bodacc_scan` à `type_annonce = 'cession_fonds'` : vente d'un fonds de commerce, mais aussi
    apports et attributions (dev, 2024 et 2025 : 26198 « Autre achat, apport, attribution » au
    `categorie_vente` le plus fréquent,
    `SELECT categorie_vente, COUNT(*) FROM bodacc_scan WHERE type_annonce = 'cession_fonds' AND scan_year IN (2024, 2025) GROUP BY 1 ORDER BY 2 DESC`,
    2026-11-03) ; `siren` est celui de l'acquéreur. Le cédant figure dans le JSON de l'annonce
    (`bodacc_raw`, `listeprecedentproprietaire` ou `listeprecedentexploitant`, avec son numéro
    d'immatriculation : dev 2025, 36107 des 45204 cessions,
    `SELECT SUM(JSON_CONTAINS_PATH(bodacc_raw, 'one', '$.fields.listeprecedentproprietaire', '$.fields.listeprecedentexploitant')), COUNT(*) FROM bodacc_scan WHERE type_annonce = 'cession_fonds' AND scan_year = 2025`,
    2026-11-03 ; toutes années, SIREN lisible sur 163740 des 170028 cessions selon
    `database/audit/preuves/bodacc_scan.md`, Q8-5), qu'aucun code ne lit —
    `git grep -n -i "listeprecedent" -- app` (vide) ; `audit-base.md`, fiche `bodacc_scan`,
    défaut (11).
    Dev (MT6, `lu_utc` 2026-11-03 15:26:56) : 79015 SIREN distincts sur 2024 et 2025.
  - `bodacc_scan.cession_type` : cession judiciaire ou amiable, posée par `cessions:classify`, qui
    n'est pas planifiée —
    `git grep -n "cessions:classify" -- app/Console/Commands/ClassifyCessionsCommand.php bootstrap/app.php`.
  - `listings` : annonces de cession de trois sources. Greffe et JAL publient des ventes faites de
    fonds de commerce (« a cédé … moyennant le prix », art. L141-12 du Code de commerce), et le JAL
    aussi des dissolutions amiables, sans que le type soit gardé ; seul Transentreprise publie des
    entreprises à vendre —
    `git grep -n -E "cession-de-fonds-de-commerce'|dissolution-amiable'|L141-12|a cédé|'transentreprise' =>" -- app/Services/GreffeScraperService.php app/Services/JalScraperService.php app/Services/RssWatcherService.php`.
    Le SIREN, en principe celui du cédant, parfois celui de l'acquéreur (réparation R69), est posé
    dès le relevé (lu sur la page, ou résolu par le nom) ou après coup par `listings:resolve-sirens` —
    `git grep -n -E "upsertListingWithSiren|tryResolveSiren\(" -- app/Services`. Le code les lit
    toutes comme des mises en vente (`has_active_listing`, `has_official_listing`, critère
    « annonce » du score vendeur) — réparation R74 (`database/audit/reparations.md`) ;
    `database/audit/preuves/listings.md`, défaut (12) ;
    `git grep -n -E "any_active|any_official" -- app/Console/Commands/RebuildVendeurPotentielsCommand.php`.
    Dev (MT5, `lu_utc` 2026-11-03 15:26:56) : 456 SIREN distincts, dont 37 dans
    `vendeur_potentiels` ; 447 viennent des sources greffe et JAL (les 37 compris), 9 de
    Transentreprise (`SELECT IF(source IN ('jal','greffe'),'jal_greffe',source), COUNT(DISTINCT l.siren), COUNT(DISTINCT vp.siren) FROM listings l LEFT JOIN vendeur_potentiels vp ON vp.siren = l.siren WHERE l.siren <> '' GROUP BY 1`,
    2026-11-03).
  - `ma_news` : articles de presse sur une opération (acquisition, fusion, cession, rachat, prise
    de participation, reprise ou levée de fonds ; une levée de fonds n'est pas une vente), SIREN
    résolu sur la cible de l'opération, avec un indice de confiance —
    `git grep -n "validTypes" -- app/Services/MaNews/MaNewsExtractor.php` ;
    `git grep -n -E "Résolution SIREN|siren_confidence" -- database/migrations/2026_05_26_000001_create_ma_news_table.php`.
    Dev (MT5, même heure) : 72 SIREN distincts, dont 22 dans `vendeur_potentiels`.
