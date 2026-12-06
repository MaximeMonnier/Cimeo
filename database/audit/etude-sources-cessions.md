# Étude des sources d'entreprises à vendre (#569)

Écrite le 2026-12-02. Elle cherche, hors ventes de fonds de commerce, les sources gratuites qui
montrent une entreprise **à vendre**, avant la vente, et note une décision par source : remplacer,
compléter ou reporter. Elle ne développe rien : une source retenue se branche par un ticket à part,
et n'entre dans la mesure des signaux qu'après ce branchement (décision du 2026-12-01, #569). Le
sort du module Cessions relève de I0 (#200), qui lit cette étude.

Trois niveaux de preuve, toujours dits :
- **mesuré** : sortie de `database/audit/essais-sources-cessions.php`, versée dans
  `database/audit/essais-sources-cessions.txt` (base de dev, `lu_utc` 2026-12-02 10:53:11 ; pages
  publiques lues sans compte, une requête toutes les 2 s) ;
- **lu** : page du site lue le 2026-12-02, sans compte ni formulaire, adresse citée quand elle a
  été relevée ;
- **déduit** : calculé à partir d'un chiffre mesuré ;
- **annoncé** ou **supposé** : chiffre donné par un tiers, ou hypothèse, non vérifié.

Seules les sources gratuites sont étudiées : les essais payants attendent un budget (#524).

## Limites des sources actuelles

| Source | Ce qu'elle montre | Identifie l'entreprise | Volume mesuré (dev) | Fraîcheur | Limite principale |
|---|---|---|---|---|---|
| Ventes de fonds, BODACC A (`bodacc_scan`) | ventes **faites** de fonds de commerce | oui, cédant dans le JSON, acquéreur en `siren` | 47 409 en 2024, 47 494 en 2025, 43 498 en 2026 au 2026-11-30 (SA3) | quotidienne | après la vente ; cible secondaire du produit (`METIER.md`, Entreprise qui a vendu) |
| Annonces Greffe (`listings`) | ventes faites de fonds | oui, 233 annonces avec SIREN sur 242, tous lus dans le texte (SA1) | 242 depuis le 2026-05-26, 47 dans les 90 jours | quotidienne | après la vente ; secteur sur 1 annonce, aucun chiffre d'affaires (SA1) |
| Annonces JAL (`listings`) | ventes faites de fonds | 263 annonces avec SIREN sur 329, dont 198 lus dans le texte (SA1) ; les 65 autres résolus par le nom (déduit) | 329, 115 dans les 90 jours | quotidienne | après la vente ; aucun secteur ni chiffre d'affaires |
| Transentreprise (`listings`) | entreprises **à vendre** (CCI et CMA) | **non** : 12 annonces avec SIREN sur 2 051 (SA1) | 2 051, 742 dans les 90 jours ; 6 950 offres sur le site (lu) | flux des offres de la semaine (lu) | anonyme par construction ; **conditions d'utilisation contraires à l'usage actuel** (ci-dessous) |
| Presse (`ma_news`) | rachats et cessions annoncés | 84 articles avec SIREN sur 380 rachats, acquisitions, reprises et cessions (déduit de SA2 ; 119 sur 539 avec les levées de fonds, prises de participation, fusions et articles sans type) | 156 rachats, 119 acquisitions, 52 reprises, 53 cessions pertinents | quotidienne | après la vente, ou à l'annonce de l'opération ; peu de cas |
| Jugements arrêtant un plan de cession (`bodacc_announcements`) | ventes judiciaires **faites** | oui | 4 092 annonces, 4 049 SIREN distincts, 849 dans l'année (SA4, sélection de l'ADR-016 avant retrait des plans résolus) | quotidienne | après la vente |

La dev n'a créé aucune annonce en septembre 2026, quelle que soit la source (SA5, aucun mois
2026-09 ; scheduler arrêté, supposé) : les volumes des 90 jours sont des minima. Transentreprise ne
renseigne le chiffre d'affaires que sur 177 annonces sur 2 051, toutes sous 2 M€ (SA1, plus grand
`ca_max` 1 986 000 €).

Ce tableau ne juge le JAL et le Greffe que sur la vente de fonds qu'ils relèvent : toutes leurs
rubriques, les autres journaux et les sources payantes sont étudiés dans
`database/audit/etude-sources-annonces.md` (#628).

**Constat.** Une seule source actuelle montre une entreprise avant sa vente, Transentreprise, et
elle ne la nomme pas. Toutes les autres constatent une vente faite.

**Transentreprise, conditions d'utilisation** (lu, https://www.transentreprise.com/information/mentions,
mot pour mot) : il est interdit « de réutiliser, diffuser, republier ou agréger, à quelque titre
que ce soit, les flux RSS relatifs aux annonces » ; « Les flux RSS sont destinés à un usage
strictement personnel et privé » ; « Toute utilisation, extraction ou diffusion, au-delà d'un usage
strictement personnel et privé, est soumise à une demande d'autorisation écrite adressée à
l'éditeur » (CCI de région Auvergne-Rhône-Alpes). Cimeo stocke ce flux dans `listings` et le lit
dans le score vendeur (`METIER.md`, Entreprise qui a vendu, `listings`) : usage commercial sans autorisation. Le
commentaire de `app/Services/RssWatcherService.php` le savait déjà (« Ne pas redistribuer le
contenu ni l'utiliser à des fins commerciales »).

## Ce que montrent les places d'annonces

Les places d'annonces de cession sont **anonymes par construction** : le cédant cache son nom
jusqu'à la mise en relation (lu sur chaque site ouvert : Transentreprise, CRA, Michel Simond,
portail UIMM de Fusacq). Aucune ne donne de SIREN. Une annonce anonyme ne se rattache à aucune
entreprise de la base : elle ne nourrit ni le score vendeur, ni la fiche, seulement une liste
d'opportunités du marché. Et toutes les conditions d'utilisation lues interdisent l'usage
professionnel ou commercial sans accord écrit.

La seule famille de sources qui **nomme** l'entreprise avant la vente est celle des entreprises en
procédure collective, que la loi oblige à publier : l'article R642-40 du code de commerce prévoit
la publicité des cessions par « un service informatique accessible par l'internet », et les
caractéristiques de l'entreprise sont consultables au greffe par « tout intéressé » (lu,
Légifrance, `LEGIARTI000045921279`). C'est aussi le cœur de la vision du produit : des
entreprises en difficulté à proposer aux investisseurs.

## Les sources, une par une

### Actify (CNAJMJ) — offres de reprise des entreprises en procédure

- **Contenu** (lu et mesuré) : le portail des administrateurs et mandataires judiciaires
  (https://actify.fr, édité par le Conseil national des administrateurs et mandataires
  judiciaires). Chaque fiche porte le statut (« En commercialisation » ou archivée), la date de
  publication, la **date limite de dépôt des offres**, la tranche de chiffre d'affaires,
  l'ancienneté, la tranche d'effectif, l'adresse, une description (effectif à l'ouverture,
  établissements, immobilisations, stocks) et l'étude chargée du dossier. Sur 30 fiches récentes :
  30 avec date limite, chiffre d'affaires, effectif et code postal (AC2).
- **Identification** : le titre est tantôt la dénomination (« SARL … »), tantôt un intitulé
  d'activité (« Boulangerie pâtisserie en RJ ») ; aucune fiche lue ne donne de SIREN ni de
  tribunal (lu). Mesuré (AC2) : sur 30 fiches récentes, 6 titres portent une forme juridique et
  **6 se rattachent à un seul SIREN** de `sirene_entreprises` par le nom et le code postal, dont
  4 déjà dans `companies` ; sur les 30 plus anciennes, 2 titres et 1 SIREN. Un rapprochement par
  le BODACC (ouverture de procédure au même code postal, même activité, dates proches) relèverait
  ce taux : supposé, non essayé.
- **Volume et historique** (mesuré, AC1) : 7 161 fiches dans les plans de site ; par année de
  dernière modification, une en 2021, 646 en 2022, 1 533 en 2023, 1 497 en 2024, 1 609 en 2025,
  1 875 en 2026 ; les fiches archivées restent lisibles (30 anciennes lues, 3 encore en
  commercialisation, AC2). Environ 300 études publient (lu, filtre « Étude » du site).
- **Accès** : pages HTML publiques, plans de site datés à la minute ; ni flux ni API documentée
  (lu). Coût : gratuit. Fréquence : quotidienne (dernière modification le 2026-12-02 à 10:38 UTC,
  AC1).
- **Légal** : `robots.txt` n'interdit que les PDF (lu, `User-agent: *`, `Disallow: /*.pdf$`). Les
  mentions légales réservent l'usage « à titre personnel, pour information et dans un cadre
  strictement privé », les tiers « s'engagent à ne les utiliser que dans le seul but de présenter
  une offre », et interdisent toute « exploitation commerciale » non autorisée (lu,
  https://actify.fr/mention-legales/). Les fiches nomment le professionnel chargé du dossier
  (nom, téléphone, courriel) : données personnelles à ne pas stocker.
- **Effort** : moyen. Découverte par les plans de site, lecture du HTML de chaque fiche,
  rapprochement du SIREN sans identifiant, accord écrit du CNAJMJ avant tout relevé.

### BODACC, signaux de mise en vente avant le jugement de cession

- **Contenu** : l'API que Cimeo lit déjà (`annonces-commerciales`, DILA). Le redressement
  judiciaire est déjà lu comme « en procédure » (`METIER.md`, Entreprise en difficulté) ; or, en
  redressement, « l'entreprise est à vendre dès le jugement d'ouverture » (lu, notice du greffe du
  tribunal de commerce de Paris). Deux signaux plus nets ne sont pas lus : la liquidation **avec
  maintien de l'activité**, qui prépare une cession, et la **date limite de dépôt des offres**
  écrite dans le complément du jugement.
- **Volume** (mesuré, BO1, annonces de procédures collectives parues depuis le 2025-12-02,
  recherche plein texte, donc approchée) : 208 587 annonces ; « ouverture d'une procédure de
  redressement judiciaire » 21 216 ; « maintien de l'activité » 260 ; « dépôt des offres » 11.
- **Identification** : nom, SIREN et tribunal dans chaque annonce. Coût : gratuit. Licence
  Ouverte (lu, data.gouv). Historique depuis 2008 (déduit : première annonce en base le
  2008-10-08, SA4).
- **Couverture en base** : les procédures se gardent aussi pour un SIREN absent de `companies`
  depuis les lots 4 et 5 (réparations R1 et R2 faites, `database/audit/reparations.md`) : des
  4 092 jugements arrêtant un plan de cession, 1 987 seulement sont rattachés à une ligne de
  `companies` (SA4).
- **Effort** : faible : un filtre de plus sur des annonces déjà relevées.

### CRA, Cédants et Repreneurs d'Affaires

- Association (https://www.cra.asso.fr). 535 opportunités de PME (lu, liste publique paginée),
  avec secteur, codes NAF, région, chiffre d'affaires, valeur demandée et motif ; anonymes, dossier
  détaillé sur demande. Ni flux ni export.
- `robots.txt` sans interdiction (lu). Mentions légales : « Le droit d'usage comprend seulement
  l'autorisation de consulter le site », reproduction « pour un usage collectif ou professionnel »
  interdite (lu).
- Fréquence et historique : non lus. Effort moyen (HTML, accord à obtenir) ; aucune annonce ne
  se rattache à une entreprise.

### Michel Simond

- Réseau de cabinets de cession (https://www.msimond.fr). 684 entreprises à céder (lu), avec
  région, chiffre d'affaires, EBE et prix ; anonymes. Pages HTML et plan de site, ni flux ni API.
- `robots.txt` n'interdit que les pages filtrées (lu). Toute reproduction ou utilisation sans
  autorisation de la directrice de la publication est interdite (lu, mentions légales).
- Fréquence et historique : non lus. Effort moyen ; anonyme.

### Fusacq et ses portails (UIMM, Transmibat, Place des commerces)

- Les fiches les plus riches (comptes sur plusieurs exercices, EBE, trésorerie, salariés, prix)
  sur le portail UIMM opéré par Fusacq (lu, https://opportunites-industrielles.uimm.fr) ;
  anonymes. Fusacq lui-même refuse la lecture (403) ; son `robots.txt` interdit les robots d'IA et
  pose `ai-train=no` (lu). Lecture gratuite, mise en relation payante (annoncé).
- Conditions d'utilisation, fréquence et historique : non lus (403). Effort fort ; accord
  commercial nécessaire (supposé).

### Bourse de la Transmission (Bpifrance)

- Agrège Transentreprise, CRA, Fusacq, Cessionpme et d'autres : 43 000 à 80 000 annonces selon
  les pages (annoncé). Le site refuse la lecture automatique (403 sur l'accueil et `robots.txt`).
  Mise à jour quotidienne (annoncé). Conditions et historique non lus. Effort fort ; un
  partenariat est la seule voie (supposé).

### Mayday

- Média privé (https://www.maydaymag.fr) : appels d'offres de reprise en articles gratuits,
  souvent nominatifs, sans SIREN ; veille complète payante, à partir de 600 € HT par an (lu).
  `robots.txt` : `Crawl-delay: 10` (lu). Conditions : aucune « extraction, utilisation à quelque
  titre que ce soit » de la base, exploitation professionnelle sur accord écrit (lu). Fréquence et
  historique non lus. Effort moyen à fort (texte libre).

### Autres sources examinées

| Source | Constat | Preuve |
|---|---|---|
| Cessionpme | 403 ; surtout fonds et locaux (annoncé) | lu |
| leboncoin | `robots.txt` : « It's forbidden to use search robots or other automatic methods to access Leboncoin.fr » sans permission | lu |
| Bourse des chambres de métiers (entreprendre.artisanat.fr) | en maintenance (503) ; ses offres paraissent aussi dans Transentreprise | lu |
| Sites d'études d'administrateurs (AJAssociés, AJIRE, FHBX) | 20 et 8 offres anonymes, ou renvoi vers Actify ; un format par site | lu |
| Infogreffe Marketplace | 403, domaine disparu ; identité « confidentielle » en 2021 | lu |
| Interenchères | 403 (anti-robot) ; ventes de fonds aux enchères déjà publiées dans les JAL | lu |
| Jeux ouverts (URSSAF, Infogreffe, Firmio) | statistiques agrégées, aucune entreprise | lu |
| Judilibre (décisions des tribunaux de commerce) | API gratuite sur inscription ; présence des décisions commerciales et noms après pseudonymisation non vérifiés | supposé |
| Annonces d'ordres professionnels (officines, cabinets) | niches réservées aux membres, hors cible | supposé |

## Synthèse

| Source | Avant la vente | Nomme l'entreprise | Couverture | Coût | Conditions | Effort | Proposition |
|---|---|---|---|---|---|---|---|
| BODACC, maintien d'activité et date limite des offres | oui | oui, SIREN | ~260 et ~11 par an (BO1) | gratuit | Licence Ouverte | faible | compléter |
| Actify (CNAJMJ) | oui | parfois ; 6 sur 30 rattachées (AC2) | ~1 900 fiches par an (supposé : AC1 date la dernière modification, pas la publication) | gratuit | accord écrit requis | moyen | compléter, après accord |
| Transentreprise (actuelle) | oui | non (12 sur 2 051, SA1) | 6 950 offres (lu) | gratuit | **usage commercial interdit**, usage personnel permis | déjà branché | garder tel quel (usage personnel) |
| Greffe, JAL, presse, plans de cession, ventes de fonds (actuelles) | non | oui | voir le premier tableau | gratuit | — | déjà branché | garder comme preuves de vente |
| CRA, Michel Simond | oui | non | 535 et 684 | gratuit | usage professionnel interdit | moyen | reporter |
| Fusacq, Bpifrance, Mayday | oui | non, ou texte libre | élevée (annoncé) | accord commercial (supposé) | extraction interdite (Mayday) ; non lues (Fusacq, Bpifrance) | fort | reporter |
| Autres (tableau ci-dessus) | — | — | — | — | — | — | reporter |

Aucune source ne **remplace** les actuelles : elles disent une vente faite, que la définition de
la vente (`METIER.md`, Entreprise qui a vendu) utilise, alors que les nouvelles disent une mise en vente.

## Pour I0 (#200)

Le marché des entreprises à vendre hors procédure n'est pas atteignable gratuitement : ses
annonces sont anonymes et leur réutilisation commerciale est interdite partout où elle a été lue.
Le module Cessions ne peut donc montrer, sans accord ni budget, que des ventes faites (BODACC A) ;
un écran d'offres de reprise ne peut venir que d'Actify et du BODACC ; pour Actify, sous accord
s'il est montré à des tiers (décision 2).

## Décision

Décidé le 2026-12-02 par l'utilisateur : les cinq propositions, la deuxième et la troisième revues
par lui le même jour, après la livraison de l'étude (#582) ; la deuxième confirmée le 2026-12-04 (#585).
1. **BODACC, liquidation avec maintien de l'activité et date limite des offres** : compléter. Un
   ticket ajoute ces deux signaux aux annonces de procédure déjà relevées.
2. **Actify** : compléter, sans demande d'accord préalable, pour l'usage personnel de
   l'utilisateur, que les mentions légales réservent « à titre personnel » (#585 branche le
   relevé). Comme pour Transentreprise, la question revient si les offres sont un jour montrées à
   des tiers ; l'ADR-014 (`DECISIONS.md`, coordonnées du mandataire) attend toujours un accord
   écrit du CNAJMJ.
3. **Transentreprise** : garder le relevé tel quel, sans demande d'autorisation pour l'instant.
   Cimeo sert à l'utilisateur seul, sans montrer les annonces à des tiers : c'est l'« usage
   strictement personnel et privé » que permettent les conditions du site. La question revient si
   les annonces sont un jour montrées à des investisseurs ou à des clients.
4. **Greffe, JAL, presse, plans de cession, ventes de fonds** : garder, comme preuves de vente.
   Remplacé le 2026-12-06 pour le Greffe, le JAL et les ventes de fonds : arrêtés
   (`etude-sources-annonces.md`, § Décision).
5. **CRA, Michel Simond, Fusacq, Bpifrance, Mayday et les autres** : reporter, jusqu'à un budget
   ou un partenariat.
