# Étude des données de secteur et de conjoncture (#633)

Écrite le 2026-12-06. Elle cherche quelles données publiques ou payantes disent la santé d'un
**secteur d'activité** ou la conjoncture, et comment les relier à une entreprise de Cimeo par son
code NAF, sa famille (`resources/naf/familles.json`) ou son département. Elle prépare la décision
de l'utilisateur : quelles sources la page Secteur (I3, #203) lira, et si l'une d'elles doit
entrer dans le score.

Ces sources ne disent rien d'une entreprise précise : elles donnent un **contexte**. Demande du
2026-11-22 (#347, § Décisions prises) : « pour potentiellement faire des liens » entre une
entreprise et son secteur.

Niveaux de preuve, toujours dits :
- **mesuré** : sortie d'une commande lancée le 2026-12-06 (`curl` sur l'API ou le fichier,
  requête sur la base de dev) ; les fichiers téléchargés ne sont pas versés ;
- **lu** : page ou fichier lu le 2026-12-06, sans compte ni formulaire, adresse citée ;
- **annoncé** : fait donné par la source ou un tiers, non vérifié ;
- **supposé** : hypothèse.

Aucun compte ni clé d'API n'a été ouvert, aucun essai payant (décision du 2026-11-25) : une source
payante se décrit d'après ses pages publiques et ses prix publiés.

## Comment relier un secteur à une entreprise

Les familles de Cimeo sont définies par des préfixes de code NAF : la plupart par division (2
chiffres, ex. `55`, `68`), quelques-unes par groupe, classe ou sous-classe (`471`, `5630`,
`5610A`) (mesuré, `familles.json`, millésime 2008). Trois niveaux de source en découlent :
- **sous-classe ou division NAF** : rattachement direct à l'entreprise et à sa famille ;
- **regroupement A10 / A17 / A38** (une dizaine à quarante secteurs) : rattachement par une table
  de passage NAF → regroupement, une famille pouvant tomber dans deux regroupements ;
- **secteurs propres à la source, sans NAF** : rattachement à la main, approximatif.

Territoire : le code département de Cimeo range la Corse sous `20`
(`resources/js/lib/departmentCoordinates.ts`) ; l'INSEE et la Banque de France la publient en
`2A` / `2B` (mesuré). Une lecture départementale devra les agréger.

**Millésime NAF.** La NAF 2025 devient la référence INSEE en 2027 et renumérote les codes
(`config/naf.php`, commentaire de `millesime_defaut`). Toutes les sources ci-dessous publient
aujourd'hui en NAF 2008 (rév. 2) : mesuré pour l'INSEE (titres des séries « NAF rév. 2 », codes
Ésane) et l'Urssaf (codes APE `2561Z`) ; supposé pour la Banque de France (regroupements A10 /
A17 / A38 de la rév. 2). Le rattachement passe donc par `sirene_entreprises.code_naf`. La colonne
`code_naf_25` existe déjà (13 346 630 lignes remplies en dev, mesuré) ; quand une source basculera,
sa série aura une rupture, et `familles.json` n'a encore de préfixes que pour 2008 (mesuré).

## Ce que Cimeo peut calculer lui-même

Avant toute source extérieure, la base contient déjà de quoi décrire un secteur sur le parc :
- **Créations encore actives** : `sirene_entreprises` (14 726 592 lignes en dev, mesuré) porte
  `date_creation`, `code_naf`, `famille` et `departement`, mais ne garde que les unités actives et
  diffusibles des catégories juridiques 1, 5 et 6 (`app/Domaines/Identite/Regles/PerimetreStock.php`).
  Les 1 050 861 lignes créées en 2025 (mesuré) sont donc des créations **encore actives**, pas le
  flux : comparer deux années y donne un biais de survie (déduit). Le flux reste celui de l'INSEE
  (`CREATIONS-ENTREPRISES-METHODE-2022` : une dizaine de secteurs × France, régions, départements,
  mensuel et trimestriel, jusqu'à 2026-10, mesuré).
- **Procédures collectives** : `procedure_timeline` (418 106 événements en dev, mesuré), mais
  seulement pour les entreprises de `companies` (463 036 lignes, mesuré) : ce n'est pas un compte
  national par secteur (déduit). Sept événements y sont datés après aujourd'hui, jusqu'en 5202
  (mesuré) : issue #648.
- **Âge des dirigeants par secteur** : prévu par I3 sur le parc ; hors de cette étude.

## Sources gratuites

### INSEE — comptes des entreprises par secteur (Ésane)

- **Quoi** (mesuré, fichier `DD_esane24m24ep_caracteristiques.xlsx`) : pour chaque niveau NAF
  jusqu'à la **sous-classe** (669 lignes au niveau a732), nombre d'entreprises, effectifs, chiffre
  d'affaires, valeur ajoutée, frais de personnel, excédent brut d'exploitation, capacité
  d'autofinancement, résultat courant et net, investissements. Ex. `5610A` : 91 865 entreprises,
  45 134 M€ de chiffre d'affaires, 1 043 M€ de résultat net. Une variante par taille existe
  (`…_caracteristiques_taille.xlsx`, non ouverte).
- **Bilans et comptes de résultat** par groupe NAF (3 chiffres), un fichier par section (mesuré,
  ex. `Bilan_NV_18_Hebergement_et_restauration_niveau_groupe_24m24.xlsx`).
- **Fréquence** : annuelle ; année 2024 mise en ligne le 2026-12-02, soit près de deux ans de
  décalage (lu, https://www.insee.fr/fr/statistiques/9034814). Historique : séries depuis 2009
  (annoncé, titre d'un lien de cette page vers la page 2410634, non ouverte).
- **Format** : Excel, sans API ; adresses de fichiers stables par édition (lu).
- **Droits** : Licence Ouverte 2.0, réutilisation libre, commerciale comprise, en citant « Source :
  Insee » (lu, https://www.insee.fr/fr/information/2008466).
- **Limite** : ce sont des **sommes** du secteur, pas des médianes : un ratio tiré de ces sommes est
  une moyenne pondérée par la taille, que les grandes entreprises tirent (déduit). Données
  couvertes par le secret statistique marquées `S` (mesuré, ex. `1420Z`).
- **Apport** : le seul repère gratuit, réutilisable et au code NAF de l'entreprise, pour comparer
  ses comptes (bilans INPI) à ceux de son secteur : marge d'excédent brut, rentabilité, chiffre
  d'affaires par salarié. Page Secteur : oui. Score : possible, à décider (§ Proposition).

### INSEE — séries mensuelles (base BDM)

API SDMX publique, sans clé (mesuré, `https://bdm.insee.fr/series/sdmx/dataflow` → 200). Même
licence que ci-dessus.
- **Indices de chiffre d'affaires** (`ICA-2021-COMMERCE`, `-SERVICES`, `-IND-CONS`, mesuré) : par
  **sous-classe** NAF (ex. 56.10A, série 010774535, de 1999-01 à 2026-09), France seulement,
  base 100 en 2021. 2021 est une année de fermetures : comparer un mois à celui de l'année
  précédente, pas à la base (déduit).
- **Défaillances** (`DEFAILLANCES-ENTREPRISES`, mesuré) : 11 regroupements (AZ, BE, FZ, G, H, I,
  JZ, KZ, LZ, MN, PQS) pour la France et les régions, mensuel en cumul sur 12 mois ; tous secteurs
  seulement par département, trimestriel. Depuis 1990 ; dernier point 2026-08. Découpage proche de
  celui de la Banque de France (`PQS` ici, `PS` là-bas), qui a deux mois d'avance (2026-10,
  ci-dessous).
- **Enquêtes de conjoncture** (`ENQ-CONJ-*`, `CLIMAT-AFFAIRES`, mesuré) : soldes d'opinion, France,
  par regroupements A17 / A38 en industrie, quelques divisions en services (55, 56, 78…) et en
  commerce, jusqu'à 2026-11 ou 2026-T4 ; début non relevé. L'enquête de l'artisanat du bâtiment
  s'arrête en 2023-T4 (mesuré).
- **Emploi salarié trimestriel** (`EMPLOI-SALARIE-TRIM-NATIONAL`, mesuré) : A17, A38 et quelques
  divisions, France, jusqu'à 2026-T3 ; début non relevé.
- **Apport** : tendance récente d'un secteur (chiffre d'affaires du mois, climat). Page Secteur :
  oui, pour la tendance datée. Score : non, l'indice est national.

### Urssaf — établissements et salariés

API ouverte (Opendatasoft), sans clé (mesuré, `https://open.urssaf.fr/api/explore/v2.1/`).
- **Établissements et salariés par commune × code APE** (`etablissements-et-effectifs-salaries-
  au-niveau-commune-x-ape-last`, mesuré) : 1 227 408 lignes, une colonne par année du 31/12/2006
  au 31/12/2025 ; département, zone d'emploi, EPCI, commune ; code APE sans point (`2561Z`), à
  normaliser par `NafService::toCanonical()`. Secret statistique : valeurs vides (mesuré).
- **Masse salariale par NA88** (division), France, depuis 1998 (mesuré) ; par NA38 et région.
- **Taux d'impayés de cotisations** des entreprises de 10 salariés ou plus, mensuel, par région,
  tous secteurs (mesuré, `taux-rar-horsto-mensuels-…`).
- **Procédures collectives** par région et nature, trimestriel, tous secteurs (mesuré).
- **Droits** : licence ODbL (mesuré, métadonnées). Elle impose de partager sous la même licence
  une base **dérivée** que l'on diffuse ; l'affichage de chiffres tirés de la base est permis en
  citant la source (supposé, lecture de l'ODbL, à confirmer si la base dérivée sortait de Cimeo).
- **Apport** : emploi salarié d'un secteur sur un territoire et son évolution sur vingt ans, au
  code NAF de l'entreprise. Page Secteur : oui. Score : non (contexte).

### Banque de France — Webstat

Exports CSV complets sans clé (mesuré, ex. `https://webstat.banque-france.fr/export/csv/fr/catalogue/diren`,
85 Mo, séparateur `;`, virgule décimale). L'API demande une clé gratuite, sur inscription, 10 000
requêtes par jour (lu, guide de migration de l'API). Droits : réutilisation « à des fins
commerciales ou non », en citant la Banque de France et la date de mise à jour (lu,
https://www.banque-france.fr/fr/infos-legales) ; data.gouv la marque « non spécifiée ».
- **Défaillances** (jeu DIREN, famille DE, mesuré) : 11 regroupements (AZ, BE, FZ, G, H, I, JZ,
  KZ, LZ, MN, PS) × France, 13 régions et DOM ; tous secteurs pour 101 départements ; par taille
  (TPE, PME…) en France seulement. Mensuel en cumul sur 12 mois, depuis 1990 ; dernier point
  2026-10, mis à jour le 2026-12-04 (mesuré). Révisé chaque mois (lu, Stat Info).
- **Enquêtes de conjoncture** nationales (CONJ, 126 Mo) et régionales (CONJ2, 551 Mo), mensuelles
  (mesuré) : soldes d'opinion (activité, carnets, prix, effectifs, trésorerie) ; A17 / A38 en
  industrie, regroupements et quelques divisions en services ; en région, 5 industries, 3 services,
  bâtiment, travaux publics. Depuis 1976 (industrie), 2002 (services), 2009 (bâtiment), 1996
  (travaux publics, et industrie en région), jusqu'à 2026-10. Le commerce de détail par
  sous-classe s'arrête en 2026-05 (mesuré).
- **Délais de paiement** (famille DP) et **bilans agrégés** (famille BI) : une douzaine de
  sections, France, annuel, 2019 à 2024 ou 2025 (mesuré).
- **Crédits aux entreprises par secteur** (famille CR) : ≈A10, France, mensuel depuis 2006 ; le
  découpage régional s'arrête en 2013 (mesuré).
- **Fascicules d'indicateurs sectoriels** (FIBEN) : 30 ratios en **quartiles** par section et
  division NAF, annuels, PDF seulement ; « aucune représentation ou reproduction, même partielle
  […] sans l'autorisation expresse de la Banque de France » (lu, fascicule division 10).
- **Apport** : la tendance des défaillances d'un secteur, d'une région et d'un département, la plus
  fraîche des sources gratuites. Page Secteur : oui. Score : possible en contexte territorial, à
  décider.

### Bpifrance Le Lab

- **Baromètre semestriel TPE-PME** (lu, https://lelab.bpifrance.fr/donnees-partagees/,
  `Barometre-TPE-PME-Series-longues.xlsx`) : soldes d'opinion (activité, emploi, investissement,
  trésorerie, carnets, crédit) sur **6 secteurs sans code NAF** (industrie, construction, commerce,
  transports, tourisme, services), de 1995 à mai 2026 ; 12 régions tous secteurs depuis 2009. Deux
  éditions par an (juillet, janvier). Environ 4 600 réponses (lu, PDF 2026).
- **Baromètre trimestriel avec Rexecode** : ensemble seulement, 2017 à 2026-T2 (lu).
- **Droits** : « réutilisées, mais seulement à des fins non commerciales […] à condition de
  mentionner précisément la source » (lu, texte de chaque fichier). `data.bpifrance.fr` n'existe
  pas (mesuré).
- **Apport** : moral des dirigeants de PME par grand secteur. Faible : 6 secteurs, déjà couverts
  plus finement par l'INSEE et la Banque de France, et clause non commerciale.

### Ipsos

Aucun baromètre de conjoncture des PME trouvé en 2026, aucune donnée sectorielle téléchargeable
(annoncé, recherches). Ses enquêtes trouvées portent sur d'autres sujets (santé des dirigeants pour
AG2R, IA dans les TPE pour Google). Pas de partenariat Bpifrance : le Lab mène ses enquêtes lui-même
ou avec Rexecode (lu, méthodes des PDF). Rien à prendre.

### Altares et autres études de défaillances

- **Altares** : étude trimestrielle gratuite en PDF (lu, T3 2026, 21 pages), environ 40 activités
  définies par codes NAF, régions, tableaux sur cinq ans ; collecte auprès des greffes depuis 1987
  (lu, méthode du PDF). Conditions : reproduction et extraction interdites sans accord
  écrit, usage privé (lu, https://www.altares.com/en/terms-and-conditions-of-use/). À lire, pas à
  charger.
- **Ellisphere** (focus régionaux par département), **Allianz Trade**, **Coface** (13 secteurs,
  Europe de l'Ouest sans la France à part), **CPME**, **CCI** (baromètre francilien par
  département, PDF), **Fiducial/Ifop** (TPE, sans résultat sectoriel publié) : PDF ou pages
  bloquées (403), rien de chargeable (lu ou annoncé selon la source).

## Sources payantes

- **Xerfi** : études sectorielles en PDF, de 650 à 3 300 € HT l'étude (lu,
  https://www.xerfi.com/catalogue-general-des-etudes) ; conditions non lues (chargées par script),
  usage interne supposé. Aucune série chargeable.
- **Banque de France, FIBEN sur mesure** : données agrégées sur devis, « tarif minimum de 300 € HT »
  (lu, https://www.banque-france.fr/fr/fiben/espace-adherent/loffre-fiben-sur-mesure) ; c'est la
  voie pour des quartiles de ratios réutilisables. **Acsel** (analyse locale) : environ
  15 000 € HT (annoncé, plaquette de 2026-03).
- **Coface, Allianz Trade, Ellisphere** : offres de notation et de surveillance d'entreprises, prix
  non publiés (supposé : sur devis).

## Synthèse

| Source | Niveau sectoriel | Territoire | Fréquence, dernier point | Historique | Format | Coût | Droits | Page Secteur | Score |
|---|---|---|---|---|---|---|---|---|---|
| INSEE Ésane | sous-classe NAF | France | annuel, 2024 | 2009 (annoncé) | Excel | gratuit | libre, citer | oui | à décider |
| INSEE indices de chiffre d'affaires | sous-classe NAF | France | mensuel, 2026-09 | 1999 | API sans clé | gratuit | libre, citer | oui | non |
| INSEE enquêtes de conjoncture | A17 / A38, quelques divisions | France | mensuel, 2026-11 | non relevé | API sans clé | gratuit | libre, citer | possible | non |
| INSEE créations | une dizaine de secteurs | département | mensuel, 2026-10 | non relevé | API sans clé | gratuit | libre, citer | oui | non |
| Urssaf établissements et salariés | code APE | commune | annuel, 2025 | 2006 | API sans clé | gratuit | ODbL | oui | non |
| Banque de France défaillances | 11 regroupements | région ; département tous secteurs | mensuel, 2026-10 | 1990 | CSV sans clé | gratuit | libre, citer | oui | à décider |
| Banque de France conjoncture | A17 / A38, regroupements | France, 13 régions | mensuel, 2026-10 | 1976 à 2009 | CSV sans clé | gratuit | libre, citer | possible | non |
| Banque de France fascicules (quartiles) | division NAF | France | annuel, 2024 | 2023 | PDF | gratuit | reproduction interdite | non | non |
| Bpifrance baromètres | 6 secteurs sans NAF | 12 régions | semestriel, 2026-05 | 1995 | Excel | gratuit | non commercial | non | non |
| Altares | ≈40 activités NAF | régions | trimestriel, 2026-T3 | 5 ans par étude | PDF | gratuit | extraction interdite | non | non |
| Ipsos | — | — | — | — | — | — | — | non | non |
| Xerfi | étude par marché | France | variable | — | PDF | 650 à 3 300 € HT | contrat | non (budget) | non |
| FIBEN sur mesure | au choix | au choix | à la demande | — | livrable | dès 300 € HT | contrat | non (budget) | non |
| Calcul sur la base | sous-classe NAF | commune | mensuel (SIRENE), quotidien (procédures) | selon la table | — | — | — | oui | — |

## Proposition

1. **Page Secteur, sources gratuites à lire** : INSEE Ésane (comptes du secteur au code NAF),
   Banque de France défaillances (tendance du secteur, de la région et du département), Urssaf
   (salariés et établissements du secteur sur le territoire), et l'indice de chiffre d'affaires
   INSEE pour la tendance du mois ; les créations, par la série de l'INSEE (le stock de Cimeo ne
   garde que les entreprises encore actives). Toutes sont gratuites et sans compte ; l'INSEE et la
   Banque de France se réutilisent en citant la source, l'Urssaf aussi, sous ODbL, à confirmer si
   une base dérivée sortait de Cimeo. Chacune affiche sa date et sa source, comme I3 le demande,
   et se rattache par `code_naf` (NAF 2008) jusqu'à sa bascule en NAF 2025.
2. **Score : rien maintenant, deux pistes pour plus tard.** Le contexte sectoriel ne dit rien
   d'une entreprise précise, et une entrée nouvelle changerait l'empreinte de chaque ligne
   (ADR-016). Les deux scores se distinguent :
   - **score reprise** : il a déjà un critère secteur, 30 points sur un barème écrit à la main par
     préfixe NAF (`config/naf.php`, `App\Domaines\Scores\Regles\Reprise\Secteur`), et la
     valorisation lit des tables par division écrites à la main (même fichier). Ésane pourrait
     **étayer ou recalibrer** ce barème (marge, rentabilité, chiffre d'affaires par salarié du
     secteur) ; il ne donne aucun prix de cession, donc pas les multiples de valorisation
     (déduit). C'est la piste la plus directe ;
   - **score vendeur** : mesuré sur le passé, « le secteur » ne classe pas les vendeurs
     (`METIER.md`, signaux qui classent). L'écart des comptes de l'entreprise à ceux de son
     secteur ou la tendance des défaillances de sa région seraient des signaux nouveaux, à
     mesurer de la même façon avant d'entrer ; rien ne dit qu'ils classeraient.
3. **Écarter** : Bpifrance (clause non commerciale, 6 secteurs sans NAF), Ipsos (rien de
   sectoriel), Altares et fascicules de la Banque de France (reproduction interdite), Coface,
   Allianz Trade, Ellisphere, CPME, CCI (rien de chargeable).
4. **Payant, reporter** jusqu'à un budget : FIBEN sur mesure (quartiles de ratios réutilisables,
   dès 300 € HT), Xerfi (études à lire, pas à charger).

## Décision

Prise avec l'utilisateur le 2026-12-06. La proposition est retenue, sauf sur un point : Cimeo est
à **usage personnel** de l'utilisateur, qui garde aussi les sources à clause restrictive.
1. **Page Secteur** (I3, #203) : elle lira les cinq sources gratuites, à savoir INSEE Ésane, Banque de
   France défaillances, Urssaf établissements et salariés, indices de chiffre d'affaires INSEE et
   créations INSEE. Leur lecture dans le code se cadre avec I3 ou un lot suivant.
2. **Sources à clause restrictive, gardées** pour cet usage personnel :
   - **Bpifrance**, baromètres TPE-PME : la clause « fins non commerciales » est tenue ;
   - **Altares**, études trimestrielles des défaillances, et **fascicules d'indicateurs sectoriels**
     de la Banque de France (ratios en quartiles par division NAF) : chargés malgré leurs
     conditions (extraction et reproduction interdites sans accord écrit), écart assumé par
     l'utilisateur. Toutes deux ne publient qu'en PDF : leur chargement demande une extraction de
     tableaux, à cadrer avec la lecture.

   Si Cimeo sert un jour à d'autres que l'utilisateur (vision produit : proposer des entreprises
   à des investisseurs), ce point est à revoir avant.
3. **Score** : rien maintenant, aucun ticket. Les deux pistes (recalibrer le critère secteur du
   score reprise par Ésane, mesurer de nouveaux signaux sectoriels pour le score vendeur) restent
   notées ici.
4. **Écartés** : Ipsos, Coface, Allianz Trade, Ellisphere, la CPME et les CCI (rien de
   chargeable).
5. **Payantes** (FIBEN sur mesure, Xerfi) : reportées jusqu'à un budget (décision du 2026-11-25).
