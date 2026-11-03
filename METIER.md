# Définitions du métier

Ce document dit ce que Cimeo appelle une entreprise en difficulté, une cible, un vendeur et une entreprise qui a vendu. Chaque section décrit d'abord ce que le code fait aujourd'hui ; la définition validée par l'utilisateur vient ensuite (tickets A2 et A3 du lot 1). Une règle qui applique une de ces notions s'écrit d'après sa définition, jamais d'après le code actuel. Une relecture par une personne qualifiée reste possible plus tard, hors du lot 1. Chaque chiffre cite son fichier de mesure et son heure de lecture (`lu_utc`).

Chiffres MT1 à MT6 : `database/audit/mesures-metier-a1-dev.txt`, base de dev, lus le 2026-11-03 de
15:26:55 à 15:26:56 UTC, requête `database/audit/mesures-metier.sql`. Aucune tâche qui écrit les
tables lues ne tournait : aucune n'est planifiée entre 15:10 et 15:27 UTC hors des tâches de
réchauffage du cache (`docker compose exec -T app php artisan schedule:list --timezone=UTC`), et la
dernière tâche d'écriture du jour, `bodacc:reenrich-cession-naf` (15:00 UTC), s'était terminée à
15:10:09 UTC (`SELECT command, ran_at FROM cron_runs WHERE ran_at >= '2026-11-03 10:00:00'` ;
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
  import ne tourne que sur demande, par le bouton de la page Mes données ou la commande
  `opportunities:enrich`, qui n'est pas planifiée —
  `git grep -n "enrichCompany(" -- app/Http/Controllers/MesDonneesController.php app/Console/Commands/EnrichTopOpportunities.php` ;
  `git grep -n "opportunities:enrich" -- bootstrap/app.php` (vide).
- `healthy` se pose sans preuve de bonne santé. Le qualificateur l'écrit quand l'entreprise n'a
  aucune annonce BODACC, y compris quand l'appel au BODACC échoue, la réponse n'étant pas testée —
  `git grep -n -B2 "'health_status'\] = 'healthy'" -- app/Services/Company/CompanyQualifier.php` —
  réparation R92 (`database/audit/reparations.md`).
  `bodacc:sync-vendeurs` l'écrit d'office sur chaque entreprise qu'il crée depuis les annonces de
  modification —
  `git grep -n "'modification' =>" -- app/Console/Commands/SyncVendeursToCompaniesCommand.php`.
  La recherche par SIREN affiche `healthy` pour une entreprise active de l'Annuaire, sans l'écrire
  en base ; la ligne qu'elle crée porte `unknown` —
  `git grep -n "'health_status'" -- app/Http/Controllers/Company/CompanyLookupController.php`
- Le statut réduit la valorisation : coefficient de 0.15 à 0.30 en liquidation selon la méthode,
  0.75 ou 0.85 en `in_difficulty`, 1.0 en `healthy`, 0.50 ou 0.60 pour un statut inconnu —
  `git grep -n -E "=> +[01]\.[0-9]+," -- app/Services/Valuation/HealthCoefficients.php`
- Les raisons de difficulté sont une donnée à part, `difficulty_reasons`, écrite par
  l'enrichissement Légifrance. Le score d'opportunité les compte (critère « Gravité des
  difficultés », sur 10) et pénalise `insolvency` —
  `git grep -n "DifficultyReason::updateOrCreate" -- app/Services` ;
  `git grep -n -E "reasonsCount =|whereIn\('reason'" -- app/Services/Scoring/Criteria/DifficultyCriterion.php`
- Dev (MT2, `lu_utc` 2026-11-03 15:26:55) : 240658 entreprises non supprimées, dont 29529
  `liquidation`, 14719 `judicial_recovery`, 1103 `collective_procedure`, 0 `in_difficulty`, 181922
  `healthy` et 13385 `unknown`. Aucune entreprise de dev n'est donc « en difficulté » au sens de
  `in_difficulty` ; les 45351 en procédure collective sont toutes des cibles (MT1).

## Cible

### Aujourd'hui dans le code

- Une cible est une ligne de `companies` à `is_target = 1`. Seul `CompanyQualifier` l'écrit à
  vrai ; `bodacc:sync-vendeurs` et la recherche par SIREN créent des lignes à 0 —
  `git grep -n -E "'is_target'\s*=>|->is_target\s*=[^=]|AS is_target" -- 'app/*.php'`
- Le qualificateur trie les annonces BODACC de l'entreprise de la plus récente à la plus ancienne et
  s'arrête à la première dont le texte (type, famille, contenu et champs du JSON) contient un
  mot-clé : « liquidation judiciaire », « liquidation » ou « clôture pour insuffisance d'actif »
  donnent `liquidation` ; sinon « redressement judiciaire », « redressement » ou « continuation »
  donnent `judicial_recovery` ; sinon « sauvegarde » donne `collective_procedure`. Cette annonce
  fixe le statut, le type et la date de la procédure, et fait de l'entreprise une cible —
  `git grep -n -E "LIQUIDATION_KEYWORDS|JUDICIAL_RECOVERY_KEYWORDS|SAFEGUARD_KEYWORDS|'is_target'\] = true" -- app/Services/Company/CompanyQualifier.php`
- « La plus récente » est la plus récente qui contient un mot-clé, pas la dernière annonce : une
  annonce plus récente sans mot-clé est sautée —
  `git grep -n -E "sortByDesc|continue;|break;" -- app/Services/Company/CompanyQualifier.php`
- La qualification est réécrite à chaque synchronisation de l'entreprise : avec des annonces mais
  aucune à mot-clé, `is_target` repasse à 0 et le statut à `unknown` ; sans aucune annonce, à 0 et
  `healthy` (section Entreprise en difficulté) —
  `git grep -n -A8 "function updateCompanyStatus" -- app/Services/Company/CompanyQualifier.php`.
  La synchronisation passe par `CompanySynchronizer` : `bodacc:scan` (planifiée), la fiche
  entreprise, l'enrichissement du module Vendeur et la file d'attente (`SyncCompanyJob`) —
  `git grep -n -E "CompanySynchronizer|SyncCompanyJob::dispatch" -- app`
- Seules les annonces à mot-clé sont gardées dans `bodacc_announcements`, par les mêmes listes —
  `git grep -n "announcementQualification\['is_collective_procedure'\]" -- app/Repository/CompanyRepository.php`
- Les mots-clés ne lisent pas la famille de l'avis : « liquidation » prend aussi une liquidation
  amiable ou une annonce hors procédure collective —
  réparation R19 (`database/audit/reparations.md`).
- Une clôture pour insuffisance d'actif est un mot-clé de liquidation : une entreprise dont la
  procédure est close reste cible — réparation R91 (`database/audit/reparations.md`). Prod
  (PA9b, `lu_utc` 2026-10-31 19:44:22) : 10264 des 49314 cibles ont une clôture pour dernière
  procédure en base — `database/audit/complement-population-a-cibles-closes-prod.txt` ;
  `audit-base.md`, § Population A.
- Être cible déclenche le score d'opportunité et la valorisation de nuit, qui ne calculent que les
  cibles —
  `git grep -n "is_target" -- app/Console/Commands/CalculateOpportunityScoresCommand.php app/Console/Commands/CalculateValuationsCommand.php`
- Dev (MT1, `lu_utc` 2026-11-03 15:26:55) : 45351 cibles, dont 29529 `liquidation`, 14719
  `judicial_recovery`, 1103 `collective_procedure`, et aucune `in_difficulty`, `healthy` ni
  `unknown`. Les comptes par statut égalent ceux de toutes les entreprises (MT2) : en dev, cible et
  procédure collective désignent les mêmes lignes.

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
  prod, 2026-10-25 : 7861 des 8052 SIREN retirés sont des acquéreurs (`audit-base.md`, fiche
  `vendeur_scores`, défaut (6), mesure M23).
- Chaque vendeur reçoit un score de probabilité de cession, qui le classe sans décider de la
  population —
  `git grep -n "description = " -- app/Console/Commands/CalculateVendeurScoresCommand.php`
- La liste servie est `vendeur_potentiels`, recréée chaque nuit sur la même population. Elle
  marque `is_patrimonial` les sociétés de détention (SCI, foncières, holdings) : forme juridique de
  détention ou NAF de holding ou de gestion de fonds, et ni salarié ni chiffre d'affaires connu (ADR-006 de
  `DECISIONS.md`) —
  `git grep -n -E "FORMES_DE_DETENTION = |NAF_DE_DETENTION = |COALESCE" -- app/Support/SocietePatrimoniale.php`.
  Les lectures du module les écartent (`is_patrimonial = 0`), sauf filtre explicite et sauf la
  recherche rapide, volontairement sans ce filtre —
  `git grep -n -E "is_patrimonial|SANS filtre patrimonial" -- app/Repository/VendeurRepository.php`. Le chiffre
  d'affaires lu est le plus grand de tous les exercices, pas le dernier — `git grep -n "MAX(revenue)" -- app/Console/Commands/RebuildVendeurPotentielsCommand.php` ; #193.
- Dev (MT3, `lu_utc` 2026-11-03 15:26:55) : 258867 lignes dans `vendeur_potentiels`, dont 39741
  patrimoniales et 1645 dont l'entreprise liée est en procédure collective, patrimoniales
  comprises. MT4 (même heure) : 219126 vendeurs non patrimoniaux, dont 1496 sont des cibles.
- Prod : 300645 SIREN dans la population le 2026-10-24 (`audit-base.md`, fiche `vendeur_scores`,
  mesure M11a).

## Entreprise qui a vendu

### Aujourd'hui dans le code

- Aucune règle ne dit qu'une entreprise a vendu : ni colonne, ni drapeau —
  `git grep -n -i -E "a_vendu|has_sold|is_sold|deja_cede|already_sold|sold_at|cede_le" -- app database/migrations`
  (vide).
- Deux règles s'en approchent :
  - le retrait des cessions de fonds de la population vendeur (section Vendeur), qui retire des
    acquéreurs au lieu des cédants — réparation R11 (`database/audit/reparations.md`) ;
  - le « plan de cession ouvert » (vente judiciaire en cours) : les SIREN dont une annonce de
    `bodacc_announcements` contient « plan de cession ». C'est la seule donnée de vente portée par
    l'entreprise cédée ; elle donne un drapeau sur la fiche, la carte et les Opportunités (filtre
    `plan_cession_only`) —
    `git grep -n -E "function getPlanCessionSirens|'%plan de cession%'" -- app/Repository/VendeurRepository.php` ;
    `git grep -n "plan_cession_only" -- app/Repository/CompanyRepository.php`. Non mesuré par MT1 à
    MT6 (#354).
- Quatre données d'une vente existent déjà :
  - `bodacc_scan` à `type_annonce = 'cession_fonds'` : vente d'un fonds de commerce ; `siren` est
    celui de l'acquéreur, le cédant n'apparaît qu'en texte libre (`origineFonds`) —
    `git grep -n "origineFonds" -- app/Console/Commands/SyncVendeursToCompaniesCommand.php`.
    Dev (MT6, `lu_utc` 2026-11-03 15:26:56) : 79015 SIREN distincts sur 2024 et 2025.
  - `bodacc_scan.cession_type` : cession judiciaire ou amiable, posée par `cessions:classify`, qui
    n'est pas planifiée —
    `git grep -n "cessions:classify" -- app/Console/Commands/ClassifyCessionsCommand.php bootstrap/app.php`.
  - `listings` : annonces de mise en vente ; SIREN posé par `listings:resolve-sirens`, ou dès le
    relevé pour les sources greffe et JAL —
    `git grep -n "upsertListingWithSiren" -- app/Services`. Une mise en vente, pas une vente. La liste des vendeurs en garde la trace (`has_active_listing`,
    `has_official_listing`) —
    `git grep -n -E "any_active|any_official" -- app/Console/Commands/RebuildVendeurPotentielsCommand.php`.
    Dev (MT5, `lu_utc` 2026-11-03 15:26:56) : 456 SIREN distincts, dont 37 dans
    `vendeur_potentiels`.
  - `ma_news` : articles de presse sur une opération (acquisition, fusion, cession, rachat, prise
    de participation), SIREN résolu sur la cible de l'opération, avec un indice de confiance —
    `git grep -n -E "type_operation|Résolution SIREN|siren_confidence" -- database/migrations/2026_05_26_000001_create_ma_news_table.php`.
    Dev (MT5, même heure) : 72 SIREN distincts, dont 22 dans `vendeur_potentiels`.
