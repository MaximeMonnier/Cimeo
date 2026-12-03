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

### Dans le code avant le lot 4

> Écrit avant le lot 4 (#342) : cette section décrit l'ancien code, supprimé depuis. L'état de
> procédure et la cible se calculent désormais dans `app/Domaines/Procedures/` (ADR-012 de
> `DECISIONS.md`) ; les écarts levés sont dits plus bas. Une commande de preuve qui vise un fichier
> supprimé se relance sur le dernier commit qui le portait : `git grep -n <motif> 444a9fd -- <fichier>`.

- Aucune règle ne définit « en difficulté » : la notion se lit dans `companies.health_status`, un
  ENUM à six valeurs, `healthy`, `in_difficulty`, `collective_procedure`, `judicial_recovery`,
  `liquidation` et `unknown`, par défaut `unknown` —
  `git grep -n -A7 "enum('health_status'" -- database/migrations/2025_12_04_210554_add_status_fields_to_companies_table.php`
- Trois valeurs sont des procédures collectives, posées par mots-clés sur le texte des annonces
  BODACC (section Cible) : `liquidation`, `judicial_recovery` (redressement) et
  `collective_procedure` (sauvegarde) —
  `git grep -n -E "detected = '" -- app/Services/Company/CompanyQualifier.php`
- `in_difficulty` se lit « en difficulté mais pas encore en procédure » : le score d'opportunité lui
  donne 18 points sur 25 —
  `git grep -n "'in_difficulty' =>" -- app/Services/Scoring/Criteria/HealthCriterion.php`. Seul
  le domaine des procédures l'écrit, pour une entreprise sous plan —
  `git grep -n "'in_difficulty'" -- app/Domaines/Procedures`. L'import Pappers, qui l'écrivait au
  contraire pour une procédure collective, est retiré avec l'ancien code (#536) ; les lignes qu'il a
  écrites gardent ce sens jusqu'à leur requalification.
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
  n'entreront qu'après une nouvelle validation ; sources choisies par l'ADR-014 de `DECISIONS.md` :
  le BODACC pour le retard de dépôt et les changements de dirigeant, aucune source retenue pour la
  baisse des effectifs.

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
  ou `equity < 0`. Depuis le lot 7 (ADR-015, § Comptes), la perte vient du jeu des ratios BCE / INPI
  (`ratios_bce_inpi`, chaque nuit), les capitaux propres du stock des comptes annuels de l'INPI
  (`inpi_stock`), et les deux du PDF des cibles (`pdf`) ; les comptes se gardent par SIREN pour tout
  le périmètre suivi et se rattachent à l'entreprise chaque nuit. En prod le 2026-11-30, après la
  reprise : 4322432 exercices `ratios_bce_inpi` et 7357 `datainfogreffe` restants, plus aucune
  ligne de l'ancien import INPI (`database/audit/reprise-comptes-prod.txt`, M3 et M8).
- En activité : `companies.status = 'active'`, posé par le domaine de l'identité depuis l'état
  administratif du répertoire SIRENE (`A` ou `C`, ADR-013) —
  `git grep -n "ETATS = " -- app/Domaines/Identite/Regles/IdentiteSirene.php`.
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
  `git grep -n "'scan_year' *=>" 437151b -- app/Services/BodaccScanService.php` (`currentYear`, code de la mesure) ;
  `docker compose exec -T app php artisan schedule:list --timezone=UTC`.
  `enrich:annuaire`, lancée à 11:00 UTC et dont le verrou n'expire qu'après 16 heures
  (`withoutOverlapping(960)`), a pu écrire encore `companies.status`, et la file d'attente comme
  les écrans ont pu écrire `companies` : non vérifié, la commande accordée sur le serveur étant la
  seule mesure.
  L'écart de couverture des comptes entre dev (1930) et prod (65611) vient de la base : la dev est
  une copie de la prod du 2026-08-17 (`audit-base.md`, § Synthèse pour B1), et les imports de
  comptes y sont plus anciens (supposé, non mesuré).

### Écart avec le code

- Le niveau « fragile » n'existe qu'en partie : depuis le lot 4, une entreprise sous plan est
  écrite `in_difficulty` (ADR-012) ; la perte et les capitaux propres négatifs ne sont pas lus —
  lots 7 et 8 (#345, #346).
- Le statut ne lit pas les comptes : ni perte ni capitaux propres —
  `git grep -n -E "profit|equity|financial" -- app/Domaines/Procedures app/Services/Scoring/Criteria/HealthCriterion.php`
  (vide) — aucune réparation encore (lots 7 et 8).
- Depuis le lot 4, la procédure se lit à la famille d'avis et à la nature du jugement
  (`App\Domaines\Procedures\Regles\NatureJugement`, ADR-012) : une liquidation amiable, une
  clôture ou un plan ne font plus une procédure en cours (R9, R19, R91).
- Depuis le lot 4, aucune entreprise n'est écrite `healthy` ; les anciennes sont passées à
  `unknown`, « sans difficulté connue » (R92, ADR-012).

## Cible

### Dans le code avant le lot 4

> Écrit avant le lot 4 (#342) : cette section décrit l'ancien code, supprimé depuis. L'état de
> procédure et la cible se calculent désormais dans `app/Domaines/Procedures/` (ADR-012 de
> `DECISIONS.md`) ; les écarts levés sont dits plus bas. Une commande de preuve qui vise un fichier
> supprimé se relance sur le dernier commit qui le portait : `git grep -n <motif> 444a9fd -- <fichier>`.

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
  2026-11-03 ; non mesuré en prod. Tranché par l'ADR-012 : une telle entreprise est en procédure
  de type inconnu, et cible. Les chiffres MD1 et MC1 précèdent la table des jugements de #388 ;
  ils se remesurent en prod après le rattrapage de la chaîne de nuit (#393).

### Écart avec le code

- Depuis le lot 4, `is_target` suit cette définition : une entreprise est cible quand la nature
  de ses jugements la dit en procédure (ADR-012 ; R19, R20, R91) ; sous plan ou close, elle ne
  l'est plus.
- Les procédures d'un SIREN absent de `companies` attendent la création de l'entreprise
  (`rattachements_en_attente`), faite par le fichier SIRENE mensuel ou l'API INSEE (ADR-013).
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
  d'affaires lu est le plus grand de tous les exercices, pas le dernier — `git grep -n "MAX(revenue)" -- app/Console/Commands/RebuildVendeurPotentielsCommand.php` ; lot 8 (#346).
- Dev (MT3, `lu_utc` 2026-11-03 15:26:55) : 258867 lignes dans `vendeur_potentiels`, dont 39741
  patrimoniales et 1645 en procédure collective selon le statut copié de l'entreprise liée à la
  reconstruction du 2026-11-02 à 23:45 UTC, patrimoniales comprises. MT4 (même heure) : 219126
  vendeurs non patrimoniaux, dont 1496 sont des cibles. Prod (MT3 et MT4,
  `database/audit/mesures-metier-a3-prod.txt`, `lu_utc` 2026-11-04 09:32:09) : 307962 lignes, dont
  49482 patrimoniales et 2140 en procédure collective ; 258480 vendeurs non patrimoniaux, dont 1940
  cibles.
- Prod : 300645 SIREN dans la population (mesure M11a,
  `database/audit/complement-scores-fusion-prod.txt`, lue le 2026-10-24 de 16:38:31 à 16:42:45 UTC,
  sortie sans `lu_utc`, heure dans `database/audit/preuves/vendeur_scores.md` ; `audit-base.md`,
  fiche `vendeur_scores`).

### Définition

Un vendeur est une entreprise que son dirigeant peut céder, et que l'on prospecte en parlant à ce
dirigeant. Elle remplit toutes ces conditions :

- elle est en activité ;
- elle a une taille minimale : au moins un salarié, ou un chiffre d'affaires positif au dernier
  exercice connu ;
- elle n'est pas en procédure (section Entreprise en difficulté) : celle-là est une cible, vendue
  par le tribunal, et le contact est l'administrateur ou le liquidateur ;
- elle n'est pas une société de détention (société civile immobilière, foncière ou autre société
  civile de détention, holding, gestion de fonds), quelle que soit sa taille : vendre une SCI,
  c'est vendre un immeuble, et la société qu'une holding détient est elle-même un vendeur possible.
  Leurs données restent gardées en base ;
- elle n'a pas vendu depuis moins de deux ans (section Entreprise qui a vendu) ; passé ce délai,
  elle redevient un vendeur.

Une entreprise fragile (section Entreprise en difficulté) reste un vendeur, marquée « fragile » :
son dirigeant reste le contact, et la fragilité peut le pousser à vendre.

Aucun signal n'est exigé pour entrer : les signaux classent les vendeurs, sans décider qui en est.

Validée par l'utilisateur le 2026-11-04.

Signaux qui classent, ceux qui ont annoncé une vente d'entreprise entière dans les deux ans sur le
passé : changement de capital, changements de dirigeant, chiffre d'affaires de 2 M€ ou plus, perte
au dernier exercice, changement de siège, ancienneté de 20 ans ou plus ; une annonce de mise en
vente au greffe ou dans un journal d'annonces légales place en tête, une autre annonce aide moins. Ne classent pas : le secteur, l'âge du dirigeant, le retard de dépôt
des comptes, la dissolution amiable, l'effectif. Points et niveaux : `DECISIONS.md`, ADR-016,
« Barème du score vendeur ». Validés par l'utilisateur le 2026-12-03.

### Donnée et source

- En activité, salariés, forme juridique et code NAF : le répertoire SIRENE de l'INSEE, fichier des
  unités légales, chargé chaque mois dans `sirene_entreprises` par `identite:charger-stock-sirene`,
  qui garde les unités actives, diffusibles ou partiellement diffusibles, de catégorie juridique
  `1…` (entrepreneurs individuels), `5…` (sociétés commerciales) ou `6…` (sociétés civiles et
  autres personnes morales inscrites) — ADR-013 de `DECISIONS.md`, § Stock des entreprises actives.
  Chargement de dev du 2026-08-17 (`SELECT MIN(imported_at), MAX(imported_at) FROM sirene_entreprises`,
  2026-11-04). Salariés : tranche d'effectif (`tranche_effectif`) de `01` à `53` ; `00` (aucun
  salarié au 31 décembre de l'année de la tranche, mais des salariés dans l'année) et `NN` (unité
  non employeuse, ou présumée telle faute de déclaration : 3113038 des 4318205 lignes de dev,
  `SELECT tranche_effectif, COUNT(*) FROM sirene_entreprises GROUP BY 1`, 2026-11-04) ne comptent
  pas ; sens des codes : ADR-015 de `DECISIONS.md`, § Effectifs.
- Depuis le lot 5, entrepreneurs individuels et sociétés civiles sont dans cette table ; les unités
  non diffusibles n'y sont pas, l'INSEE en interdisant la rediffusion : seule `companies` connaît
  celles qui y sont déjà. Depuis le lot 7, `companies.tranche_effectif` et `effectifs` y sont
  recopiés du même fichier (ADR-015, § Effectifs) : `effectifs = 0` vaut « aucun salarié » ou
  « inconnu », la tranche dit lequel ; en prod le 2026-11-30, 405818 entreprises portent une
  tranche, dont 88103 cibles, et 214555 la tranche `NN` (`database/audit/reprise-comptes-prod.txt`,
  M5). Les chiffres de MV1, mesurés avant le lot 5, ne comptent pas les entrepreneurs individuels ni
  les sociétés civiles.
- Chiffre d'affaires : `financial_data.revenue` du dernier exercice (`fiscal_year_end` le plus
  récent), du jeu des ratios BCE / INPI ou du PDF d'une cible (section Entreprise en difficulté,
  § Donnée et source). Les comptes se gardent par SIREN pour tout le périmètre suivi (ADR-015) ;
  `vendeur_potentiels` ne les lit encore que pour les entreprises de `companies`.
- Âge du dirigeant : le dirigeant principal (`Dirigeants\Regles\DirigeantPrincipal`), président,
  gérant, directeur général ou entrepreneur, jamais un liquidateur, lu au RNE, complété par la
  Recherche d'entreprises (ADR-015, § Dirigeant principal). En prod le 2026-11-30, l'âge est connu
  pour 14436 cibles sur 95702, dont 268 par le RNE, et 65021 cibles n'ont aucun mandat actif
  (`database/audit/reprise-dirigeants-prod.txt`, section 4 ; R32, R36).
- En procédure et fragile : l'état de procédure et les comptes de la section Entreprise en
  difficulté (mesure MD1). Une entreprise absente de `companies` n'a aucune annonce de procédure en
  base : elle est comptée hors procédure (couverture : réparations R1, R2 et R89). L'activité ne se
  lit que dans `sirene_entreprises` (chargement du 2026-08-17) : une société qu'il dit active, mais
  dont la dernière procédure en base est une clôture pour insuffisance d'actif, reste comptée par
  MV1 (cas non chiffrés par la mesure).
- Société de détention : les listes de l'ADR-006, catégories juridiques de détention et NAF `64.20`
  (holdings) et `66.30` (gestion de fonds), sans sa condition « ni salarié ni chiffre d'affaires » —
  `git grep -n -E "FORMES_DE_DETENTION = |NAF_DE_DETENTION = " -- app/Support/SocietePatrimoniale.php`.
  Depuis le lot 5, `sirene_entreprises` porte les sociétés civiles : la catégorie juridique y repère
  les sociétés civiles de détention, les NAF les holdings et la gestion de fonds.
- A vendu : section Entreprise qui a vendu, mesure MA1.
- La mesure MV1 (`database/audit/mesures-metier.sql`) écrit la règle.
- Chiffres (MV1 ; écartées dans l'ordre des lignes, chacune parmi les restantes) :

  | | dev | prod |
  |---|---|---|
  | sociétés actives de `sirene_entreprises` | 4318205 | 4318205 |
  | écartées : de détention | 216367 | 216367 |
  | écartées : sans taille | 2976169 | 2965783 |
  | écartées : en procédure | 13986 | 15199 |
  | écartées : ont vendu depuis moins de deux ans | 833 | 1425 |
  | vendeurs selon la définition | 1110850 | 1119431 |
  | dont avec au moins un salarié | 1110521 | 1108907 |
  | dont fragiles | 2880 | 17637 |
  | dont dans `companies` | 54766 | 125166 |
  | dont vendeurs du code (`vendeur_potentiels`, non patrimoniaux) | 66864 | 83505 |
  | vendeurs du code écartés par la définition | 70603 | 77223 |
  | vendeurs du code absents de `sirene_entreprises` | 80993 | 97752 |

  La définition compte quatre à cinq fois plus de vendeurs que le code (MT4 des mêmes fichiers :
  218460 en dev, 258480 en prod), et le tiers environ des vendeurs du code en sont. La taille vient presque
  toute des salariés : le chiffre d'affaires n'est connu que pour les entreprises de `companies`,
  plus nombreuses à avoir des comptes en prod (section Entreprise en difficulté, MD1). Les
  vendeurs du code absents de `sirene_entreprises` sont des entreprises individuelles, des
  sociétés civiles, des sociétés fermées ou non diffusibles depuis le chargement (supposé, non
  mesuré par motif). Dev : `database/audit/mesures-metier-a3-dev.txt`, `lu_utc` 2026-11-04
  09:27:42 ; aucune tâche d'écriture n'a tourné de `listings:geocode` (07:30 UTC, qui n'écrit pas
  `listings.siren`) à la mesure, la suivante étant `bodacc:scan` à 10:00 UTC
  (`SELECT command, ran_at FROM cron_runs WHERE ran_at >= '2026-11-03 20:00:00' AND command NOT LIKE '%warm%'` ;
  `docker compose exec -T app php artisan schedule:list --timezone=UTC`) ; `companies` n'avait pas
  été écrite depuis 03:01:36 UTC, `bodacc_scan` depuis 04:23:12, `ma_news` depuis 05:30:21,
  `bodacc_announcements` depuis le 2026-11-03 10:02:57, `financial_data` depuis le 2026-05-01
  (`MAX(updated_at)`), `vendeur_potentiels` datait de la reconstruction du 2026-11-03 à 23:45:00
  UTC (`MAX(rebuilt_at)`), `sirene_entreprises` du chargement du 2026-08-17, et la file d'attente
  était vide (`jobs`). Prod : `database/audit/mesures-metier-a3-prod.txt`, `lu_utc` 2026-11-04
  09:33:40, lancée par Claude à la demande de l'utilisateur, dans le créneau de l'en-tête : mêmes
  tâches et horaires qu'en dev (`git diff --stat origin/main origin/preprod -- bootstrap/app.php`,
  vide), aucune tâche d'écriture prévue entre 07:30 et 10:00 UTC ; la file d'attente et les
  écrans ont pu écrire `companies` : non vérifié, la commande accordée sur le serveur étant la
  seule mesure. Même nombre de sociétés actives en dev et en prod : même chargement de
  `sirene_entreprises` (supposé, `imported_at` non lu en prod).

### Écart avec le code

- Le code exige, pour entrer, une annonce de modification au BODACC depuis 24 mois ; la définition
  n'exige aucun signal —
  `git grep -n -E "subMonths\(24\)|'modification'" -- app/Console/Commands/CalculateVendeurScoresCommand.php`
  — aucune réparation encore (lot 8, #346).
- Aucune taille minimale —
  `git grep -n -E "effectif|tranche|revenue" -- app/Console/Commands/CalculateVendeurScoresCommand.php`
  (vide) — aucune réparation encore (lot 8).
- Une entreprise en procédure reste vendeur : 1645 lignes de `vendeur_potentiels` en procédure
  collective en dev, 2140 en prod (MT3) — aucune réparation encore (lot 8).
- Les sociétés de détention ne sont marquées que sans salarié ni chiffre d'affaires connu, et restent
  visibles par un filtre explicite, la recherche rapide et la fiche (ADR-006) ; la définition les
  exclut toutes — `git grep -n "AND COALESCE" -- app/Support/SocietePatrimoniale.php` — l'ADR-006
  ne change pas dans ce ticket : changement au lot 8 (#346).
- Le retrait des « déjà cédés » vise les acquéreurs d'une cession de fonds de 2024 ou 2025, années
  écrites en dur, au lieu des entreprises qui ont vendu depuis moins de deux ans — réparation R11,
  qui devient un critère au lot 8.
- Le niveau « fragile » n'existe pas (section Entreprise en difficulté, § Écart avec le code) : la
  marque ne peut pas se poser — lot 4 (#342) et lot 8.
- Le chiffre d'affaires lu est le plus grand de tous les exercices, pas celui du dernier —
  `git grep -n "MAX(revenue)" -- app/Console/Commands/RebuildVendeurPotentielsCommand.php` — le
  lot 7 écrit des comptes justes (#193, ADR-015) mais ne touche pas cette lecture, qui relève des
  scores et de la prédiction (lot 8, #346).
- Une entreprise individuelle ou une société civile non diffusible absente de `companies` n'est
  connue d'aucune table (§ Donnée et source) — aucune source retenue (ADR-014 de `DECISIONS.md`).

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
    Dev (MT6, `lu_utc` 2026-11-03 15:26:56) : 79015 SIREN distincts sur 2024 et 2025. Prod (MT6,
    `database/audit/mesures-metier-a3-prod.txt`, `lu_utc` 2026-11-04 09:32:10) : 79015.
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
    2026-11-03). Prod (MT5, `database/audit/mesures-metier-a3-prod.txt`, `lu_utc` 2026-11-04
    09:32:10) : 416 SIREN distincts, dont 46 dans `vendeur_potentiels`.
  - `ma_news` : articles de presse sur une opération (acquisition, fusion, cession, rachat, prise
    de participation, reprise ou levée de fonds ; une levée de fonds n'est pas une vente), SIREN
    résolu sur la cible de l'opération, avec un indice de confiance —
    `git grep -n "validTypes" -- app/Services/MaNews/MaNewsExtractor.php` ;
    `git grep -n -E "Résolution SIREN|siren_confidence" -- database/migrations/2026_05_26_000001_create_ma_news_table.php`.
    Dev (MT5, même heure) : 72 SIREN distincts, dont 22 dans `vendeur_potentiels`. Prod (MT5, même
    fichier et heure que ci-dessus) : 23 SIREN distincts, dont 13 dans `vendeur_potentiels`.

### Définition

Une entreprise a vendu quand toute son activité change de propriétaire, ce que constate l'une de
trois preuves publiées :

- un article de presse sur un rachat, une acquisition, une reprise ou une cession dont elle est
  l'entreprise vendue ; une levée de fonds, une prise de participation minoritaire ou une fusion
  n'en sont pas ;
- un jugement qui arrête un plan de cession : le tribunal vend l'entreprise en procédure à un
  repreneur. La vente est marquée « vente judiciaire » ; une résolution du plan de cession publiée
  ensuite l'annule ;
- la vente de son fonds de commerce, l'entreprise étant le vendeur (le cédant). La vente est
  marquée « vente de fonds » : les cessions de fonds sont au mieux une cible secondaire du produit
  (`audit-base.md`, § Synthèse pour B1). Un apport ou une attribution n'est pas une vente.

La vente d'une partie seulement de l'activité (un fonds secondaire, un établissement parmi
plusieurs) n'est pas une vente de l'entreprise. Un changement de dirigeant n'est pas une preuve :
c'est un signal pour le score (lot 8, #346).

La vente est datée du jour de publication de sa preuve (article, annonce). L'entreprise sort des
vendeurs pendant deux ans à compter de cette date, marquée « a vendu le … », puis peut y revenir
(section Vendeur).

Validée par l'utilisateur le 2026-11-04.

### Donnée et source

- Presse : `ma_news`, articles jugés pertinents (`is_relevant = 1`) dont l'opération
  (`type_operation`) est `rachat`, `acquisition`, `reprise` ou `cession`, au SIREN résolu sur la
  cible de l'opération (`siren` ; l'indice `siren_confidence` n'est pas filtré), datés par
  `date_publication` — `git grep -n "validTypes" -- app/Services/MaNews/MaNewsExtractor.php`. Le
  type ne dit pas si une prise de participation donne le contrôle : `prise_participation` n'est pas
  comptée.
- Tribunal : `bodacc_announcements`, famille « Procédures collectives », nature du jugement
  « Jugement arrêtant un plan de cession » (`jugement.nature`, 3e segment de `content` : section
  Entreprise en difficulté, § Donnée et source), datée par `date`, la date de parution du BODACC —
  `git grep -n "'dateparution'" -- app/DTO/Bodacc/BodaccAnnouncementDto.php`. Annulée par une
  annonce de même date ou plus récente qui cite la résolution du plan de cession. Seules les
  entreprises de `companies` ont leurs annonces en base (réparations R1 et R2).
- Fonds : `bodacc_scan` à `type_annonce = 'cession_fonds'` (BODACC A), hors rectificatif et
  annulation (`sous_type`), hors catégories « Apport… » et « Attribution… » (`categorie_vente`,
  même règle que le périmètre marché du module Cessions —
  `git grep -n -E "NOT LIKE 'Apport%'" -- app/Repository/CessionsRepository.php`), datée par
  `date_publication`. Le vendeur est le premier précédent propriétaire du JSON de l'annonce
  (`bodacc_raw`, `fields.listeprecedentproprietaire`, `personne.numeroImmatriculation.numeroIdentification`,
  SIREN à 9 chiffres une fois les espaces retirés), pas `siren`, qui est l'acquéreur ; une annonce
  dont le cédant est aussi l'acquéreur ne compte pas.
- Toute l'activité : aucune source ne dit si le fonds vendu était toute l'activité du cédant ;
  `qualiteEtablissement` (établissement principal ou secondaire) le dit pour l'acquéreur. La mesure
  ne compte donc comme vente de fonds que la cession suivie d'une radiation du cédant publiée au
  BODACC (`bodacc_scan`, `type_annonce = 'radiation'`, même date ou plus tard) : borne basse. Elle
  donne aussi le nombre de tous les cédants : borne haute.
- La mesure MA1 (`database/audit/mesures-metier.sql`) écrit la règle, sur les deux dernières
  années ; MV1 la reprend pour retirer des vendeurs les entreprises qui ont vendu.
- Chiffres (MA1, preuves publiées depuis le 2026-11-04 moins deux ans ; dev `lu_utc` 2026-11-04
  09:29:26, prod 09:36:00 ; mêmes fichiers et conditions que MV1, section Vendeur, § Donnée et
  source) :

  | | dev | prod |
  |---|---|---|
  | entreprises qui ont vendu | 5572 | 6608 |
  | par un article de presse | 31 | 7 |
  | par un jugement arrêtant un plan de cession | 158 | 158 |
  | par une vente de fonds suivie de la radiation du cédant (borne basse) | 5383 | 6443 |
  | cédants de toutes les ventes de fonds (borne haute, non comptés comme vente) | 52869 | 53295 |
  | dont dans `companies` (parmi celles qui ont vendu) | 772 | 2087 |
  | dont vendeurs du code (parmi celles qui ont vendu) | 575 | 826 |

  Les ventes de fonds font presque tout le compte, alors que le produit les tient pour secondaires :
  les ventes d'entreprise par la presse et par le tribunal sont rares en base. La presse est plus
  fournie en dev qu'en prod (MT5 : 76 SIREN contre 23, `database/audit/mesures-metier-a3-dev.txt`
  et `-prod.txt`) : en prod, les articles arrivent et sont jugés, mais leur SIREN n'est presque
  jamais résolu. Octobre 2026 : 105 articles pertinents et 5 SIREN en prod, 91 et 48 en dev ;
  septembre : 97 articles pertinents et aucun SIREN en prod
  (`SELECT DATE_FORMAT(created_at, '%Y-%m'), COUNT(*), SUM(claude_processed), SUM(is_relevant), COUNT(DISTINCT NULLIF(siren, '')) FROM ma_news GROUP BY 1`,
  dev et prod, 2026-11-04 ; `ma:watch-rss` a tourné en prod le 2026-11-04 à 05:30:19 UTC,
  `cron_runs`). Cause de l'échec de la résolution : inconnue. Entre la borne basse et la borne haute, 47000 cédants
  environ ont vendu un fonds sans radiation publiée : vente d'une partie de l'activité, ou de toute
  l'activité sans radiation encore, la source ne permet pas de trancher (§ Écart avec le code).

### Écart avec le code

- Le code n'a aucune notion d'entreprise qui a vendu (§ Aujourd'hui dans le code) — aucune
  réparation encore (lot 8, #346).
- Son seul « déjà cédé » retire l'acquéreur d'une cession de fonds, pas le cédant, et seulement sur
  2024 et 2025 — réparation R11.
- Le cédant d'une cession de fonds n'est lu nulle part —
  `git grep -n -i "listeprecedent" -- app` (vide) — réparation R11 ; dans les annonces greffe et
  JAL de `listings`, le SIREN de l'acquéreur est parfois pris pour celui du cédant — réparation
  R69 (lot 9, #347).
- Le « plan de cession ouvert » retient toute annonce qui contient « plan de cession », sans nature
  du jugement ni date ; la définition ne retient que le jugement qui arrête le plan, sans
  résolution ensuite — réparation R12.
- La presse n'est montrée que comme mention sur la fiche, pas lue comme une vente —
  `git grep -n "function getMaNewsMentions" -- app/Repository/VendeurRepository.php` — aucune
  réparation encore.
- Les annonces greffe et JAL de `listings`, des ventes de fonds faites, sont lues comme des mises en
  vente — réparation R74.
- La vente d'une partie de l'activité ne se distingue pas de celle de toute l'activité, faute de
  source : le BODACC ne dit pas si le fonds cédé est toute l'activité — aucune source retenue
  (ADR-014 de `DECISIONS.md`).
