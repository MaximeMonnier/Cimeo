# Comparaison de l'identité sur la prod (J9, #438)

Sortie : `database/audit/comparaison-identite-prod.txt`, lancée le 2026-11-21 à 20:48 après le
déploiement de J0 à J8 et J13 (PR #465, commit `2df8b79`), depuis la machine de l'utilisateur :

```bash
ssh <serveur> "docker exec laravel-inertia-app-prod php artisan domaines:comparer identite --echantillon=1000" > database/audit/comparaison-identite-prod.txt
```

Échantillon : 1000 entreprises tirées au hasard parmi celles au SIREN valide
(`ComparaisonIdentite::cles()`), 997 comparées, 3 clés en erreur : refus 429 de l'INSEE (limite de
débit), sans relance, d'où le code de sortie 1. Pour chacune, l'« ancien » est ce que l'ancien code a
écrit dans `companies` ; le « nouveau » est ce qu'écrirait `IdentiteEntreprise::mettreAJour()`
d'après l'API Sirene, dans une transaction annulée (ADR-011, banc de comparaison). Une colonne
suivie d'une étiquette (`· R24 …`) compte les lignes dont l'ancienne valeur montre un défaut connu
de `database/audit/reparations.md` ; l'étiquette dit que l'écart est attendu, ses exemples se
relisent.

Les écarts marqués « vérifié » l'ont été le 2026-11-21 sur la prod, en lisant à l'API Sirene
l'historique des périodes de l'unité légale (`periodesUniteLegale`) des entreprises citées ; les
autres causes sont déduites de l'ancien code et des exemples du rapport.

Aucun écart de valeur ne vient d'un défaut des règles du nouveau code : chacun s'explique par une
valeur périmée ou venue d'une autre source dans l'ancien code, ou par une règle de l'ADR-013. Deux
écrans lisaient toutefois l'adresse comme une ligne complète ; ils sont corrigés dans ce ticket
(§ `address`).

## `name` — 945 identiques, 32 différents

Écart : chez un entrepreneur individuel, l'ancien nom porte en parenthèses une enseigne ou une
dénomination usuelle (clé 268906 : « OISSYA SELEMANI (Z BARAKA) » → « OISSYA SELEMANI » ; clés
300010, 261741, 302701, 27844). Cause : l'Annuaire des entreprises écrivait son `nom_complet`, qui
ajoute ces mentions ; l'ADR-013 (Règles) fixe le nom à `denominationUniteLegale`, sinon prénom
usuel et nom d'usage ou de naissance. Décision : ADR-013, l'enseigne n'étant pas le nom de l'unité
légale.

## `legal_form` — 994 identiques, 2 différents

Écart : `5710` (SAS) → `5499` (SARL) pour les clés 284554 et 100691. Cause, vérifiée pour la clé
284554 : changement de forme juridique enregistré par l'INSEE au 2026-07-01, après la dernière
synchronisation de l'ancien code (2026-05-26). Valeur périmée ; le chargement mensuel la tient à
jour (ADR-013).

## `category` — 319 identiques, 678 différents

Écart : vide dans l'ancien, `PME` (ou autre catégorie de l'INSEE) dans le nouveau (clés 588777,
459484, 52338, 541081, 264911). Cause : seule la synchronisation INSEE de l'ancien code écrivait
`categorieEntreprise`, et elle n'a pas touché la plupart des entreprises ; l'Annuaire et les autres
sources ne l'écrivaient pas. Décision : ADR-013, colonne `category` du groupe `identite`.

## `creation_date` — 997 identiques

Aucun écart hors des dates aberrantes, que l'échantillon ne contient pas (R25 : aucune ligne).

## `naf_code` — 960 identiques, 37 différents

Écart : un autre code d'activité (clé 264911 : `43.99C` → `55.10Z` ; clés 199269, 316287, 269192,
216975). Causes, vérifiées : valeur périmée (clé 264911, activité changée par l'INSEE au
2022-04-06, ancienne valeur jamais mise à jour) ; valeur venue d'une autre source que l'INSEE (clé
199269 : l'INSEE donne `14.13Z` sur toutes ses périodes depuis 2017, l'ancien `47.91B` vient de
DataInfogreffe, de Pappers ou de l'Annuaire, qui écrivaient tous `naf_code`). Décision : ADR-013,
`naf_code` = `activitePrincipaleUniteLegale`, source unique.

## `ape_label · libellé vide` — 2 identiques, 994 différents

Écart : libellé vide dans l'ancien, libellé de la nomenclature dans le nouveau (clé 588777 :
« Restauration de type rapide »). Cause : l'ancien code n'écrivait presque jamais `ape_label`.
Décision : ADR-013, libellé calculé par `NafService::getLibelle()` pour la nomenclature `NAFRev2`.
Les deux lignes identiques ont un libellé vide des deux côtés (supposé : nomenclature autre que
`NAFRev2`).

## `ape_label` — 1 identique

Seule ligne de l'échantillon dont l'ancien libellé était renseigné : même valeur.

## `status` — 973 identiques, 19 différents

Écart : `active` → `closed` (clés 36478, 27352, 100541, 625502, 19302). Cause, vérifiée pour la
clé 36478 : cessation enregistrée par l'INSEE au 2026-03-18, après la dernière synchronisation de
l'ancien code (2026-04-03, l'INSEE datant la cessation à son effet). Valeur périmée. Décision :
ADR-013, une entreprise fermée est gardée, marquée `closed`.

## `address` — 2 identiques, 970 différents

Écart : l'ancienne adresse porte code postal et ville (clé 588777 : « 5 PL LUCIEN BRUNEAU 08300
SAULT-LES-RETHEL » → « 5 PL LUCIEN BRUNEAU »), et le complément est séparé par une virgule (clé
52338). Cause : l'Annuaire écrivait `siege.adresse`, ligne complète ; l'ADR-013 (Règles) écrit la
voie seule, code postal et ville ayant leur colonne. Effet relevé par cette comparaison : la fiche
entreprise n'affichait que `address`, et la recherche de la liste des entreprises ne cherchait que
dans `address` ; après le chargement, la fiche aurait perdu code postal et ville, et la recherche
par commune n'aurait plus rien trouvé. Corrigé dans ce ticket (commits
`fix(identite): afficher code postal et ville après l'adresse sur la fiche entreprise` et
`fix(identite): chercher aussi par ville et code postal dans la liste des entreprises`). Ni l'un ni
l'autre ne change ce que la comparaison mesure : elle n'est pas relancée.

## `postal_code` — 959 identiques, 12 différents ; `city` — 982 identiques, 7 différents

Écart : une autre commune (clé 285335 : 80800 FOUILLOY → 80000 AMIENS ; clé 132448 : PARIS →
MONTPELLIER ; clés 55080, 46711, 316287, 269192, 418641). Cause, vérifiée pour les clés 285335 et
132448 : transfert du siège (nouveau NIC du siège au 2025-12-31 et au 2026-05-18), que l'ancien
code n'a pas relu, ou relu avant que l'INSEE ne l'enregistre. Valeur périmée. Décision : ADR-013,
adresse du siège en vigueur.

## `sirene_introuvable` — 996 à 0, 1 à 1

Écart : la clé 517823 (source `bodacc_sync_cession`) est introuvable à l'INSEE (404 ou 403). Cause
supposée : unité devenue non diffusible, ou SIREN remplacé par un autre (l'API redirige alors vers
le SIREN qui le remplace, que `LireIdentite` refuse). Décision : ADR-013, un SIREN introuvable garde
ses valeurs ; le chargement mensuel ne le réécrit pas (16 entreprises absentes du fichier lors de
l'essai en dev).

## `name`, `address`, `postal_code` · R24 valeur non diffusée — 0 identique, 19 et 20 différents

Écart : `[NON-DIFFUSIBLE]` dans l'ancien, vide dans le nouveau (clés 221979, 115052, 155632,
171305, 269360). Réparation R24 ; décision : ADR-013, une valeur non diffusée s'écrit vide et
`diffusion` reçoit le statut de diffusion. L'affichage d'une ancienne valeur passe par
`cleanText()` jusqu'au chargement.

## `status · R22 diffusion au lieu de l'état` — 0 identique, 5 différents

Écart : `O` dans l'ancien, `active` ou `closed` dans le nouveau (clé 633648 → `active` ; clé 628893
→ `closed`). Réparation R22 : l'ancien code écrivait le statut de diffusion dans `status`.

## `address`, `postal_code`, `city` · R21 vide — 0, 1 et 3 identiques ; 5 différents chacun

Écart : adresse vide dans l'ancien, adresse du siège dans le nouveau (clés 633648, 628893, 153143,
130788, 632694). Réparation R21 : l'ancienne synchronisation lisait `/siren`, qui ne porte pas
l'adresse, et effaçait celle de l'Annuaire. Les lignes identiques sont vides des deux côtés : code
postal ou ville absents à l'INSEE (supposé : siège sans adresse diffusée).

## `name · R23 R1 nom vide ou N/A` — 1 identique

Une entreprise au nom vide ou « N/A » des deux côtés (supposé : nom non diffusé, écrit vide par la
règle R24).

## `legal_form · R22 libellé au lieu du code` — 0 identique, 1 différent

Écart : « SARL, société à responsabilité limitée » → `5499` (clé 6509). Réparation R22 : l'ancien
code écrivait parfois le libellé au lieu du code de catégorie juridique.

## Reprise en prod

Mesures : `reprise-identite-prod-avant.txt` (2026-11-21), `reprise-identite-prod-apres.txt`
(2026-11-24, après le premier chargement réussi de `identite:charger-stock-sirene`, nuit du 24,
fichier du 2026-11-01). I1 (`0`), I4 dates futures (`0`) et I8 (employeurs 2 389 848, formes
juridiques vides `0`, familles hors slug `0`, `imported_at` au 2026-11-01) ont la valeur attendue.
Les autres écarts sont expliqués par `reprise-identite-diagnostic.sql`, lancé le même jour
(sortie `reprise-identite-diagnostic-prod.txt`, lignes D1 à D7) :

- I2 (11), I3 `[ND]` (4 noms, 4 codes postaux, 5 entreprises), I4 1900 (1), I5 diffusion vide
  (68) : tous parmi les 68 entreprises à `identite_maj_le` vide (D2), absentes du fichier (unités
  purgées ou devenues non diffusibles). Le chargement ne les réécrit pas (bilan de
  `ChargerStockSirene`) : elles gardent leurs valeurs.
- I3 noms vides (8 468) : 8 442 ont `diffusion` = `P`, noms non diffusés écrits vides (ADR-013,
  R24) ; les 26 autres sont parmi les 68 absentes du fichier (D3).
- I5 diffusibles sans adresse (2 104, D4 ; comptes qui se recoupent) : 1 468 fermées, 698 avec un
  code postal, 589 au stock des actives. Parmi ces 589, 588 sièges sont au stock avec une adresse
  vide, dont 426 avec un code postal (D4b) : le fichier ne donne pas de voie. Les 1 515 autres
  (fermées, ou actives hors du stock) : cause non mesurable après coup, `sirene_sieges` étant
  vidée à la fin du chargement (siège absent du fichier, où l'adresse stockée reste, ou siège sans
  voie). Cause inconnue pour les 2 104 (siège sans voie, adresse d'établissement non diffusée, ou
  champ de l'INSEE que la règle ne lit pas) : #512.
- I6 sans `enriched_at` (2022 : 520, 2023 : 402) : aucun de ces SIREN n'est au stock des actives
  (D5), ce qui écarte une entreprise active. Le chargement pose `enriched_at` sur chaque SIREN du
  fichier, cessés compris (`ChargerStockSirene`, `IdentiteRegistre`, ADR-013, Registre) : ces
  SIREN sont donc absents du fichier (supposé : unités purgées ou non diffusibles). Les lignes 2023 passent de 533 206 à 839 502 : 306 296 lignes de 2023 créées le
  22/11, après la mesure d'avant (D6).
- I7 en attente (247 858) : 247 772 SIREN ont déjà leur entreprise, créée par le chargement ;
  `procedures:rattacher-annonces`, passé avant lui cette nuit-là, les retire la nuit suivante
  (en-tête de `reprise-identite.sql`). Restent 86 SIREN sans entreprise, dont 26 essayés et
  introuvables (D7). `identite:creer-entreprises-en-attente` est en échec les nuits du 23 (13
  refus de l'INSEE) et du 24 (3 refus de l'INSEE, après 24 SIREN traités) (D1) : #481 ; les
  60 SIREN jamais essayés attendent ce correctif.
