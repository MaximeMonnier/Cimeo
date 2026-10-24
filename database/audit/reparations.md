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
