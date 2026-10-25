# Réparations trouvées par l'audit de la base

Correctifs de code et reprises de données que les audits D1c à D1f relèvent, hors chantiers de
structure (B1, #199). Chaque fiche d'`audit-base.md` y renvoie par `R<n>`. Décision du
2026-10-22 : aucune réparation ni création d'issue avant la fin des audits, urgences comprises ;
le tri, l'ordre et la création se décident avec la synthèse D1h (#293), par
`/methode:plan-chapitre`. Les défauts et leurs preuves sont dans `database/audit/preuves/` ;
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
- financial_data (1), (2), (4), (5), (6), comptes faux, mêlés, figés, Infogreffe et « dernier CA » : #193 ; (9), comptes Pappers disparus : sans réparation, Pappers étant une source payante à décider avec #193.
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
| R42 | Retirer l'`ON UPDATE CURRENT_TIMESTAMP` de `calculated_at` des scores reprise et des valorisations, hérité de MySQL 5.7 (cause supposée) : latent en prod (0 date réécrite dans les deux tables), 15633 dates de scores réécrites en dev ; ligne versée depuis `AMELIORATIONS.md` le 2026-10-25 | opportunity_scores (3), company_valuations (3) | interne | avant tout `scoring:recompute-levels`, avec R43 |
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
de base, ramenés à 100, soit environ 26 points (commentaire du code : `AMELIORATIONS.md`) —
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
