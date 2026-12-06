# Étude des sources d'annonces d'entreprises à vendre (#628)

Écrite le 2026-12-05. Elle cherche où trouver des **PME entières à vendre**, nommées, que le BODACC
ne publie pas. Elle passe en revue toutes les rubriques des deux sites d'annonces légales déjà lus
pour les ventes de fonds, les autres journaux, les appels d'offres de reprise et les plateformes,
gratuites ou payantes. Elle prépare trois décisions de l'utilisateur :
- les sources et rubriques que relèvera #630 ;
- les sources payantes, à prendre maintenant, plus tard ou jamais ;
- le bonus « annonce » du score vendeur (R74).

**Cible**, redite par l'utilisateur le 2026-12-05 : des PME petites et moyennes, sans secteur
particulier. Les ventes de fonds de commerce ne l'intéressent pas. Une source compte si elle
publie des entreprises entières (parts, actions, reprise), pas des fonds.

Niveaux de preuve, toujours dits :
- **mesuré** : sortie de `database/audit/essais-sources-annonces.php`, versée dans
  `database/audit/essais-sources-annonces.txt` (base de dev, `lu_utc` 2026-12-05 22:32:47 ; pages
  publiques lues sans compte, une requête toutes les 2 s, `robots.txt` respecté) ; requêtes sur la
  base de dev citées en ligne ;
- **lu** : page lue le 2026-12-05 ou le 2026-12-06, sans compte ni formulaire, adresse citée ; un
  compte fait sur ces pages, non versé, est « lu » ;
- **déduit** : calculé à partir d'un chiffre mesuré ;
- **annoncé** : chiffre ou fait donné par le site ou un tiers, non vérifié ;
- **supposé** : hypothèse.

Aucun compte d'essai payant n'a été ouvert (décision du 2026-11-25) : une source payante se décrit
d'après ses pages publiques et ses prix publiés.

Transentreprise et Actify sont gardés pour l'usage personnel de l'utilisateur
(`etude-sources-cessions.md`, § Décision). Cette étude ne les refait pas : elle les reprend dans la
synthèse. CRA, Michel Simond, Fusacq, la Bourse de la Transmission et Mayday y sont décrits ; on
n'y ajoute ici que leurs prix.

## Ce que la loi fait publier

- **Vente de parts ou d'actions d'une PME saine.** Aucune annonce **avant** la vente. Après la
  vente, seule une modification des statuts ou des dirigeants se publie. C'est le cas d'une SARL,
  SNC ou SCS : « Toute modification des statuts doit être publiée dans un support d'annonces
  légales », puis inscrite au BODACC (lu,
  https://www.justice.fr/fiche/transmission-entreprise-cession-parts-sociales-tiers). Une SAS ne
  publie pas la vente de ses actions, seulement un changement de président (annoncé, sources
  secondaires ; article R210-9 du code de commerce non relu).
- **Entreprise en redressement judiciaire.** Elle est « à vendre dès le jugement d'ouverture ». La
  loi impose aux mandataires une publicité « au moyen d'un site internet et par voie de presse ».
  Les offres sont déposées au greffe, « où tout intéressé peut en prendre connaissance » (lu,
  notice du greffe du tribunal des activités économiques de Paris,
  https://www.greffe-tae-paris.fr/procedure_download/notice_info_candidats_reprise_entreprise_rj).

**Conséquence.** Une PME saine à vendre ne se lit dans aucune publication légale avant sa vente.
Les seules annonces légales d'une entreprise à vendre sont les appels d'offres de reprise des
entreprises en procédure. Le reste des annonces constate un événement déjà fait.

## Les deux sites d'annonces légales déjà lus

- **annonces-legales.fr** est édité par « LES ECHOS LE PARISIEN SERVICES », SAS (lu,
  https://www.annonces-legales.fr/static/mentions-legales) : c'est la plateforme d'annonces légales
  du groupe Les Echos. Ses annonces paraissent dans plus de 600 journaux habilités, dont Les Echos
  (lu, page de rubrique). Son `robots.txt` n'interdit que les pages filtrées par département et
  quelques chemins techniques (lu). Aucune clause sur la réutilisation n'a été trouvée.
- **lelegaliste.fr** a un `robots.txt` qui interdit `/annonces-publiees/<rubrique>/`, donc les
  pages 2 et suivantes de chaque liste, ventes de fonds comprises (lu, 2026-12-05). L'essai n'a lu
  que la première page. **Le relevé actuel lit les pages 2 à 5**
  (`git grep -n "MAX_PAGES = 5" -- app/Services/GreffeScraperService.php`) : #630 ne lira que la
  première, environ 30 annonces.

Rubriques proposées par les deux sites (lu, listes des formulaires) :
- **annonces-legales.fr** : 40 types. Ceux qui touchent une vente ou la vie d'une entreprise sont
  la vente de fonds, la cession de parts de SNC, SCS ou SCP, le changement de dirigeant, la vente
  aux enchères, la location-gérance, la dissolution, la fusion, la continuation malgré les pertes,
  la modification du capital, la déclaration de créances, ainsi que la rédaction libre et le texte
  libre.
- **lelegaliste.fr** : 31 types, sans vente aux enchères ni texte libre.
- **Aucune rubrique « appel d'offres de reprise » ni « cession d'entreprise »** sur l'un ou
  l'autre.

### Mesures, rubrique par rubrique

Pour chaque rubrique, l'essai lit le volume, puis un échantillon de 10 annonces au plus, publiées
de préférence depuis au moins 45 jours. Le délai laisse au BODACC le temps de publier la même
modification. Ont été mesurés :
- le SIREN, lu dans le texte de l'annonce seule ;
- la taille de l'entreprise, d'après la tranche SIRENE ;
- une modification du BODACC sur le même SIREN, de 30 jours avant à 90 jours après l'annonce ;
- les motifs « offres de reprise », « fonds de commerce » et « parts ou actions cédées ».

Les listes d'annonces-legales.fr rendent 100 annonces distinctes sur 3 pages, jamais plus (RU1) :
leurs volumes sont des minima, et les pages 4 à 40 lues en plus n'ont rien ajouté. Sur
lelegaliste.fr, seule la première page est lue (`robots.txt`). Treize rubriques n'ont donc que des
annonces de moins de 45 jours (`echantillon=recentes`), dont six sur annonces-legales.fr (une
vide) et sept sur lelegaliste.fr. Le BODACC de dev s'arrêtant au 2026-12-02
(`SELECT MAX(date_publication) FROM bodacc_scan`), leur colonne BODACC est un minimum (« ≥ n ») ou,
à zéro, « non mesurable ».

| Site · rubrique | Volume lu (RU1) | SIREN lu | PME 10-249 salariés | Modification BODACC proche (délai médian) | Offres de reprise | Constat |
|---|---|---|---|---|---|---|
| AL · vente de fonds | ≥ 29 en 30 jours | 10 sur 10 | 1 sur 9 | 2 sur 10 | 0 | hors cible |
| AL · cession de parts SNC, SCS, SCP | ≥ 6 en 30 jours | 9 sur 10 | 0 sur 9 | 5 sur 9 (22 j) | 0 | vente d'entreprise faite, très petites sociétés |
| AL · changement de dirigeant | ≥ 100 en 5 jours | 10 sur 10 | 0 sur 10 | ≥ 2 sur 10 | 0 | aussi au BODACC (modifications) |
| AL · vente aux enchères | 99, depuis 2021 ; 2 en 30 jours | 1 sur 10 | 0 sur 1 | 0 sur 1 | 0 | immeubles et biens, rarement une entreprise |
| AL · rédaction libre | ≥ 8 en 30 jours | 4 sur 10 | 0 sur 3 | 2 sur 4 (41 j) | 0 | divers, aucune mise en vente |
| AL · texte libre | ≥ 3 en 30 jours | 9 sur 10 | 2 sur 8 | 4 sur 9 (15 j) | 0 | divers, aucune mise en vente |
| AL · mise en location-gérance | ≥ 62 en 30 jours | 2 sur 5 | 0 sur 2 | 0 sur 2 | 0 | fonds, hors cible |
| AL · dissolution anticipée (`radiation-anticipee`) | ≥ 100 en 3 jours | 10 sur 10 | 0 sur 10 | non mesurable | 0 | aussi au BODACC |
| AL · dissolution anticipée (`rl-dissolution-anticipee`) | ≥ 22 en 30 jours | 10 sur 10 | 0 sur 7 | 5 sur 10 (9 j) | 0 | aussi au BODACC |
| AL · dissolution par TUP | ≥ 100 en 17 jours | 10 sur 10 | 0 sur 10 | non mesurable | 0 | absorption par l'associé unique |
| AL · fusion | ≥ 4 en 30 jours | 9 sur 10 | 0 sur 7 | 3 sur 9 (9 j) | 0 | aussi au BODACC |
| AL · déclaration de créances | 0 | — | — | — | — | rubrique vide |
| AL · continuation malgré les pertes | ≥ 100 en 11 jours | 10 sur 10 | **4 sur 10** | non mesurable | 0 | **absente du BODACC** (ci-dessous) |
| AL · modification du capital | ≥ 100 en 10 jours | 9 sur 10 | 1 sur 9 | ≥ 2 sur 9 | 0 | aussi au BODACC |
| LL · vente de fonds | 30, 9 en 30 jours | 7 sur 7 | 0 sur 7 | 0 sur 7 | 0 | hors cible |
| LL · changement de gérant | 30 en 3 jours | 10 sur 10 | 1 sur 10 | non mesurable | 0 | aussi au BODACC |
| LL · dissolution | 30 en 4 jours | 10 sur 10 | 0 sur 10 | non mesurable | 0 | aussi au BODACC |
| LL · liquidation | 30 en 5 jours | 10 sur 10 | 1 sur 10 | ≥ 5 sur 10 | 0 | aussi au BODACC |
| LL · location-gérance | 30 en 26 jours | 9 sur 10 | 0 sur 9 | non mesurable | 0 | fonds, hors cible |
| LL · continuation malgré les pertes | 30 en 17 jours | 10 sur 10 | 0 sur 10 | non mesurable | 0 | absente du BODACC |
| LL · modification du capital | 30 en 16 jours | 10 sur 10 | 1 sur 10 | ≥ 2 sur 10 | 0 | aussi au BODACC |
| LL · dissolution par TUP | 30, 11 en 30 jours | 10 sur 10 | 0 sur 10 | 10 sur 10 (11 j) | 0 | aussi au BODACC |
| LL · modifications multiples | 30 en 5 jours | 10 sur 10 | 0 sur 9 | non mesurable | 0 | aussi au BODACC |

AL : annonces-legales.fr ; LL : lelegaliste.fr. « PME 10-249 » : sur les SIREN trouvés dans
`sirene_entreprises`.

**Constats (mesuré).**
- **Aucune offre de reprise** dans les 212 annonces lues sur les 23 rubriques : aucun des deux
  sites ne publie de mise en vente d'entreprise.
- Les annonces nomment presque toujours l'entreprise : 189 SIREN valides sur 212 annonces lues.
- **Les PME sont rares** : 11 PME de 10 à 249 salariés sur 180 SIREN trouvés dans SIRENE (6 %,
  déduit). Le reste, ce sont de très petites entreprises ou des sociétés sans salarié déclaré.
- Une annonce de modification devance le BODACC de 9 à 41 jours (délais médians mesurés) : c'est
  la même information, un peu plus tôt.

### Continuation de l'activité malgré les pertes

Quand les capitaux propres tombent sous la moitié du capital, les associés doivent décider de
dissoudre ou de continuer, et publier leur décision. C'est un signal de difficulté, pas de mise en
vente.
- **Absent du BODACC stocké** (mesuré, dev). Sur les 58 198 modifications publiées depuis le
  2026-11-01, aucune ne décrit une continuation malgré les pertes : les 174 qui citent les
  « capitaux » et les 22 qui citent une « perte » décrivent des changements d'administration, de
  capital ou d'activité (`LOWER(bodacc_raw) LIKE '%capitaux%'`, puis regroupement par
  `modificationsgenerales`).
- **Proportion de PME la plus haute de l'essai** : 4 sur 10 sur annonces-legales.fr, 0 sur 10 sur
  lelegaliste.fr (mesuré).
- **Volume** : au moins 100 en 11 jours sur annonces-legales.fr et 30 en 17 jours sur
  lelegaliste.fr (RU1), soit au moins 10 par jour sur les deux sites (déduit, minimum).
- **Doublon partiel avec les comptes** : les capitaux propres sont déjà lus dans les comptes déposés
  (`git grep -l -i "capitaux" -- app/Domaines/Comptes`). L'annonce couvre aussi les entreprises
  dont les comptes sont confidentiels (supposé).
- **Hors du périmètre de #630**, qui relève les mises en vente : relever ce signal demande un
  ticket de difficulté à part.

## Autres journaux et appels d'offres de reprise

| Source | Constat | Nomme l'entreprise | Preuve |
|---|---|---|---|
| Les Echos, édition du vendredi | Rubrique « Reprises d'entreprises », reprise en ligne : § Offres de reprise, d'où elles viennent. | papier : souvent ; site : non | lu le 2026-12-06 |
| La Gazette France (https://www.lagazettefrance.fr/annonces-legales/) | Le filtre des annonces propose « Offres de reprise », « Plan de cession », « Cession de parts », par département, mais sans adresse propre à la catégorie. Une annonce lue (https://www.lagazettefrance.fr/annonce-legale/91514684, Nord, 02/10/2026) : activité, chiffre d'affaires, résultat, 3 salariés, date limite des offres, administrateur nommé, **société ni nommée ni située**. Le `robots.txt` interdit la recherche et la pagination (`page`, `q`). Volume non mesuré. | **non** | lu |
| actulegales.fr (base centrale des annonces légales, loi n° 55-4 de 1955) | 403 | — | lu (403), le reste annoncé |
| Usine Nouvelle, « cessions et reprises d'entreprises » | 403 | — | lu (403) |
| Le Journal des Entreprises | Habilité aux annonces légales depuis le 01/01/2026 (Paris, Loire-Atlantique), avec le groupe Les Echos Le Parisien ; aucune rubrique de reprise trouvée | — | annoncé |
| Sites des administrateurs judiciaires, Actify (CNAJMJ) | Source d'origine des appels d'offres, que la loi oblige à publier. Actify est déjà gardé : 6 fiches récentes sur 30 rattachées à un seul SIREN (étude #569, AC2). | parfois | lu (étude #569) |
| Marketplace Infogreffe (avec le CRA depuis fin 2023) | Mise en relation entre cédants et repreneurs, accès par compte MonIdenum ; 403 | non (supposé) | annoncé |
| Affiches Parisiennes, Petites Affiches, Le Moniteur, Ouest-France légales | Non lus | — | — |

**Constat.** La seule mise en vente publique d'une entreprise entière est l'appel d'offres de
reprise d'une entreprise en procédure. Les PME saines à vendre ne se publient que sur des places
d'annonces anonymes (étude #569).

## Offres de reprise, d'où elles viennent

Relevé le 2026-12-06, à la suite de pages des Echos (23, 30 et 31 octobre 2026) photographiées par
l'utilisateur. **Cible**, redite le même jour : ces entreprises en procédure, PME surtout, sont au
cœur de la cible ; il faut les rassembler toutes, par les journaux ou à leur source. Pages lues sans
compte, une requête toutes les 2 s, pages gardées dans le scratchpad de la session (non versées).

**Aucun point central.** La loi impose une publicité « au moyen d'un site internet et par voie de
presse » (§ Ce que la loi fait publier), sans dire lequel. Le CNAJMJ renvoie à Actify, mais aucun
site de cabinet lu ne renvoie à Actify (lu). France compte 175 administrateurs judiciaires au
1er janvier 2026 (annoncé, bilan démographique AJ-MJ 2026 du ministère de la Justice, PDF non lu).

**Actify en contient peu.** Cimeo lit tout Actify par son plan de site : 276 fiches, dont 186 « En
commercialisation » (mesuré, compte de la table, groupé par `statut`,
`offres_reprise`). Le manque ne vient donc pas de Cimeo mais des
cabinets, qui n'y publient pas tous leurs dossiers (supposé : aucune obligation lue).

### Les Echos, reprise-entreprise.lesechos.fr

- 65 annonces en ligne sur 8 pages, postées du 30 juillet au 5 décembre 2026 (lu). `robots.txt`
  absent (404, lu) ; conditions d'utilisation non lues.
- Chaque annonce donne l'activité, la localisation (commune, ou seulement département ou région),
  l'effectif, le chiffre d'affaires, la date limite des offres, l'administrateur, et souvent la date
  du jugement d'ouverture (lu). **Le nom n'y est pas** ; le journal papier l'écrit souvent (Bugnot,
  Breacast, Forges de Tarbes, France Aligrain, Duroment…).
- Effectif lu de 10 à 249 salariés : une trentaine des 65, quelques doublons compris (déduit).
- **Hors d'Actify** : 6 des 65 s'y retrouvent par la commune et l'activité (BUGNOT 55,
  Plastiferm, Ovimpex, Minitrucks Robotics, un centre dentaire à Tours, des produits à base
  d'insectes à Rethel) ; les autres n'y sont pas (mesuré sur `offres_reprise.commune`, activité comparée à la main, sans SIREN).
- **Nom retrouvé par le BODACC** : l'annonce de Chauvency-Saint-Hubert (44 salariés, redressement
  du 30/07/2026) donne deux ouvertures de redressement ce jour-là dans cette commune, BUGNOT 55
  (384 564 225, PME) et sa holding (mesuré, `bodacc_announcements.date_jugement`, `sirene_entreprises`).
  Un seul essai : le taux de rapprochement reste à mesurer.

### Sites des cabinets

| Cabinet | Page de liste | Dossiers | Nom écrit | Format | `robots.txt` sur la liste |
|---|---|---|---|---|---|
| Ajilink | ajilink.fr/offres/ ; JSON public `/wp-json/wp/v2/offer` | 228 fiches dans le JSON (mesuré, `x-wp-total`), ~18 depuis le 06/10 | oui | HTML, JSON | fichier vide |
| AJ Associés | ajassocies.fr/biens/ ; JSON `/wp-json/aja-offres/v1/offres` | 95, dont 19 ouvertes | **non**, une activité | JSON lisible sans clé | `Disallow: /*?*`, rien sur la liste |
| CBF Associés | aj-dataroom.fr/les-datarooms.html | ~51 sur 5 pages | oui | HTML | vide |
| AJ UP, P2G, AJIRE, Trajectoire, Adjust, Serrano, réAJir | `/anonym/reprise/search` sur la data room de chacun (logiciel Gemweb) | 30, 6, 4, 4, 0, 0, 0 | oui, le plus souvent | HTML, même gabarit | `Disallow: /pj/ /anonym/mandat/creance/` |
| AJRS | dataroom.aj-rs.com/entreprises-a-ceder | 10 | oui, effectif et CA exacts, date du jugement | HTML | vide |
| Abitbol & Rousselet | abitbol-rousselet.fr/recherche-d-acquereur | 9 | parfois | HTML | rien sur la liste |
| FHBX | dataroom.fhbx.eu/anonym/reprise/search | inconnu | inconnu | JavaScript, API à clé non appelée | — |
| AJ Partenaires | ajpartenaires.fr/annonces/ | 0 ce jour | — | HTML | absent |
| Thevenot Partners | data room derrière connexion | — | — | — | — |
| Minerva AJ, Meynet, 2M & Associés, AMAJ, JPA | aucune liste ou aucun site trouvé | — | — | — | — |

Preuve : lu le 2026-12-06 par un agent de la session, contrôlé ici sur Ajilink (`x-wp-total: 228`)
et AJ UP (liste et `robots.txt`). Aucune source ne donne le SIREN : il se retrouve par le nom, la
commune ou le département, et la date du jugement au BODACC.

**Conditions.** Les pages Gemweb portent une clause qui interdit « toute reproduction, totale ou
partielle, et toute représentation du contenu substantiel » (lu, page `/infolegale` d'AJ UP) ;
Ajilink, une clause générale de propriété intellectuelle. Un usage personnel, comme pour Actify et
Transentreprise : confirmé par l'utilisateur (§ Décision, point 2).

## Sources payantes

Prix et offres lus sur les pages publiques le 2026-12-05 ; aucun compte ouvert.

| Source | Ce qu'elle vend | Entreprises à vendre nommées | Prix | API | Preuve |
|---|---|---|---|---|---|
| Fusacq | Annonces de cession, mise en relation | non, anonymes | packs de 150 € HT pour 5 contacts ; abonnement de 695 à 1 195 € HT par an | non trouvée | annoncé (site en 403) |
| CRA | Annonces de PME, dossier sur demande, adhésion de repreneur avec entretien | non, anonymes | cotisation non trouvée | non | annoncé |
| Mayday | Veille des appels d'offres de reprise, souvent nominatifs | souvent le nom, pas de SIREN (étude #569) | dès 600 € HT par an | non | lu (étude #569) |
| CFNEWS | Actualité des fusions et rachats nommés, **après** l'opération | non, vente faite | site en 403 ; 115,50 € par mois sur un site de revente, non officiel | non trouvée | annoncé |
| Infolegale | Score, alertes, événements légaux, surveillance | non | « dès 1 980 €/an » ; API sur devis | sur devis | lu (https://www.infolegale.fr/nos-tarifs) |
| Société.com | Fiches, surveillance, veille par secteur et territoire, estimation de valeur | non | 19,90 € par mois (Plus) ; 49,90 € HT par mois (Pro) | 500 à 2 500 crédits par mois | lu (https://www.societe.com/offres.html) |
| Pappers | Données, surveillance, webhooks | non | non trouvé (403) | à jetons | annoncé |
| Corporama | Prospection et événements (nominations, déménagements) | non | Bronze, Silver, Gold, sans montant publié | en Gold | lu (https://corporama.fr/) |
| Altares-D&B, Ellisphere | Données et solvabilité | non | sur devis | sur devis | annoncé |
| Bourse de la Transmission (Bpifrance) | Agrège les places d'annonces, près de 43 000 annonces | non, anonymes | gratuit en lecture ; site en 403 | non | annoncé |

**Constat.** Aucune base payante trouvée ne vend une liste de PME à vendre **nommées**. Deux
familles seulement :
- les places d'annonces payantes (Fusacq, CRA), anonymes, qui vendent la mise en relation ;
- les bases de données légales (Infolegale, Société.com, Pappers), qui revendent les mêmes
  événements que le BODACC et les annonces légales, déjà lus gratuitement.

Mayday est la seule à nommer souvent l'entreprise, sur des entreprises en procédure, dont
le recouvrement avec Actify, Les Echos et les sites des cabinets n'est pas mesuré.

## Synthèse

| Source | À vendre (avant la vente) | Identification | Apport hors BODACC | Volume | Coût | Conditions | Effort | Proposition |
|---|---|---|---|---|---|---|---|---|
| Ventes de fonds, AL et LL (actuelles) | non, vente faite | SIREN | aucun pour la cible : fonds | ≥ 29 en 30 j (AL), 30 par page (LL) | gratuit | LL : pages 2+ interdites | déjà branché | **arrêter** (hors cible) |
| Dissolutions amiables, JAL (actuelles) | non | SIREN | 9 jours d'avance sur le BODACC (médiane, `rl-dissolution-anticipee`) ; `dissolution-amiable`, lue par le relevé actuel, non mesurée sous ce nom | ≥ 100 en 3 jours (AL) | gratuit | — | déjà branché | **arrêter** (au BODACC, hors signaux de METIER.md) |
| Cession de parts SNC, SCS, SCP (AL) | non, vente faite | SIREN | 22 jours d'avance ; aucune PME sur 9 | ≥ 6 en 30 j | gratuit | — | faible | ne pas relever |
| Changement de dirigeant, capital, fusion, TUP, liquidation (AL, LL) | non | SIREN | quelques jours à semaines d'avance sur le BODACC | élevé | gratuit | — | moyen | ne pas relever (déjà lus au BODACC) |
| Vente aux enchères, rédaction et texte libres (AL) | non mesuré | SIREN rare (enchères) | aucune mise en vente lue | faible | gratuit | — | moyen | ne pas relever |
| Continuation malgré les pertes (AL, LL) | non, difficulté | SIREN | **absente du BODACC** ; 4 PME sur 10 (AL) | ≥ 10 par jour | gratuit | — | faible | **signal de difficulté, ticket à part** |
| Offres de reprise, Actify | **oui** | anonyme ou nom sans SIREN | oui, avant la vente | 186 en cours | gratuit | usage personnel | déjà branché (#585) | garder |
| Offres de reprise, Les Echos (site) | **oui** | sans nom ; nom par le BODACC (1 essai réussi) | au plus 59 sur 65 absentes d'Actify | 65 en cours | gratuit | CGU non lues | moyen | **ajouter** |
| Offres de reprise, sites des cabinets (Ajilink, AJ Associés, CBF, Gemweb, AJRS, Abitbol & Rousselet) | **oui** | nom le plus souvent, sans SIREN | non mesuré contre Actify et Les Echos | ~430 fiches, archives comprises | gratuit | Gemweb : reproduction interdite | moyen ; Gemweb, un gabarit pour 7 cabinets | **ajouter**, après accord sur l'usage |
| La Gazette France, offres de reprise | oui | non | recouvrement avec Actify et Les Echos non mesuré | non mesuré | gratuit | recherche interdite aux robots | fort | ne pas relever |
| Transentreprise (actuelle) | oui | non | oui, PME saines | 6 950 offres | gratuit | usage personnel | déjà branché | garder (décidé le 2026-12-02) |
| CRA, Michel Simond, Fusacq, Bourse de la Transmission | oui | non | oui, PME saines | élevé | gratuit à 1 195 € HT/an | usage pro interdit ou accord | fort | jamais en relevé ; plus tard au cas par cas |
| Mayday | oui | souvent le nom | recouvrement avec Actify, Les Echos et les cabinets non mesuré | non mesuré | dès 600 € HT/an | extraction interdite | moyen | plus tard |
| Infolegale, Société.com, Pappers, Corporama, Altares, Ellisphere, CFNEWS | non | SIREN | aucun signal de vente | — | 240 € à 1 980 €/an et plus | usage interne | — | jamais |

## Propositions

1. **Sources relevées par #630.**
   - Garder Transentreprise : PME saines à vendre, anonymes.
   - Arrêter les ventes de fonds et les dissolutions du JAL et du Greffe : hors cible, et déjà au
     BODACC pour les dissolutions.
   - N'ajouter aucune autre rubrique d'annonces légales : aucune ne publie une mise en vente.
   - Si les ventes de fonds sont gardées malgré tout : lelegaliste.fr sur sa seule première page,
     comme le veut son `robots.txt`.
   - **Rassembler les offres de reprise** : garder Actify ; ajouter le site de reprise des Echos,
     puis les sites des cabinets (Ajilink et AJ Associés par leur JSON, le gabarit Gemweb, CBF,
     AJRS, Abitbol & Rousselet) ; une offre vue à plusieurs endroits ne compte qu'une fois. Le nom
     et le SIREN se retrouvent par l'ouverture de procédure au BODACC. Ce rassemblement dépasse
     #630 : un ticket à part, qui mesure d'abord le taux de rapprochement.
2. **Sources payantes.** Jamais pour les bases de données légales : elles revendent ce que Cimeo
   lit déjà gratuitement. Plus tard pour Mayday et Fusacq : à réexaminer si Cimeo montre un jour
   des mises en vente à des tiers, avec un accord commercial. Rien maintenant.
3. **Bonus « annonce » du score vendeur (+45).** Le retirer. Il repose sur des ventes de fonds
   faites, hors cible et après la vente. METIER.md le réservait à une « annonce de mise en vente au
   greffe ou dans un journal d'annonces légales », et aucun des deux sites n'en publie.
   - Variante : un bonus pour une offre de reprise en cours (date limite non passée, toutes
     sources rassemblées), borné à 180 jours. Il ne toucherait que des entreprises en procédure,
     déjà marquées « fragiles ».
   - `METIER.md` et l'ADR-016 suivent la décision (#630).
4. **Continuation malgré les pertes.** Signal de difficulté absent du BODACC, plus fréquent chez
   les PME que les autres annonces. Proposer un ticket à part au lot des difficultés ; #630 ne le
   relève pas.

## Décision

Décidé le 2026-12-06 par l'utilisateur : les propositions telles quelles, après le relevé des
offres de reprise du même jour. Elle remplace le point 4 de la décision de
`etude-sources-cessions.md` pour le Greffe, le JAL et les ventes de fonds.
1. **Sources relevées par #630** : garder Transentreprise et Actify ; arrêter les ventes de fonds
   et les dissolutions amiables du JAL et du Greffe (R74 : hors cible, et les dissolutions sont au
   BODACC) ; n'ajouter aucune autre rubrique d'annonces légales.
2. **Offres de reprise** : les rassembler toutes, dans un ticket à part hors de #630 : le site de
   reprise des Echos d'abord, puis les sites des cabinets, une offre comptée une fois. Il mesure
   d'abord le taux de rapprochement du nom par le BODACC. Usage personnel de l'utilisateur, comme
   Actify ; la question revient si les offres sont montrées à des tiers.
3. **Sources payantes** : rien maintenant ; jamais les bases de données légales ; Mayday et Fusacq
   réexaminés si Cimeo montre un jour des mises en vente à des tiers.
4. **Bonus « annonce » du score vendeur (+45)** : retiré par #630, avec `METIER.md` et l'ADR-016. Un
   bonus pour une offre de reprise en cours, borné à 180 jours, se rediscute une fois les offres
   rassemblées (point 2). Le palier « autre annonce » (+25, `ScoreVendeur::BONUS_ANNONCE_AUTRE`) est
   gardé : une annonce Transentreprise est une PME saine à vendre, cœur de la cible.
5. **Continuation malgré les pertes** : un ticket à part au lot des difficultés ; #630 ne la relève
   pas.
