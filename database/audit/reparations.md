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

Trouvaille pour D1d (#289) : la qualification des entreprises fait d'une « liquidation amiable »
une cible en liquidation (dev, 2026-10-22 : 2790 des 44798 cibles sans annonce de la famille
« Procédures collectives » ; 2660 en `liquidation` à la relecture du 2026-10-20 ; cause à départager avec l'entreprise au SIREN vide) —
`SELECT COUNT(*), SUM(NOT EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = c.id AND a.content LIKE '% | Proc_dures collectives | %')) FROM companies c WHERE c.is_target = 1 AND c.deleted_at IS NULL;` sur dev.
