# Réparations trouvées par l'audit de la base

Correctifs de code et reprises de données que les audits D1c à D1g relèvent, hors chantiers de
structure (B1, #199). Chaque fiche d'`audit-base.md` y renvoie par `R<n>`. Décision du
2026-10-22 : aucune réparation ni création d'issue avant la fin des audits, urgences comprises ;
le tri, l'ordre et la création se décident avec la synthèse D1h (#293), par
`/kickster:plan-chapitre`. Les défauts et leurs preuves sont dans `database/audit/preuves/` ;
brouillons d'issues déjà écrits pour R1 à R3, et leur relecture : `database/audit/brouillons/`.

Gravité : **cassé** (une fonction ne marche pas, les données s'abîment chaque jour), **faux**
(donnée fausse affichée ou calculée), **interne** (sans effet visible).

## D1c — Annonces BODACC (#288)

| R | Réparation | Défauts (fiche) | Gravité | Ordre |
|---|---|---|---|---|
| R1 | Rendre à leur entreprise les annonces d'un SIREN dont l'appel INSEE échoue, et reprendre les 102058 annonces de l'entreprise au SIREN vide (à découper de #192) | bodacc_announcements (1) | cassé | avant ou avec R2 |
| R2 | Garder toutes les procédures collectives repérées par le scan BODACC quotidien | bodacc_sync_queue (1), scan_histories (2), bodacc_announcements (2) | cassé | après ou avec R1 |
| R3 | Ne plus effacer chaque nuit les champs SIRENE des annonces BODACC, et reprendre noms et numéros d'annonce depuis le JSON brut | bodacc_scan (3), (5), (6), (10), noms vides à réponse valide de (4) | cassé | avant tout chantier sur le JSON brut |
| R4 | Écrire sans échec les raisons « fraude » et « défaillance d'exploitation » | difficulty_reasons (2) | cassé | — |
| R5 | Afficher le détail des procédures collectives sur la fiche entreprise | bodacc_announcements (7) | cassé | — |
| R6 | Tirer les événements de la chronologie de la nature du jugement | procedure_timeline (3), (4), (5) | faux | avant R9 |
| R7 | Ne plus tirer l'insolvabilité de la seule procédure | difficulty_reasons (5) | faux | avant R8 |
| R8 | Recalculer chronologie et raisons quand une procédure arrive, sans sauter d'entreprise (lié à #196) | procedure_timeline (1), (2), difficulty_reasons (3), (4), (8) | faux | après R6 et R7 |
| R9 | Qualifier les annonces BODACC par leur famille d'avis et requalifier les 9509 `other` qui sont des procédures | bodacc_announcements (3) | faux | après R6, avant la purge B1 |
| R10 | Réenrichir les annonces 2022-2023 marquées enrichies sur un refus de l'INSEE (407568 lignes, environ 10 jours au débit des crons) | bodacc_scan (4), bouton « Enrichir SIRENE » | faux | après R3 |
| R11 | Retirer de la population vendeur les cédants, pas les acquéreurs | bodacc_scan (11) | faux | — |
| R12 | Dater et borner le badge « Plan de cession » | bodacc_announcements (6) | faux | — |
| R13 | Lire toutes les annonces BODACC d'une entreprise (plafond de 50) | bodacc_announcements (9) | faux | — |
| R14 | Garder l'identifiant, le numéro et le tribunal des annonces de procédure (à cadrer avec #198) | bodacc_announcements (10), procedure_timeline (6) | faux | — |
| R15 | Rendre juste le journal des passages du scan BODACC quotidien | scan_histories (1), (3) | faux | après R2 |
| R16 | Rendre justes les comptes et la liste des crons de la page Admin | difficulty_reasons (2), (6), chantier B1 de bodacc_sync_queue ; la liste des crons, écrite en dur, affiche `--delay=300` pour les enrichissements SIRENE de 02:00 et 03:00, planifiés à `--delay=2000` (`grep -n -e "year=2025 --limit=10000 --delay=" -e "year=2024 --limit=10000 --delay=" app/Services/AdminStatusService.php bootstrap/app.php`) | faux | — |
| R17 | Rendre visibles les échecs des tâches planifiées | bodacc_scan_jobs (5), `cron_runs` sans message d'erreur | interne | — |
| R18 | Écarter du score vendeur les dates de création SIRENE aberrantes | bodacc_scan (15) | faux | — |

Rattachés à une issue ouverte, sans réparation nouvelle :
- bodacc_scan (1), module Vendeur figé depuis le 2026-09-04 : #296 (cause prouvée le 2026-10-22).
- bodacc_scan (2) et (13), bodacc_scan_jobs (1) à (4) : #297.
- bodacc_scan (7), cessions 2026 non classées, et (16), bascule d'année 2027 : #196.
- bodacc_scan (8) et (9), fonction et âge du dirigeant : #194, à étendre aux lecteurs de `bodacc_scan`.
- bodacc_scan (12), totaux de cessions selon la page : #200.
- bodacc_scan (14), cartes sans Corse ni outre-mer : #192, Corse à ajouter.
- difficulty_reasons (1), date de détection : #298.
- bodacc_announcements (5) et (11) : #204 ; de même la vue d'ensemble du module Cessions calculée dans la requête HTTP (hors fiche : `database/audit/preuves/bodacc_scan.md`, Q8-15).

## D1d — Entreprises (#289)

Chiffres de prod du 2026-10-24 sauf mention ; preuves dans `database/audit/preuves/<table>.md`,
mesures dans `database/audit/complement-entreprises-prod.txt` et
`database/audit/complement-entreprises-relecture-prod.txt`. Constat d'ensemble, pour la synthèse
D1h : plusieurs sources (INSEE, Annuaire, INPI, DataInfogreffe) écrivent les mêmes colonnes sans
règle de priorité (R21, R22, R37, R38, #193, #195) ; les réponses des services externes ne sont
pas contrôlées (R1, R31, #193) ; les contrôles disent « tout va bien » à tort (R16, R40).

| R | Réparation | Défauts (fiche) | Gravité | Ordre |
|---|---|---|---|---|
| R19 | Qualifier les cibles par la famille d'avis de leurs annonces, et requalifier les 2881 cibles en `liquidation` sans procédure collective (seules 95 viennent d'une « liquidation amiable ») | companies (2) | faux | après R1 et R9 |
| R20 | Requalifier les cibles calculées avant la règle « annonce la plus récente » (au moins 31448 des 48506) | companies (3) | faux | après R19 |
| R21 | Ne plus effacer adresse, code postal et ville à la resynchronisation INSEE, et reprendre les 1427 lignes vidées (729 cibles) ; le test INSEE simule une clé absente des vraies réponses | companies (4) | cassé | avant R26 |
| R22 | Remettre dans leur sens `activity`, `status`, `legal_form` et `ape_label` (52103 `activity` à nom de nomenclature) | companies (7) | faux | — |
| R23 | Écrire le nom des entreprises insérées par `bodacc:sync-vendeurs` (1929 noms vides) | companies (8) | faux | — |
| R24 | Afficher proprement les valeurs non diffusibles (7619 codes postaux, 6301 noms) | companies (9) | faux | avec #192 |
| R25 | Écarter à l'écriture les dates de création aberrantes de `companies` (1154 au 1900-01-01, 2 dans le futur) | companies (11) | faux | avec R18 |
| R26 | Débloquer le géocodage : 639 entreprises en échec occupent le lot quotidien de 500 ; 22522 des 48506 cibles et 114575 des 116424 vendeurs sans point sur les cartes | companies (12) | cassé | après R21, avec R40 |
| R27 | Ne plus écrire la date d'insertion comme dernière synchronisation (lignes `bodacc_sync` et `bodacc_sync_cession`) | companies (14) | interne | — |
| R28 | Ne plus envoyer `inpi_raw` au navigateur (fiche, `GET /api/companies`, `POST /companies/search`, `GET /api/opportunites`) : 2268 entreprises avec des dates de naissance au mois près, des noms et des communes de domicile, visibles de tout compte connecté. Défaut de sécurité ; sans issue immédiate, choix de l'utilisateur du 2026-10-24 | companies (15) | cassé | avant tout chantier sur `inpi_raw` |
| R29 | Rétablir l'export « Toutes les entreprises » (route `/api/companies/export` inexistante, 404 depuis le 2025-12-13) | companies (17) | cassé | — |
| R30 | Exclure les lignes retirées de trois lectures de `companies` (`CessionsRepository:916`, `EntreprisesController:65` et `:155`) | companies (18) | interne | — |
| R31 | Choisir le dirigeant par sa fonction, et non le premier pouvoir : 1692 cibles affichent le liquidateur en « Directeur Général », avec son âge | company_officers (2) | faux | avec #194 |
| R32 | Calculer la couverture de l'âge affichée sur la carte (« 89 % » écrit en dur, 65 % mesurés) | company_officers (4) | faux | après #194 |
| R33 | Ne lister qu'une fois la même personne sur la fiche (34082 couples, 24907 cibles) | company_officers (5) | faux | — |
| R34 | Poser la fin de mandat des dirigeants partis (aucune ligne inactive hors Pappers) | company_officers (6) | faux | avec #194 |
| R35 | Écarter les dates de naissance implausibles (14 lignes hors 18 à 110 ans) | company_officers (7) | faux | avec R18, R25 |
| R36 | Réenrichir par l'Annuaire les 386 cibles enrichies avant l'écriture des dirigeants | company_officers (8) | interne | — |
| R37 | Nommer la vraie source des comptes et des dirigeants (pastille, filtre, coche « Pappers ») | company_officers (10), financial_data (7) | faux | avec R16 |
| R38 | Ne garder qu'un exercice par année et par entreprise (1376 couples en double) | financial_data (3) | faux | avec #193 |
| R39 | Ne plus appliquer le malus de liquidité sur un ratio jamais écrit (8304 valorisations de cibles, environ −5 %), et revoir `ValuationGoldenTest` | financial_data (8) | faux | avec #193, avant le chantier B1 de `financial_data` |
| R40 | Arrêter les reprises sans fin des entreprises en échec (663813 journaux d'échec ou partiels en 30 jours, dont 458889 échecs Annuaire pour 63395 entreprises), et garder le dernier succès à la purge | enrichment_logs (2), (3) | cassé | avant tout changement de `logs:purge` |

Rattachés à une réparation déjà listée, sans numéro nouveau :
- companies (1), entreprise au SIREN vide, cible `judicial_recovery` au score 70 : R1.
- company_officers (9), financial_data (7) pour la tuile Admin, enrichment_logs (1), page Admin aveugle aux échecs (882129 journaux `failed` ou `partial`) : R16, à étendre à l'encart « Erreurs récentes » et au « Dernier appel ».
- enrichment_logs (2), échecs de Légifrance : R4.

Rattachés à une issue ouverte :
- companies (5) et (6), effectifs : #195 ; 193521 des 240568 effectifs à 0 sont des non-employeurs SIRENE (tranche `NN` ou `00`), et non des effectifs inconnus.
- companies (9) pour le département et (10), outre-mer : #192, pseudo-département `[N` à ajouter à son cadrage ; companies (18), ré-ajout d'un SIREN retiré : #192.
- companies (13), score reprise figé : #196.
- companies (16), `POST /companies/{siren}/sync` sans validation ni limite (défaut de sécurité, procédures rangées chez l'entreprise au SIREN vide) : #202.
- company_officers (1) et (3), fonctions et âge : #194.
- financial_data (1), (2), (4), (5), (6), comptes faux, mêlés, figés, Infogreffe et « dernier CA » : #193 ; (9), comptes Pappers disparus : sans réparation, Pappers étant retiré par l'ADR-014 de `DECISIONS.md` (lot 7, #345).
- company_documents (1) et data_coverage_stats (1), tables vides : chantier B1 (#199).

Trouvaille pour D1c (#288, fermé) : le dirigeant de `bodacc_scan` porte aussi le code INPI `40`
(liquidateur), et son âge nourrit le critère d'âge du score vendeur (30 points sur 100) ; dev,
2026-10-24 : 12067 lignes de `vendeur_potentiels` à dirigeant de code `40`, dont 12064 avec un âge.
Le défaut (8) de la fiche `bodacc_scan` le sous-estime ; à joindre à #194 avec R31 —
`database/audit/preuves/company_officers.md`, Q9.

Trouvaille pour D1e (#290) : 4321 des 48135 scores reprise de prod (9 %) sont antérieurs à la
dernière synchronisation de leur entreprise, contre 36 % en dev ; écart non expliqué, la table des
scores relevant de D1e — `database/audit/preuves/companies.md`, Q8 (13) et mesure CO5.

Trouvaille pour D1f (#291) : `/admin` et `/api/admin/status` ne sont protégés que par la connexion
(groupe `auth`), sans contrôle de rôle, et la réponse rend les messages d'erreur des derniers
journaux d'enrichissement — `sed -n 57,59p routes/web.php` ; `grep -n -i -e role -e can: app/Http/Controllers/AdminController.php` (vide).

## D1e — Scores et utilisateurs (#290)

Chiffres de prod du 2026-10-24 et du 2026-10-25 sauf mention ; preuves dans
`database/audit/preuves/<table>.md`, mesures dans `database/audit/complement-scores-prod.txt`,
`database/audit/complement-scores-fusion-prod.txt` et
`database/audit/complement-scores-relecture-prod.txt`. Constat d'ensemble, pour la synthèse D1h :
les passes de nuit des scores sautent un lot sur deux (R41) ; aucune tâche planifiée ne recalcule un
score reprise existant, et un score vendeur ne l'est qu'une fois par semaine (#196) ; le module
Vendeur est figé depuis sa dernière reconstruction réussie, le 2026-09-04 à 00:45 Paris (#296), ce
qui fausse aussi les écrans qui joignent sa table et fait passer la purge des scores vendeur après
#296 ; favoris et recherches enregistrées suivent le cookie du navigateur, non le compte (R57, R59,
ADR-002 de `DECISIONS.md`).

| R | Réparation | Défauts (fiche) | Gravité | Ordre |
|---|---|---|---|---|
| R41 | Ne plus sauter un lot sur deux dans les passes de nuit des scores reprise et vendeur, qui paginent par décalage une sélection que l'écriture rétrécit : 200 cibles laissées sans score par la passe du 2026-10-11 à 22:00 UTC, 1680 vendeurs par celle du 2026-10-23 à 22:30 UTC | opportunity_scores (1), vendeur_scores (1) | faux | avec R8 (même mécanisme) et la passe `--force` de #196 |
| R42 | Retirer l'`ON UPDATE CURRENT_TIMESTAMP` de `calculated_at` des scores reprise et des valorisations, hérité de MySQL 5.7 (cause supposée) : latent en prod (0 date réécrite dans les deux tables), 15633 dates de scores réécrites en dev ; ligne versée depuis `AMELIORATIONS.md` le 2026-10-25 | opportunity_scores (3), company_valuations (3) | interne | avant tout `scoring:recompute-levels` |
| R43 | Retirer `scores:recalculate-with-financials`, ou lui faire refaire tout le score et poser la date : il change le score sans le détail des critères et cumule ses bonus (aucune entreprise à comptes Pappers en prod ; dev : 107 scores) | opportunity_scores (5) | interne | avec R42 |
| R44 | Arrondir les mois du libellé de fraîcheur du score reprise (« il y a 0.029570765165771 mois » sur les 48335 scores) | opportunity_scores (6) | faux | corrigé dans le calcul, ne change les scores existants qu'à la passe `--force` de #196 |
| R45 | Départager le top 10 du tableau de bord Reprise, trié par score seul (9 scores à 100, puis 2 à 99 pour la dixième place) | opportunity_scores (7) | faux | — |
| R46 | Lire la borne des « reprises qualifiées » d'Analytics dans `NiveauOpportunite`, et non le « score 60+ » écrit en dur (7791 des 27626 scores d'au moins 60 sont `medium`) | opportunity_scores (8) | faux | — |
| R47 | Aligner `OpportunityScoreFactory` sur les bornes de niveau et les clés de critères du code | opportunity_scores (11) | interne | — |
| R48 | Décider du sort des 4465 valorisations de non-cibles jamais refaites (les retirer, les refaire chaque nuit ou les dater à l'écran), et changer les trois consignes du code qui en recréent | company_valuations (1), vendeur_potentiels (9) pour les 715 recopiées | faux | les dater après R42 ; les refaire chaque nuit après R51 |
| R49 | Retirer ou signaler la valorisation d'une cible que plus aucune méthode ne peut valoriser (595 cibles, toutes sans effectif connu) | company_valuations (2) | faux | — |
| R50 | Sommer le top 5 des secteurs par valeur de la Synthèse Cessions une fois par entreprise, et non par annonce de cession (1881 lignes pour 1611 cibles, somme multipliée par 1.86), et compter des entreprises dans son infobulle | company_valuations (5) | faux | avec R30 (même requête) |
| R51 | Rendre unique `company_id` des valorisations, que le modèle lit comme une seule valorisation par entreprise (0 doublon), l'index unique étant créé avant le retrait de l'index simple, que lisent les pages (30223056 lectures de ligne en 2 j 6 h 37 min de service) | company_valuations (7) | interne | avec R42 (même migration possible) |
| R52 | Ramener la passe complète du dimanche des scores vendeur dans son créneau (5 h 37 le 2026-10-18, pour 1 h 07 et un verrou de 3 h écrits dans `bootstrap/app.php`, commentaire à corriger) ; cause supposée : chaque page de 500 relance toute l'agrégation des annonces | vendeur_scores (3) | interne | avec R41 |
| R53 | Faire calculer au bouton « Recalculer » de la fiche vendeur le même score que la passe de nuit (signaux lus dans `modificationsgenerales`, non dans tout le JSON : +22.3 % de « direction » en dev), et encoder son détail sans échouer sur un caractère coupé (erreur 500 supposée) | vendeur_scores (7) | faux | — |
| R54 | Garder la date de création d'un score vendeur à sa mise à jour (339023 lignes sur 339028 l'ont réécrite), et corriger le commentaire du cron qui en tire un ancien gel des scores | vendeur_scores (8) | interne | — |
| R55 | Trancher la note des critères sans donnée du score vendeur : retard de dépôt et âge du dirigeant à 0, ancienneté inconnue à 5 sur 15, tous comptés au total (314720 des 340028 scores à 0 au retard de dépôt) | vendeur_scores (9) | faux | choix de barème, à décider avant de le coder |
| R56 | Garder le jour seuil de la fenêtre de 24 mois dans la reconstruction des vendeurs et dans `bodacc:sync-vendeurs`, comme la passe des scores | vendeur_potentiels (11) | interne | avec #296 (même commande) |
| R57 | Rattacher favoris, notes et recherches enregistrées au compte, et non au cookie du navigateur, posé pour 90 jours sans prolongation : ils disparaissent de l'écran quand il expire, que le navigateur l'efface ou que la clé de l'application change (aucun encore perdu, mais la perte est certaine à l'expiration : une recherche au plus tard vers le 2026-11-19 si son cookie est de 90 jours) | favorites (1), saved_searches (1) | cassé | après la décision ADR-002 (`DECISIONS.md`) |
| R58 | Ne plus poser le cookie visiteur à la simple lecture de la liste Opportunités, de son export et de Mes données (`peekVisitorId()` au lieu de `getVisitorId()`), ce qui avance sans le dire la fin de vie des favoris | favorites (2) | interne | avant R57, sans objet après |
| R59 | Sécurité (faible) : ne plus partager favoris, notes et recherches entre deux comptes d'un même navigateur, le cookie `ma_visitor_id` n'étant lié à aucun compte ni effacé à la déconnexion ; latent, rien d'exposé en prod (3 favoris sans note, 2 recherches), d'où « interne », comme R30, quand R28, exposé, est « cassé » ; sans issue, choix de l'utilisateur du 2026-10-25 | favorites (3), saved_searches (3) | interne | avec R57 (ADR-002) |
| R60 | Vérifier au renommage qu'un nom de recherche est libre, et faire comparer au menu les noms comme la base, accents compris (« Energie » remplace « Énergie » sans avertissement) | saved_searches (2) | interne | — |

Rattachés à une réparation déjà listée, sans numéro nouveau :
- opportunity_scores (10), entrées fausses reprises par le score : R1 (entreprise au SIREN vide notée 70 `good` ; son score est déjà compté parmi les lignes filles de l'entreprise 7 par le brouillon `brouillons/D13.md`, en dev, à recompter en prod), R4, R6, R7, R8, R19, R20.
- company_valuations (4) et vendeur_scores (2), comptes de l'Admin ; vendeur_potentiels (10), liste des tâches de l'Admin, sans état ni reconstruction : R16.
- company_valuations (5), entreprises retirées non filtrées par la même requête : R30.
- company_valuations (6), montants faux à la source : R4, R7, R19, R20, R38, R39.
- vendeur_scores (6) et vendeur_potentiels (8), acquéreurs retirés comme « déjà cédés » : R11 ; prod : 7861 des 8052 SIREN retirés sont des acquéreurs.
- vendeur_scores (10) et vendeur_potentiels (3), champs SIRENE vidés par le scan : R3 (brouillon `brouillons/D14.md`) ; la passe du dimanche et la reconstruction suivante, une fois #296 corrigé, reprennent les valeurs rétablies, sans reprise propre à ces tables (déduit du code ; le brouillon le dit des vendeurs). vendeur_scores (10), créations au 1900-01-01 notées 15 sur 15 : R18 (763 SIREN de la population). vendeur_scores (10) et vendeur_potentiels (5), liquidateur pris pour le dirigeant : R31 (12749 vendeurs de la table figée).
- vendeur_potentiels (1), cause de l'échec absente de `cron_runs` : R17 ; l'échec, lui, y est inscrit, et l'utilisateur reçoit chaque soir sur son téléphone le récapitulatif quotidien des tâches qui le compte (sa réponse du 2026-10-25). Cause amont des noms trop longs : R3 (le brouillon `brouillons/D14.md` dit #296 toujours nécessaire).
- vendeur_potentiels (6), âges hors de 18 à 110 ans (119 sous 18 ans, 2 au-dessus de 110) : R35, à étendre à cette table.
- vendeur_potentiels (7), département `[N` affiché : R24.

Rattachés à une issue ouverte :
- opportunity_scores (2), score figé : #196, à étendre à la santé, la taille, la gravité et le secteur ; opportunity_scores (4), effectif 0 noté « Aucun employé » : #195.
- opportunity_scores (9) et vendeur_potentiels (7), outre-mer regroupé et départements inconnus des cartes : #192.
- company_valuations (6), « chiffre d'affaires » INPI, et vendeur_potentiels (4), drapeau patrimonial : #193 ; company_valuations (6), effectif 0 : #195.
- vendeur_scores (4), (5) et (6), score en retard d'une semaine, écrivains sans types de signaux, cessions 2026 non exclues, et vendeur_potentiels (8), même exclusion : #196.
- vendeur_scores (10) et vendeur_potentiels (5), dirigeant et son âge : #194.
- vendeur_potentiels (1), (2) et (9), table figée depuis le 2026-09-04 à 00:45 Paris, caches jamais réchauffés, 111 valorisations d'un autre jour : #296.
- vendeur_scores (2), scores hors population : chantier B1 (#199), purge après #296.

Trouvaille pour D1d (#289, fermé) : (a) `database/audit/preuves/companies.md`, Q5 et Q8 (13), compte
16007 scores de dev antérieurs à la dernière synchronisation de leur entreprise sur `calculated_at`,
que l'`ON UPDATE` a avancé au 2026-08-18 sur 15633 lignes (R42) : sur la vraie date de calcul,
23040 sur 44622 (52 %) ; (b) l'écart de 9 % en prod contre 36 % en dev, que ces preuves (Q8, mesure
CO5) et la trouvaille pour D1e de la section D1d disent « non expliqué », vient du recalcul complet
de prod du 2026-08-20, de 13:16:19 à 13:20:50 UTC (42927 scores), que la dev n'a pas eu : 15882 des
16007 scores de dev lui sont antérieurs ; (c) les 462 cibles de dev sans score de Q8 (3) (2026-10-22)
sont la file de `scoring:calculate` avant sa passe de 22:00 UTC, qui en a noté 262 et sauté 200
(R41), et les 371 de prod (mesure CO3), 344 cibles créées le 2026-10-24 après la passe de la nuit
et 27 plus anciennes (fiche `opportunity_scores`, Couverture) ; (d) le critère d'âge du score
vendeur ne vaut pas « 30 points sur 100 », comme le disent la fiche `company_officers`
(Fiabilité), ses preuves (Q9) et la trouvaille pour D1c de la section D1d, mais 30 des 115 points
de base, ramenés à 100, soit environ 26 points (commentaire du code : lot 8, #346) —
`database/audit/preuves/opportunity_scores.md`, Q5 et Q7 ;
`database/audit/complement-scores-relecture-prod.txt` (M22a) ;
`sed -n 74,75p app/Services/Scoring/VendeurScorer.php` et le maximum de chaque critère de base
(`database/audit/preuves/vendeur_potentiels.md`, relecture (4)).

Trouvaille pour D1c (#288, fermé) : le critère « Gravité » du score reprise, « calculé une fois »
(`database/audit/preuves/difficulty_reasons.md`, Q9), l'est souvent avant que les raisons arrivent,
leur tâche passant à 14:00 Paris, après la passe des scores de 00:00 Paris : 1372 scores de prod
(2026-10-24) porteraient une autre note de gravité, toutes par des raisons arrivées après le calcul
(barème rejoué sur la donnée du jour) ; en dev, 14503 scores notés sans raison ont aujourd'hui des
raisons, toutes arrivées après le calcul (6.7 jours après en moyenne). Le défaut est celui du score
figé (#196, fiche `opportunity_scores`, défaut (2)) —
`database/audit/preuves/opportunity_scores.md`, Q8 (2) et § Mesures de production du 2026-10-24
(M9).

## D1f — Sources externes et technique (#291)

Chiffres de prod du 2026-10-25 et du 2026-10-26 sauf mention ; preuves dans
`database/audit/preuves/<table>.md`, mesures dans `database/audit/complement-divers-prod.txt`,
`database/audit/complement-divers-sirene-prod.txt`, `database/audit/complement-divers-annonces-prod.txt`,
`database/audit/complement-divers-technique-prod.txt`, `database/audit/complement-divers-laravel-prod.txt`
et `database/audit/complement-divers-relecture-prod.txt`. Constat d'ensemble, pour la synthèse D1h :
les sources externes ne sont plus rafraîchies, en silence ou presque. Le stock SIRENE est figé au
2026-07-31 (R62) ; les marchés publics n'ont été écrits que deux lundis sur vingt et un et l'import
échoue encore (R87) ; la recherche des SIREN de la presse et des annonces est arrêtée en prod depuis
juillet, l'Annuaire des entreprises n'y répondant presque plus du 2026-09-26 au 2026-10-17 (R86) ;
l'enrichissement INPI échoue à chacun de ses 145 passages depuis le 2026-06-03. Le récapitulatif du
soir signale les échecs, mais sans cause (R17) et en masque certains (R77). Le site lui-même a été
inaccessible du 2026-10-22 21:25:45 UTC au 2026-10-26 08:18 UTC sans alerte (#304).

| R | Réparation | Défauts (fiche) | Gravité | Ordre |
|---|---|---|---|---|
| R61 | Fiabiliser l'import SIRENE : lire `caractereEmployeurUniteLegale` (0 employeur sur 4318205 lignes), classer les codes NAF anciens selon leur nomenclature (502948 lignes classées avec les préfixes de 2008), compléter `config/formes_juridiques.php` (20621 formes vides) | sirene_entreprises (1), (2), (3) | faux | avant R62 (un réimport les reprendrait) |
| R62 | Réimporter le stock SIRENE à intervalle fixe et dater le stock à l'écran (figé au 2026-07-31 ; en dev, au moins 16434 SIREN radiés depuis restent actifs), et purger les compteurs du Marché à l'import | sirene_entreprises (5) | faux | après R61 et R64 ; rend R63 inutile s'il passe avant elle |
| R63 | Écrire en slug les 201936 familles `Immobilier` laissées par la migration `2026_08_17_000002` (collation insensible à la casse) | sirene_entreprises (6) | interne | avant R62, ou rendue inutile par lui (un réimport réécrit toutes les familles en slugs) |
| R64 | Fiabiliser l'import SIRENE : garde de la passe 2 en mode non interactif (table construite sans adresse), fichiers et archives dans un volume, et message de fin de la passe 2, qui conseille de vider les tables de transit (`TRUNCATE`, l. 275) contre son commentaire qui promet de les garder (l. 267-270) ; en prod, vidées par `TRUNCATE` après l'import | sirene_sieges (1), sirene_unites_stage (1) | interne | avant R62 |
| R65 | Supprimer les marchés absents du dernier fichier DECP : 232671 lignes de juin doublées par le nouvel `uid`, dont 223611 du même SIREN | public_contracts (1) | faux | après R87 (un import qui réussit) |
| R66 | Ne plus fondre les lignes d'un même `uid` à l'`upsert` (environ 379662 lignes du 2026-10-19, 46858 fins avant la notification), borner dates, durées et montants, et compter les SIREN à modifications seules (143) | public_contracts (2), (6) | faux | avec R65 |
| R67 | Corriger le bonus de valorisation des marchés : doublons (170 cibles à palier trop haut, dont 64 au ×1.30), fins nulles comptées actives pour toujours (53 cibles), et le dire dans l'explication de la valorisation | public_contracts (3) | faux | après R65, R66, puis `valuation:calculate --force` |
| R68 | Compter juste « + N autres marchés » de la fiche (plafonné à 10 pour 5215 SIREN à plus de 20 marchés) | public_contracts (4) | faux | — |
| R69 | Ne plus prendre le SIREN de l'acquéreur pour celui du cédant (52 annonces JAL et Greffe, 4 SIREN à +20 au score vendeur), ne plus chercher Transentreprise sur le libellé du secteur (6 annonces), et ne plus réécrire un SIREN trouvé | listings (1) | faux | avant R74 |
| R70 | Lire le motif de cession dans l'annonce, non dans tout le texte de la page (« dissolution » sur les 225 annonces Greffe) | listings (2) | faux | — |
| R71 | Faire tourner les fenêtres du nettoyage (500 actives, 1872 jamais contrôlées) et de la résolution différée (200 lignes, 1754 jamais retentées), avec une passe complète planifiée ou une date à l'écran | listings (3) | faux | — |
| R72 | Rejeter un géocodage hors du département de l'annonce (15 annonces à plus de 250 km, jusqu'à 9184 km) | listings (5) | faux | — |
| R73 | Accorder les comptes des annonces (tuile 418, case et Admin 400, filtre 25) et afficher la Corse par `listingDeptSql()` (18 annonces en `2a`/`2b`) | listings (6) | faux | — |
| R74 | Borner dans le temps le critère « annonce » du score vendeur (136 annonces Greffe de plus de 180 jours, ventes faites supposées) et distinguer les dissolutions amiables JAL ; dire qu'une confiance 100 peut venir du résolveur | listings (7) | faux | après R69 |
| R75 | Reprendre les lots d'articles en échec chez Claude au lieu de leur donner des résultats neutres (60 articles au plus), inscrire l'échec dans le passage, et ne plus effacer `is_pme` et le pays de l'acheteur dans `ma:reprocess-enrichment` ; ligne 5 d'`AMELIORATIONS.md` versée ici le 2026-10-26 | ma_news (3) | faux | — |
| R76 | Écarter les articles publiés longtemps avant leur collecte (356 de plus d'un an, jusqu'en 1996) et les titres en double (15), et revoir les SIREN de presse au seuil de confiance (30 sur 32) | ma_news (2) | faux | après R86 |
| R77 | Garder dans `cron_runs` la durée des tâches de fond (vide sur 99.8 % des lignes) et le nom complet de la commande (7 tâches sous 3 noms, qui masquent une absence), et afficher l'heure de Paris dans le récapitulatif | cron_runs (2), (3), (5) ; cache_locks (1) | faux | avec R17 (même écouteur) |
| R78 | Raccourcir la durée des réponses gardées par Saloon (24 h pour une relecture de quelques secondes ; au moins 1554 réponses d'entrepreneurs individuels expirées gardées) et ne plus garder les clés du limiteur de connexion, qui portent l'adresse et l'IP, au-delà de leurs 60 s | cache (1), (4) | interne | avec le chantier B1 de purge du cache |
| R79 | Accorder la durée des caches du module Cessions à leur réchauffage (top acquéreurs 3600 s pour un réchauffage quotidien, Analyse et Marché à 1.08 fois leur intervalle) | cache (2) | faux | avec R88 |
| R80 | Sécurité (faible) : ne plus garder le jeton INPI en clair dans le cache (valable 23 h) | cache (3) | interne | — |
| R81 | Un verrou par commande pour les passes homonymes (`bodacc:enrich-sirene` ×3) et un nom de tâche stable au passage d'année (`date('Y')`, supposé) | cache_locks (2), (3) | interne | avec R52 pour les scores vendeur |
| R82 | Planifier `queue:prune-failed` (aucune purge de `failed_jobs`, latent : table vide) | failed_jobs (2) | interne | classement en réparation ou en chantier B1 à confirmer avec la synthèse D1h |
| R83 | Sécurité (latent) : retirer le mot de passe littéral du seeder (`database/seeders/DatabaseSeeder.php:20`) ; `db:seed` s'arrête en prod sans `--force` | users | interne | — |
| R84 | Ne plus ouvrir la liste des entreprises actives sur les 143 créations à date d'effet future (tri par défaut) | sirene_entreprises (4) | faux | — |
| R85 | Ajouter les collectivités 977 à 988 aux clés de la carte (12116 sociétés hors carte) | sirene_entreprises (7) | faux | — |
| R86 | Rendre à la prod la recherche des SIREN par l'Annuaire des entreprises, arrêtée pour la presse depuis le 2026-07-04 et pour les annonces depuis le 2026-08-17 (6 et 8 SIREN en tout, les 3 jours où `bodacc:fix-naf` finit avant 04:45 UTC) ; l'Annuaire ne répond presque plus à la prod du 2026-09-26 au 2026-10-17 (AN8b) ; journaliser les refus HTTP du résolveur et reprendre les articles et annonces manqués | ma_news (1), listings (4) | cassé | à rapprocher de R40 (mêmes refus de l'Annuaire) |
| R87 | Faire réussir `decp:import` (19 lundis sur 21 en échec depuis le 2026-06-08, encore le 2026-10-26 à 06:30:02 UTC) et garder ses compteurs | public_contracts (5) | cassé | avant R65 à R67 ; R17 pour la cause |

Rattachés à une réparation déjà listée, sans numéro nouveau :
- cron_runs (1), ma_news (4), public_contracts (5) pour la cause : les échecs sans cause des tâches planifiées (`bodacc:enrich-inpi` à ses 145 passages, `vendeur:rebuild-potentiels` à ses 51 depuis la nuit du 4 au 5 septembre, `ma:watch-rss` le 2026-10-20) : R17.
- cron_runs (4), `enrich:annuaire` « non exécutée » 25 soirs sur 35 (18 fins pour 78 départs) : R40.
- jobs (1), failed_jobs (1), synchronisation d'une entreprise ajoutée qui passerait pour réussie : R1.
- public_contracts (7), note de l'Admin fausse : R16.
- cache_locks (2), passes de scores vendeur qui tournent ensemble : R52.

Rattachés à une issue ouverte :
- vendeur_potentiels_new (1), table de travail laissée après chaque échec de la reconstruction : #296.
- jobs (1), route `POST /companies/{siren}/sync` sans validation ni limite : #202 ; écriture à l'entreprise au SIREN vide : #192.
- sessions, site inaccessible sans alerte du 2026-10-22 au 2026-10-26 : #304.
- listings et ma_news, maintien des modules dans le produit : #200.

Aucune réparation : csv_imports (1), table vide sans écrivain, relève de son chantier B1 de suppression.

Trouvaille pour D1c (#288, fermé) : R88 — cassé. La carte « Top acquéreurs par volume déclaré » de
la Synthèse marché du module Cessions n'est jamais montrée dans la vue par défaut (année 0, « toutes
années ») : la requête filtre `scan_year = 0`, qu'aucune ligne de `bodacc_scan` ne porte, et la
valeur gardée en cache pour l'année 0 est un tableau vide (6 octets en prod le 2026-10-25, 1805 à
1865 octets pour 2022 à 2026), depuis le passage à l'année 0 par défaut (`5f876b8`, 2026-05-03) —
`database/audit/preuves/cache.md`, Q9 et § Mesures de production du 2026-10-25 (TC3). Avec R79.

Trouvaille pour D1c (#288, fermé) : `database/audit/preuves/bodacc_scan.md`, l. 858-860, attribue
les échecs de `bodacc:enrich-inpi` à la dev (« pas d'identifiants INPI en dev ») ; la prod échoue
aussi, à chacun de ses 145 passages depuis le 2026-06-03 — `database/audit/preuves/cron_runs.md`,
§ Mesures de production du 2026-10-25 (TR2) et § Relecture neutre. Non corrigé dans D1c.

Trouvaille pour D1e (#290, fermé) : `database/audit/preuves/vendeur_potentiels.md`, Q1, l. 85, dit
la table de travail « supprimée à chaque réussite » ; elle est renommée en table en service par le
`RENAME` — `database/audit/preuves/vendeur_potentiels_new.md`, Q3. Le bonus des marchés publics
n'apparaît pas dans l'explication de la valorisation, et R48 compte trois consignes qui relancent
`valuation:calculate` quand `AdminStatusService.php:373` en porte une quatrième —
`database/audit/preuves/public_contracts.md`, Q4 (L3). Non corrigé dans D1e.

Trouvaille pour D1f (#291), versée plus haut dans ce fichier (section D1d) : `/admin` et
`/api/admin/status` protégés par la seule connexion, sans rôle. Soldée par la fiche `users` : avec
un compte unique voulu, un contrôle de rôle n'aurait rien à distinguer.

## D1g — Population A (#292)

Chiffres de prod du 2026-10-31 sauf mention ; preuves dans `database/audit/preuves/population-a.md`,
mesures dans `database/audit/complement-population-a-prod.txt` et
`database/audit/complement-population-a-rapprochement-prod.txt`. Constat d'ensemble, pour la
synthèse D1h : en 2026-09, l'app ne montre chez leur entreprise que 22.1 % des procédures
collectives publiées au BODACC, parce que l'entreprise n'est pas lue après la parution (65.1 %
de l'officiel) : aucun jour lu par le scan avant le 2025-11-04, des trous du scan jamais rattrapés
de novembre 2025 à mars 2026, et un scan tronqué depuis le 2026-04-09 (R2) qui garde les
redressements et perd les liquidations. 26.9 % des cibles de dev restent présentées comme reprises
après une clôture.

| R | Réparation | Défauts (fiche) | Gravité | Ordre |
|---|---|---|---|---|
| R89 | Rattraper les procédures collectives que le scan n'a jamais lues : relire au BODACC et synchroniser, par lots et au débit des crons, les SIREN dont une procédure publiée manque (183959 SIREN sur 24 mois en dev, 96771 hors clôtures ; 8 à 11 jours de quota INSEE, supposé) ; fond le rattrapage des passages tronqués laissé à trancher par le brouillon de R2 (D12) | population A, causes 2a, 2b et 2c (jours perdus), état ancien d'entreprises connues hors R20 | faux | après R1, R21, R2, R19, R91, R27 et R92 ; avec R20 |
| R90 | Faire reprendre le scan depuis son dernier passage réussi, au lieu de la fenêtre fixe de 7 jours, pour qu'un passage manqué, arrêté ou vide ne perde plus de jours | population A, cause 2b (à l'avenir) | interne | après R2 et R15 ; R17 pour signaler un passage manqué |
| R91 | Ne plus tenir pour cible une entreprise dont la dernière procédure est une clôture (insuffisance d'actif, extinction du passif), lue dans la nature du jugement, pas dans le texte : 12172 des 45313 cibles de dev (26.9 %) ; en prod, 10264 des 49314 (20.8 %) par la seule clôture en base, celles dont la clôture manque à la base non mesurées | population A, cibles en trop | faux | après R19, R13, R2 et R1 ; avant R89 ; sort des scores et valorisations des non-cibles (R48) décidé avant |
| R92 | Tester la réponse du BODACC avant d'écrire : `BodaccService::fetch()` lit le corps sans tester `successful()` (invariant Saloon de `CLAUDE.md`) ; un refus donne 0 annonce, et `qualifyFromBodacc()` rend alors `healthy` : une cible resynchronisée sur une erreur du BODACC perdrait son statut (déduit du code, aucun cas mesuré) | population A, chemin de synchronisation (preuves, Q3) | faux | avant R89 ; à joindre au correctif de R1 |

Rattachés à une réparation déjà listée, sans numéro nouveau :
- Population A, cause 4, procédures rangées seulement chez l'entreprise au SIREN vide (5.4 % de l'officiel en 2026-09) et ses 20513 copies : R1.
- Population A, cause 2c, troncature du scan depuis le 2026-04-09, et entreprises connues qui gardent leur état d'avant : R2.
- Population A, cause 3, 74847 procédures officielles (18.8 %) sans mot-clé de qualification : R9, à étendre : ces annonces ne se requalifient pas, elles se relisent (R89).
- Population A, cause 5, plafond de 50 annonces (une procédure par mois en 2026-08 et 2026-09) : R13.
- Population A, passages arrêtés ou vides de décembre 2025 à mars 2026 et passages tronqués affichés `success` à 0 erreur : R15 et R17.
- Population A, cibles tirées des 5647 procédures d'autres familles : R19.
- Population A, entreprises connues synchronisées pour la dernière fois avant le 2026-04-08 (73.0 % des procédures manquantes d'avril à juillet 2026) : R20.
- Population A, ligne vendeur insérée après la parution qui passe pour lue : R27.
- Population A, cache de 24 h des réponses BODACC (supposé) : R78.

Rattachés à une issue ouverte :
- Population A, 59 doublons écrits le 2025-12-07 : chantier B1 de `bodacc_announcements` (#199).
- Population A, graphe Analytics des procédures par mois, qui suit l'histoire du scan : #204.

Aucune réparation : population A, cause 1, 6.9 % des procédures officielles sans SIREN, limite du
modèle.

Trouvaille pour D1c (#288, fermé) : la fiche `bodacc_announcements` (2) et ses preuves
(`database/audit/preuves/bodacc_announcements.md`, l. 313-315) prouvent le changement d'`upsert(…, [])`
en `INSERT` par `sed -n '3975,3976p'` de `Builder.php`, et la fiche `bodacc_sync_queue` (1) écrit
« Laravel (12.39 ici) » (preuves `bodacc_sync_queue.md`, l. 67-78) ; la dev tourne en Laravel
12.70.1 depuis `7b937de` (2026-10-22) et ces lignes sont devenues un commentaire. Le comportement
est le même, l. 4296-4297 — `database/audit/preuves/population-a.md`, § Contradictions. Non
corrigé dans D1c.

Trouvaille pour D1d (#289, fermé) : la fiche `companies` (1) donne l'entreprise au SIREN vide pour
cible `judicial_recovery` au score 70 (prod, 2026-10-24). Ce fait reste juste à sa date, mais il
n'est pas stable : en dev le 2026-10-31, elle n'est plus cible, chaque synchronisation en échec de l'INSEE lui recopiant l'état du SIREN demandé —
`database/audit/preuves/population-a.md`, § Contradictions. Non corrigé dans D1d.

## Décisions de la synthèse

Tranchées avec l'utilisateur le 2026-11-02 (D1h, #293). Voie choisie : réécriture domaine par domaine du code qui alimente la base, à côté de l'ancien, avec des tests (`audit-base.md`, § Synthèse pour B1). Une réparation n'est donc plus un ticket à elle seule : elle devient un critère d'acceptation du domaine qui la porte, ou tombe avec l'écran que la phase I remplace. Ordre des domaines : définitions du métier, règles d'architecture, pièces communes (appels externes, tâches de nuit, surveillance), procédures, identité, dirigeants et comptes (après l'étude des sources), scores et prédiction, sources secondaires. Dans un domaine, l'ordre entre réparations est celui de la colonne « Ordre » de leur section ; une dépendance écrite entre deux réparations, dans cette colonne ou dans la colonne « Domaine » ci-dessous, l'emporte sur l'ordre des domaines : la réparation attend celle dont elle dépend, quel que soit son domaine. Toute réparation qui réécrit des lignes existantes (reprise de données : R1, R3, R9, R10, R19, R20, R21, R26, R36, R38, R89 et R91, mais aussi d'autres, comme R22, R23, R63 et R65) suit la règle commune de la synthèse (remesure sur la prod, sauvegarde récente, essai en dev). Les comptes utilisateur (R57, R58, R60) attendent la décision ADR-002 de `DECISIONS.md`. Les tickets se créent par `/kickster:plan-chapitre`, en partant des brouillons de `database/audit/brouillons/`.

| R | Sort | Domaine |
|---|---|---|
| R1 | faite par les lots 4 et 5 | procédures (lot 4, `lot:procedures`) pour les annonces ; identité (lot 5, `lot:identite`) pour les entreprises absentes, créées par le fichier mensuel et `identite:creer-entreprises-en-attente` (ADR-013) |
| R2 | faite par le lot 4 | procédures (`lot:procedures`, ADR-012) |
| R3 | faite par le lot 4 | procédures (`lot:procedures`, ADR-012) |
| R4 | faite par le lot 4 | procédures (`lot:procedures`, ADR-012) |
| R5 | refaite par la phase I | fiche entreprise (I2, #202) |
| R6 | faite par le lot 4 | procédures (`lot:procedures`, ADR-012) |
| R7 | faite par le lot 4 | procédures (`lot:procedures`, ADR-012) |
| R8 | faite par le lot 4 | procédures (`lot:procedures`, ADR-012) |
| R9 | faite par le lot 4 | procédures (`lot:procedures`, ADR-012) |
| R10 | faite par le lot 5 | identité (`lot:identite`) : colonnes SIRENE de `bodacc_scan` écrites par le fichier mensuel et `identite:completer-registre`, reprises par le premier chargement (ADR-013) |
| R11 | faite par le lot 8 | scores et prédiction (#570, ADR-016) |
| R12 | refaite par la phase I | fiche entreprise (I2, #202) |
| R13 | sans objet | procédures : lecture jour par jour, sans plafond par SIREN (ADR-012) |
| R14 | faite par le lot 4 | procédures (`lot:procedures`, ADR-012) |
| R15 | faite par le lot 4 | procédures (`lot:procedures`, ADR-012) |
| R16 | faire | page Admin, avec I0 (#200) |
| R17 | faire | pièces communes (lot 3) pour le code réécrit : message d'échec gardé dans cron_runs ; les anciennes tâches sortent avec leur domaine |
| R18 | faite par le lot 8 | scores et prédiction (#570, ADR-016) |
| R19 | faite par le lot 4 | procédures (`lot:procedures`, ADR-012) |
| R20 | faite par le lot 4 | procédures (`lot:procedures`, ADR-012) |
| R21 | faite par le lot 5 | identité : champ absent gardé, adresse du siège lue, reprise par le premier chargement (ADR-013) |
| R22 | faite par le lot 5 | identité : `legal_form` en code, `status` `active` ou `closed`, `ape_label` en libellé, `activity` vidée (ADR-013) |
| R23 | faite par le lot 8 | scores et prédiction (#577, ADR-016) |
| R24 | faite par le lot 5 | identité : valeurs `[ND]` écrites vides, `diffusion` posée ; affichage repris par I1 et I2 |
| R25 | faite par le lot 5 | identité : dates de création hors bornes écrites vides (ADR-013) |
| R26 | faite par le lot 5 | identité : `identite:geocoder-entreprises`, échecs datés, rejoués au seul changement d'adresse (ADR-013) |
| R27 | faite par le lot 8 | scores et prédiction (#577, ADR-016) |
| R28 | faire | sécurité, à placer (non urgent, application sans utilisateur), avant le chantier `inpi_raw` |
| R29 | refaite par la phase I | export de la liste de prospection (I1, #201) |
| R30 | sans objet en grande partie | lectures du module Cessions éteint par I4 (#204) ; les lectures gardées se vérifient dans leur domaine |
| R31 | faite par le lot 7 | dirigeant principal choisi par sa fonction, jamais un liquidateur (`Dirigeants\Regles\DirigeantPrincipal`, #531, ADR-015) ; la carte lit la table des fonctions du RNE (#536) |
| R32 | faire | dirigeants et comptes : âge connu pour 14436 cibles sur 95702 à la mesure de #534 (`database/audit/reprise-dirigeants-prod.txt`) ; couverture affichée par I1 ; mandats repris et complétés chaque nuit (#552), faite avec #555 |
| R33 | refaite par la phase I | fiche entreprise (I2, #202) |
| R34 | faite par le lot 7 | un mandat absent d'une fiche relue est fermé (`removal_date`, `is_active` faux), jamais supprimé (`Dirigeants\Ecriture\MandatsDuSiren`, #531, ADR-015) |
| R35 | faite par le lot 7 | date de naissance écrite vide quand `AgeDirigeant::plausible()` refuse l'âge (#531, ADR-015) |
| R36 | faire | dirigeants et comptes : 65021 cibles sans mandat actif à la mesure de #534 ; cibles complétées d'abord par la Recherche d'entreprises chaque nuit (#552), faite avec #555 |
| R37 | refaite par la phase I | fiche et filtres (I1, I2) |
| R38 | faire | dirigeants et comptes : règle d'un exercice par année tenue par le nouveau code (`Comptes\Regles\ExerciceDeLAnnee`, ADR-015) ; 842 années gardent deux exercices de l'ancien code à la mesure de #534 ; #550 les efface, écrivains et `comptes:reprendre-exercices-en-double` chaque nuit |
| R39 | faite par le lot 8 | scores et prédiction (#575, ADR-016) |
| R40 | faite par le lot 7 | `enrich:annuaire` retiré (#536) ; le complément de la Recherche d'entreprises ne réessaie un SIREN qu'après 30 jours (`annuaire_essai_le`, #531, #552, ADR-015) ; `logs:purge` et `enrichment_logs`, sans écrivain, relèvent du chantier B1 de la table |
| R41 | faite par le lot 8 | scores et prédiction (#573, #574, #575, ADR-016) |
| R42 | faite par le lot 8 | scores et prédiction (#570, ADR-016) |
| R43 | faite par le lot 7 | `scores:recalculate-with-financials` retiré avec l'ancien code (#536) |
| R44 | faite par le lot 8 | scores et prédiction (#574, ADR-016) |
| R45 | sans objet | tableau de bord éteint par I4 (#204) |
| R46 | sans objet | Analytics éteint par I4 (#204) |
| R47 | faite par le lot 8 | scores et prédiction (#574, ADR-016) |
| R48 | faite par le lot 8 | scores et prédiction (#575, ADR-016) |
| R49 | faite par le lot 8 | scores et prédiction (#575, ADR-016) |
| R50 | sans objet | Synthèse Cessions éteinte par I4 (#204) |
| R51 | faite par le lot 8 | scores et prédiction (#570, ADR-016) |
| R52 | faite par le lot 8 | scores et prédiction (#576, ADR-016) |
| R53 | faite par le lot 8 | scores et prédiction (#573, ADR-016) |
| R54 | faite par le lot 8 | scores et prédiction (#573, ADR-016) |
| R55 | remplacée, barème de l'ADR-016 | barème repris par la refonte de la prédiction de vente |
| R56 | faite par #296 | reconstruction des vendeurs et `bodacc:sync-vendeurs` |
| R57 | faire | comptes utilisateur, après la décision ADR-002 |
| R58 | faire | comptes utilisateur, sans objet après R57 |
| R59 | faire | sécurité, avec R57 |
| R60 | faire | comptes utilisateur |
| R61 | faite par le lot 5 | identité : employeur, nomenclature NAF, formes juridiques de l'INSEE (ADR-013) |
| R62 | faite par le lot 5 | identité : fichier rechargé chaque mois, `imported_at` daté, génération des caches (ADR-013) |
| R63 | faite par le lot 5 | identité : familles réécrites en slugs à chaque chargement (ADR-013) |
| R64 | faite par le lot 5 | identité : table jumelle, tables de transit vidées, volume Docker, aucune question (ADR-013) |
| R65 | faire | sources secondaires (marchés publics) |
| R66 | faire | sources secondaires (marchés publics) |
| R67 | sans objet | bonus des marchés publics non rendu (lot 9, décision du 2026-12-04, ADR-017) |
| R68 | refaite par la phase I | fiche entreprise (I2, #202) |
| R69 | faire | sources secondaires (annonces de cession) |
| R70 | faire | sources secondaires (annonces de cession) |
| R71 | faire | sources secondaires (annonces de cession) |
| R72 | faire | sources secondaires (annonces de cession) |
| R73 | faire | sources secondaires (annonces de cession) ; écriture du département ; comptes des écrans refaits par la phase I (I1, I4) |
| R74 | faire | scores et prédiction, après R69, donc après lui dans les sources secondaires ; bonus décidé par l'étude des sources d'annonces (lot 9) ; borne dans le temps et dissolutions amiables portées par le relevé |
| R75 | faire | sources secondaires (presse) |
| R76 | faire | sources secondaires (presse) ; articles anciens gardés, preuves de vente datées (ADR-016) ; titres en double et SIREN au seuil repris par la presse |
| R77 | faire | pièces communes (lot 3) : durée et nom stable pour le code réécrit, heure de Paris du récapitulatif pour toutes les tâches ; les anciennes tâches sortent avec leur domaine |
| R78 | faire | sans objet pour le code réécrit : la porte ne garde aucune réponse en cache, les caches des anciens connecteurs sortent avec eux ; clés du limiteur de connexion : comptes utilisateur (ADR-002) |
| R79 | sans objet | caches du module Cessions éteint par I4 (#204) |
| R80 | faite par le lot 7 | le jeton du RNE vit le temps d'un passage, jamais en cache (`ClientRne`, #531, ADR-015) ; l'ancien connecteur qui le gardait 23 h retiré (#536) |
| R81 | faire | pièces communes (lot 3) : un nom stable par tâche pour le code réécrit ; verrou posé par le lot qui planifie la chaîne (lot 4, ADR-011) ; les anciennes passes homonymes sortent avec leur domaine |
| R82 | faire | à placer : feuille de route #349, « À placer plus tard » (latent : table vide) |
| R83 | faire | sécurité, à placer |
| R84 | sans objet probablement | Entreprises actives éteint par I4 (#204), à vérifier avec I0 (#200) |
| R85 | faite par le lot 5 | identité : collectivités 977 à 988 dans les clés de la carte (ADR-013) |
| R86 | faire | sources secondaires (lot 9, #347), sur la pièce appels externes |
| R87 | faire | sources secondaires (marchés publics), sur la pièce appels externes, avant R65 et R66 |
| R88 | sans objet | carte du module Cessions éteint par I4 (#204) |
| R89 | faite par les lots 4 et 5 | procédures (lot 4, `lot:procedures`) pour la relecture du BODACC ; identité (lot 5, `lot:identite`) pour la création des SIREN absents, qui vide la file d'attente |
| R90 | faite par le lot 4 | procédures (`lot:procedures`, ADR-012) |
| R91 | faite par le lot 4 | procédures (`lot:procedures`, ADR-012) |
| R92 | faite par le lot 4 | procédures (`lot:procedures`, ADR-012) |

- #296, module Vendeur figé : à corriger maintenant, avant la refonte, par son ticket déjà écrit ; l'ancien code doit marcher pour servir de point de comparaison (choix de l'utilisateur du 2026-11-02), avec le jour seuil de R56 et le nettoyage de `vendeur_potentiels_new` sur échec. La purge de `vendeur_scores` vient après.
- #298, date de détection des raisons de difficulté : faite dans le domaine procédures, comme critère, sans correctif avant (choix de l'utilisateur du 2026-11-02).
- #304, site inaccessible quand l'application redémarre sans nginx : hors de la base, ticket indépendant ; aucune pièce commune n'en construit l'alerte (ADR-011), à faire seulement si la panne revient (2026-10-26).
