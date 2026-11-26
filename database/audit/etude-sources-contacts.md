# Étude des sources de coordonnées des dirigeants et des mandataires (#472)

Écrite le 2026-11-26. Elle compare les sources possibles des coordonnées de la personne à
contacter, d'après `METIER.md` (§ Cible et § Vendeur, Définition) : le dirigeant pour un vendeur,
le mandataire que nomme le jugement (administrateur, mandataire, liquidateur) pour une cible. Elle
prépare le choix de #473 et ne décide rien.

Mesure de départ, #470 : `database/audit/mesures-sources-prod.txt` (prod, lue le 2026-11-25 10:20
UTC), MS3 : 4 348 lignes de `contacts_judiciaires`, 564 noms distincts (101 administrateurs, 371
mandataires, 317 liquidateurs, 57 commissaires à l'exécution du plan ; un nom peut tenir plusieurs
rôles), et 2 598 cibles qui en ont un sur 35 592 (MS1). Borne basse tant que #490 n'est pas fait.
La base garde le nom et la désignation du mandataire, jamais un téléphone ni un e-mail ; elle ne
garde aucune coordonnée de dirigeant (`company_officers`).

Essais de ce ticket : `database/audit/essais-sources-contacts.txt`, produit par
`database/audit/essais-sources-contacts.php` sur les 100 premières cibles et les 100 premiers
vendeurs de l'échantillon de #470 (EC1 à EC3), lu sur la base de dev le 2026-11-26. Seules 3 de ces
cibles ont un contact en cours dans la dev (9 en sont absentes, 88 n'en ont pas) : le BODACC et le
CNAJMJ sont donc aussi mesurés sur les 1 101 noms distincts du contact en cours des 5 967
entreprises de la dev qui en ont un (EC4, EC5) ; la dev en compte plus que la prod (MS3, borne
basse). Le contact en cours est celui de la dernière annonce qui en nomme un (ADR-012), lue par la
ligne au plus grand `id` (`Company::contactsJudiciaires()`). Seules les sources gratuites ont été essayées : aucun compte
d'essai payant n'a été ouvert (décision de l'utilisateur du 2026-11-25, faute de budget ; leurs
essais passent par #524). La couverture des sources payantes est donc « annoncée », jamais
mesurée.

| Source | Accès | Dirigeant | Mandataire | Couverture | Fraîcheur | Coût | Conditions d'usage | Limites |
|---|---|---|---|---|---|---|---|---|
| Annuaire du CNAJMJ | gratuit | - | téléphone, e-mail, site et adresse de l'étude et de ses implantations (professionnels) | 632 professionnels, la profession entière ; 926 des 1 101 mandataires de la dev reconnus, 919 avec téléphone, 924 avec e-mail (EC5) ; 3 cibles sur 100 de l'échantillon (EC3) | date par fiche, plan du site du 2026-11-25 | gratuit | copie, reproduction et usage commercial interdits sans accord écrit ; usage privé seulement | aucune publiée ; pas d'API |
| BODACC (désignation) | gratuit | - | nom, étude et adresse postale, en texte libre ; jamais de téléphone ni d'e-mail | adresse pour 994 des 1 101 mandataires de la dev, téléphone 0, e-mail 1 (EC4) | quotidienne (5 parutions par semaine) | gratuit | Licence Ouverte 2.0 | 5 000 000 d'appels par jour |
| API Recherche d'entreprises | gratuit | nom, prénoms, mois de naissance, qualité ; adresse du siège ; aucun téléphone ni e-mail | - | dirigeant personne physique 87 vendeurs sur 100, adresse du siège 100, téléphone et e-mail 0 ; opposition à la diffusion commerciale 65 (EC1) | quotidienne | gratuit | Licence Ouverte 2.0 ; respecter l'opposition à la diffusion commerciale | 7 par seconde par IP |
| OpenStreetMap | gratuit | - | aucune étude de procédures collectives | 9 objets sans rapport | contributive | gratuit | ODbL | non vérifiées |
| Pages Jaunes | gratuit | téléphone de l'entreprise (supposé) | téléphone de l'étude (supposé) | non mesurée : fiches interdites aux robots | non trouvée | gratuit | conditions refusées à la lecture (403) | `robots.txt` interdit les fiches |
| Google Places | payant | téléphone et site de l'établissement | téléphone et site de l'étude | non mesurée | non trouvée | 1 000 appels gratuits par mois, puis 20 $ les 1 000 | seules la latitude et la longitude se gardent, 30 jours | plafonds par offre |
| Pappers | payant | téléphone, e-mail et site de l'entreprise (connecté, exports sur devis) | - | non essayée (0 jeton) | non trouvée | 100 crédits offerts ; 30 € par mois pour 500 (#471) | usage propre, rediffusion sur accord écrit | non trouvées |
| Societeinfo | payant | e-mail nominatif, LinkedIn, fonction ; standard de l'entreprise | - | annoncée : 10 millions d'entreprises et leurs contacts e-mail | quotidienne (données légales), date par contact | 25 crédits gratuits par mois ; 59 à 449 € HT par mois ; 1 crédit par contact | e-mails déduits par algorithme ; licence non trouvée | 429, sans chiffre |
| Société.com (API) | payant | téléphone, e-mail et site de l'établissement | nom, adresse et type de l'administrateur, sans téléphone | non essayée | non trouvée | 200 à 500 crédits offerts ; 99 € les 5 000 ; Contact 0,5 crédit | usage personnel, extraction et stockage interdits | 60 par minute |
| Dropcontact | payant | e-mail nominatif vérifié, LinkedIn (entrée : nom et entreprise) | - | annoncée : 99 % de validité | vérification en temps réel | 50 crédits gratuits ; dès 79 € par mois pour 500 ; payé au succès | revente interdite ; art. 12.1 à faire préciser | lots de 250 |
| Kaspr | payant | téléphone et e-mail (entrée : URL LinkedIn) | - | annoncée : 200 millions de profils | temps réel (annoncée) | 5 téléphones par mois gratuits, sans API ; 45 à 99 € par utilisateur et par mois | usage interne seulement ; sanctionnée par la CNIL | non trouvées |
| Lusha | payant | téléphone et e-mail nominatifs (entrée : nom et domaine) | - | annoncée : 515 millions de contacts | hebdomadaire | 40 crédits gratuits par mois ; dès 49,90 $ par mois ; téléphone 5 crédits | aucune communication à un tiers ; effacement à la fin | 25 par seconde |
| Kompass | payant | e-mails de dirigeants (extrait) | - | annoncée : 2,5 millions d'e-mails de dirigeants (extrait) | non trouvée | sur devis | non lues (403) | non trouvées |
| Corporama | payant | coordonnées « en un clic » | - | annoncée : 13 millions de sociétés | continue (annoncée) | sur devis ; essai de 7 jours | non trouvées | non trouvées |

Légende : « - » la source ne rend pas cette donnée ; « annoncée » chiffre du fournisseur, non
mesuré ; EC<n> ligne de `essais-sources-contacts.txt`, sur 100 SIREN par population (EC1 à EC3)
ou sur les 1 101 noms de mandataires de la dev (EC4, EC5) ;
« professionnel » : coordonnée de l'étude ou de l'entreprise, « nominatif » : propre à la personne.

## Sources, une par une

Sauf mention contraire, chaque page a été lue le 2026-11-26. Pappers et Kompass refusent la
lecture automatique de leurs pages (HTTP 403) : ce qui vient d'eux est tiré des extraits que le
moteur de recherche montre de leurs pages ou de sites tiers, écrit « extrait vu le 2026-11-26 »,
et reste à confirmer à la main avant un abonnement.

### Annuaire du CNAJMJ — gratuit

- **Coordonnées.** Chaque fiche de professionnel donne, sous « Informations de contact »,
  l'adresse, l'e-mail, le site et le téléphone de son étude, puis ceux de chaque implantation
  (ville, e-mail, téléphone) ; parfois un profil LinkedIn. Ce sont des coordonnées de l'étude : un
  stagiaire porte celles de son étude, et une implantation sans coordonnée s'affiche `mailto:-`,
  `tel:-` — https://www.cnajmj.fr/ajmj/laure-sanchez-sepval-mandataire-judiciaire/,
  https://www.cnajmj.fr/ajmj/vincent-pierre-freudenreich-stagiaire-administrateur-judiciaire/
  (lu le 2026-11-26).
- **Couverture.** La page de l'annuaire porte d'un coup 632 fiches, découpées en pages de 25 dans
  le navigateur seulement — https://www.cnajmj.fr/annuaire/ (lu le 2026-11-26) ; le plan du site
  compte 634 professionnels et 290 études — https://www.cnajmj.fr/ajmj-sitemap.xml,
  https://www.cnajmj.fr/etude-sitemap.xml (lu le 2026-11-26). La profession comptait 175
  administrateurs et 335 mandataires au 2026-01-01 d'après l'extrait du bilan démographique du
  ministère (extrait vu le 2026-11-26,
  https://www.justice.gouv.fr/sites/default/files/2026-04/bilan_demographique_ajmj_2026.pdf) :
  l'annuaire couvre donc la profession entière, stagiaires compris. Mesure : un contact est
  reconnu quand le nom entier d'un professionnel figure dans son nom ou sa désignation BODACC
  (804), sinon le nom de son étude (122) ; 926 des 1 101 noms de la dev, dont 919 avec un
  téléphone et 924 avec un e-mail sur la fiche (EC5). Contrôle à la main sur 25 contacts de la dev
  tirés au hasard : 25 reconnus, tous à la bonne étude. Les 175 non reconnus sont supposés des
  noms mal écrits ou des professionnels sortis de la liste (non vérifié).
- **Fraîcheur.** Plan du site modifié le 2026-11-25 ; chaque fiche porte sa date de modification,
  de 2022 à 2026 — https://www.cnajmj.fr/sitemap_index.xml (lu le 2026-11-26). Aucune fréquence de
  mise à jour annoncée.
- **Accès.** Pas d'API : la recherche par nom filtre la page déjà chargée ; les filtres (étude,
  département, profession) passent par `POST /wp-admin/admin-ajax.php`, `action=filters_annuaire`,
  qui rend du HTML ; l'API WordPress répond 401 — script du thème et
  https://www.cnajmj.fr/wp-json/wp/v2/ajmj (lu le 2026-11-26). `robots.txt` n'interdit rien —
  https://www.cnajmj.fr/robots.txt (lu le 2026-11-26).
- **Conditions d'usage.** Les données et la base appartiennent au CNAJMJ ; « toute copie,
  reproduction, représentation, adaptation, diffusion, intégrale ou partielle » est illicite sans
  « accord préalable exprès et écrit du directeur de la publication » ; l'usage n'est permis qu'à
  titre personnel et privé, et un usage « à des fins d'exploitation commerciale » expose à des
  poursuites (§ 5) ; l'utilisateur « doit s'abstenir de toute collecte ou utilisation détournée
  concernant les données nominatives » (§ 4) — https://www.cnajmj.fr/mentions-legales/ (lu le
  2026-11-26). L'essai n'a donc gardé, par fiche, que la présence d'un téléphone et d'un e-mail.
- **Limites.** Aucune publiée ; l'essai espace ses lectures d'une seconde.

### BODACC, désignation du mandataire — gratuit

- **Coordonnées.** Le mandataire n'a pas de champ à lui : il figure en texte libre dans
  `jugement.complementJugement`, forme et nom de l'étude, « Maître » suivi du nom, adresse
  postale, rédigé à la manière de chaque greffe — API
  https://bodacc-datadila.opendatasoft.com/api/explore/v2.1/catalog/datasets/annonces-commerciales/records
  (lu le 2026-11-26). Cimeo en garde le nom et la phrase entière (`contacts_judiciaires.nom`,
  `designation`, ADR-012). Sur les annonces de procédure collective qui citent un liquidateur
  (2 085 883), 15 portent le mot « téléphone », toutes anciennes, et aucune le mot « courriel »
  (recherches `search(jugement, …)` sur l'API, lues le 2026-11-26). Mesure : sur les 1 101 noms
  distincts du contact en cours de la dev, 994 ont une adresse (un code postal) dans leur
  désignation, aucun un téléphone, un seul une adresse e-mail (EC4).
- **Fraîcheur.** Cinq parutions par semaine ; annonces du jour présentes —
  https://www.data.gouv.fr/datasets/bodacc (lu le 2026-11-26). Cimeo lit le BODACC chaque jour
  (ADR-012).
- **Conditions d'usage.** Licence Ouverte 2.0 —
  https://www.data.gouv.fr/dataservices/672cf66ea47b8d4c15d13d5b (lu le 2026-11-26) ;
  avertissement de la DILA sur les données personnelles qu'elles contiennent —
  https://echanges.dila.gouv.fr/OPENDATA/AVERTISSEMENT-Donnees_a_caractere_personnel.pdf (lu le
  2026-11-26).
- **Limites.** En-tête `X-RateLimit-Limit: 5000000`, remis à zéro à 00:00 UTC (lu le 2026-11-26).

### API Recherche d'entreprises (Annuaire des entreprises) — gratuit

- **Coordonnées.** Aucune : pour un dirigeant personne physique, `nom`, `prenoms`,
  `annee_de_naissance`, `date_de_naissance` (mois et année), `qualite`, `nationalite` ; pour le
  siège, l'adresse et les coordonnées GPS ; ni téléphone, ni e-mail, ni site dans la
  spécification — https://recherche-entreprises.api.gouv.fr/openapi.json (lu le 2026-11-26). Chaque
  réponse porte `opposition_diffusion_commerciale` et `statut_diffusion`, que l'essai compte.
  Mesure, sur les réponses gardées par #471 : 87 vendeurs sur 100 ont un dirigeant personne
  physique, 100 une adresse de siège, aucun un téléphone ni un e-mail ; 6 sont non diffusibles ;
  65 portent `opposition_diffusion_commerciale` à `true` (EC1), 47 sociétés et 18 entrepreneurs
  individuels (décompte par `nature_juridique` sur les mêmes réponses, hors sortie). Ce drapeau est
  l'« opposition à la réutilisation des données de l'unité légale à des fins de prospection
  commerciale en application du paragraphe 2 de l'article 21 du règlement européen 2016/679 RGPD
  (article R.123-320 du Code de commerce) », source RNE —
  https://recherche-entreprises.api.gouv.fr/openapi.json (lu le 2026-11-26).
- **Fraîcheur.** Sirene et RNE mis à jour chaque jour —
  https://annuaire-entreprises.data.gouv.fr/donnees/sources (lu le 2026-11-26).
- **Conditions d'usage.** Données en Licence Ouverte 2.0 —
  https://www.data.gouv.fr/datasets/donnees-des-entreprises-utilisees-dans-lannuaire-des-entreprises
  (lu le 2026-11-26).
- **Limites.** 7 requêtes par seconde par adresse IP, 30 par seconde par ASN, 429 avec
  `Retry-After` — https://recherche-entreprises.api.gouv.fr/docs/ (lu le 2026-11-26). Cimeo y
  passe par la porte des appels externes (`config/appels_externes.php`).

### Liste nationale des administrateurs et mandataires judiciaires — gratuit

- Aucun jeu de données ouvert trouvé : la recherche de data.gouv.fr ne rend, pour « mandataires
  judiciaires » ou « administrateurs judiciaires », que le BODACC et des jeux sans rapport —
  https://www.data.gouv.fr/api/2/datasets/search/?q=mandataires%20judiciaires (lu le 2026-11-26) ;
  l'annuaire du ministère n'a ni administrateur ni mandataire — https://www.justice.gouv.fr/annuaire
  (lu le 2026-11-26) ; les cours d'appel renvoient au site du CNAJMJ —
  https://www.cours-appel.justice.fr/nancy/administrateurs-et-mandataires-judiciaires (lu le
  2026-11-26). Un arrêté annuel publie en PDF une liste partielle, celle des professionnels chargés
  des contrôles (signalé par la recherche, non lu) —
  https://www.justice.gouv.fr/sites/default/files/2025-12/JUSC2533538A.pdf.

### OpenStreetMap et Pages Jaunes — gratuit ; Google Places — payant au-delà de 1 000 appels par mois

- **Google Places.** Téléphone et site au niveau « Place Details Enterprise », sans e-mail —
  https://developers.google.com/maps/documentation/places/web-service/data-fields (lu le
  2026-11-26) ; 1 000 appels gratuits par mois, puis 20 $ les 1 000 —
  https://developers.google.com/maps/billing-and-pricing/pricing (lu le 2026-11-26) ; seules la
  latitude et la longitude se gardent en cache, 30 jours au plus (§ 15.3) —
  https://cloud.google.com/maps-platform/terms/maps-service-terms (lu le 2026-11-26). Aucun
  stockage durable du téléphone : inutilisable pour une base.
- **OpenStreetMap.** 9 objets en France dont le nom ou la description cite un mandataire, un
  liquidateur ou un administrateur judiciaire, aucun une étude de procédures collectives (requête
  Overpass lue le 2026-11-26) ; licence ODbL — https://www.openstreetmap.org/copyright.
- **Pages Jaunes.** Le `robots.txt` interdit `/pros/detail*` et `/annuaire/chercherlespros` —
  https://www.pagesjaunes.fr/robots.txt (lu le 2026-11-26) ; conditions refusées à la lecture
  (HTTP 403).

### Pappers — payant

- **Coordonnées.** Téléphone, e-mail et site d'une entreprise « réservé aux utilisateurs
  connectés » sur sa fiche (extrait vu le 2026-11-26, https://www.pappers.fr/entreprise/467200549) ;
  dans les exports, téléphones et e-mails « font l'objet d'un devis spécifique » (extrait vu le
  2026-11-26, https://www.pappers.fr/exports). Leur présence dans l'API n'a pas pu être vérifiée
  (documentation en 403). Ce sont des coordonnées d'entreprise, pas de dirigeant.
- **Coût.** 100 crédits gratuits pour un compte API à adresse professionnelle, fiche à 1 jeton
  (extrait vu le 2026-11-26, https://www.pappers.fr/api) ; 30 € par mois pour 500 crédits d'après
  #471 (`database/audit/etude-sources-entreprise.md`). Clé de dev sans jeton (#471).
- **Conditions d'usage.** Données venues de l'INSEE, de l'INPI et du BODACC, base légale
  l'intérêt légitime, opposition sur motifs légitimes — https://www.pappers.fr/protection-des-donnees
  (lu le 2026-11-26) ; usage propre, rediffusion sur accord écrit (#471).

### Societeinfo — payant

- **Coordonnées.** Pour chaque contact d'une entreprise : `email` (avec `email_score` et
  `email_test_date`), `linkedin_url`, `role`, `level_code` (`DIRIGEANT`…) ; pour l'entreprise, des
  e-mails typés `generic` ou `personal` et `generic_phone`, le standard ; aucun téléphone de
  personne. Recherche par SIREN (`contacts.json/<registration_number>`) ou par nom et entreprise —
  https://www.societeinfo.com/api/ (lu le 2026-11-26).
- **Couverture.** « Plus de 10 millions d'entreprises ainsi qu'à leurs contacts email »
  (annoncée) — https://www.societeinfo.com/tarifs/ (lu le 2026-11-26).
- **Fraîcheur.** Données légales rafraîchies chaque jour ; date d'extraction par contact —
  https://www.societeinfo.com/api/ (lu le 2026-11-26).
- **Coût.** 25 crédits gratuits par mois ; de 59 € HT (300 crédits) à 449 € HT (6 000) par mois ;
  1 crédit par contact — https://www.societeinfo.com/tarifs/ (lu le 2026-11-26).
- **Conditions d'usage.** E-mails « déduits par un algorithme », donc une « estimation » ;
  sources publiques, open data, moteurs de recherche, « pas collectées directement sur LinkedIn » ;
  opposition par formulaire — https://societeinfo.com/privacy (lu le 2026-11-26). Licence de
  stockage et de rediffusion non trouvée.
- **Limites.** Erreur 429 documentée, sans chiffre.

### Société.com (API) — payant

- **Coordonnées.** Service « Contact » : `tel`, `fax`, `email`, `siteweb` de l'établissement ;
  service « Dirigeants » sans téléphone ni e-mail ; service « Procédures collectives » : nom,
  adresse et type (« Mandataire judiciaire », « Liquidateur ») de l'administrateur, sans téléphone —
  https://api.societe.com/apisite/documentations/v1/documentation-api.html (lu le 2026-11-26). Seule
  source payante qui documente le mandataire.
- **Coût.** 99 € les 5 000 crédits, sans expiration ; Contact 0,5 crédit, Dirigeants 2,
  Procédures collectives 2 ; 200 ou 500 crédits offerts selon l'endroit de la page —
  https://www.societe.com/solutions/api (lu le 2026-11-26).
- **Conditions d'usage.** « Ne pas rediffuser ou reproduire les données fournies autrement que
  pour son usage personnel » ; extraction et stockage interdits —
  https://www.societe.com/pages/cgu-cgv.html (lu le 2026-11-26).
- **Limites.** 60 requêtes par minute par défaut, 429 avec `retryafter` (documentation de l'API,
  lu le 2026-11-26).

### Dropcontact — payant

- **Coordonnées.** E-mail nominatif vérifié, civilité, LinkedIn, site, SIREN ; un téléphone
  professionnel seulement quand la personne change d'entreprise. Entrée : prénom, nom et site ou
  nom de l'entreprise ; le SIREN est une sortie — https://www.dropcontact.com/ (lu le 2026-11-26).
- **Couverture.** 99 % de validité des e-mails nominatifs (annoncée, sans chiffre pour la
  France) — https://www.dropcontact.com/ (lu le 2026-11-26).
- **Coût.** 50 crédits gratuits ; à partir de 79 € par mois pour 500 crédits ; e-mails non trouvés
  recrédités — https://www.dropcontact.com/pricing (lu le 2026-11-26).
- **Conditions d'usage.** Sous-traitant : le client « définit la base juridique » ; données
  détruites au plus tard un mois après la fin du service —
  https://www.dropcontact.com/fr/protection-des-donnees (lu le 2026-11-26). Les conditions du
  2025-08-05 interdisent d'utiliser les services pour « l'envoi d'emails non sollicités et/ou de
  prospection ou sollicitation commerciale » (art. 12.1), et toute « utilisation de l'une
  quelconque des données […] notamment aux fins de leur revente » (art. 15) ; elles ne disent rien
  du stockage par le client — https://www.dropcontact.com/fr/cgu (lu le 2026-11-26). Lues à la
  lettre, elles iraient contre l'usage même d'un enrichisseur : à faire préciser par écrit par
  Dropcontact avant tout abonnement.
- **Limites.** Lots de 250 contacts au plus (extrait vu le 2026-11-26,
  https://developer.dropcontact.io).

### Kaspr — payant

- **Coordonnées.** Téléphones, e-mails professionnels et « direct emails » ; l'API demande l'URL
  du profil LinkedIn — https://kaspr.io/developers-api (lu le 2026-11-26) : inutilisable à partir
  d'un SIREN ou d'un nom seul.
- **Couverture.** Plus de 200 millions de profils, « 500 millions de numéros et e-mails »
  (annoncée, sans chiffre pour la France) — https://www.kaspr.io/fr (lu le 2026-11-26).
- **Coût.** Gratuit : 5 téléphones et 15 e-mails par mois, sans API ; de 45 à 99 € par
  utilisateur et par mois — https://www.kaspr.io/pricing (lu le 2026-11-26).
- **Conditions d'usage.** Usage interne seulement, « excluding any resale or provision of the
  Data to third parties » (art. 14.2) — https://kaspr.io/terms (lu le 2026-11-26) ; conservation
  5 ans — https://www.kaspr.io/fr/gdpr (lu le 2026-11-26). Sanctionnée par la CNIL
  (240 000 €, § Données personnelles).

### Lusha — payant

- **Coordonnées.** E-mails et téléphones d'une personne, cherchée par `firstName`, `lastName`,
  `companyDomain` ou `linkedinUrl` — https://docs.lusha.com/apis/openapi/person-enrichment (lu le
  2026-11-26) : la seule source de téléphone de personne sans URL LinkedIn.
- **Couverture.** Plus de 515 millions de contacts ; précision annoncée de 98 % pour les e-mails
  et 86 % pour les téléphones, au niveau mondial — https://www.lusha.com/ (lu le 2026-11-26).
- **Fraîcheur.** « Contact fields refresh weekly » — https://www.lusha.com/ (lu le 2026-11-26).
- **Coût.** 40 crédits gratuits par mois ; de 49,90 $ par mois (400 crédits) à 399,90 $ ; e-mail
  1 crédit, téléphone 5 — https://www.lusha.com/pricing/,
  https://docs.lusha.com/user-guide/getting-started/how-credits-work-in-lusha (lu le 2026-11-26).
- **Conditions d'usage.** Données venues d'un programme « communautaire » (carnets d'adresses et
  en-têtes d'e-mails des membres) et de courtiers — https://www.lusha.com/legal/privacy_policy/
  (lu le 2026-11-26) ; aucune communication à un tiers sans accord écrit (§ 9.2) —
  https://www.lusha.com/api-terms (lu le 2026-11-26).
- **Limites.** 25 requêtes par seconde par point d'accès, plus des plafonds par offre (extrait vu
  le 2026-11-26, https://docs.lusha.com/apis/openapi).

### Kompass et Corporama — payant

- **Kompass.** Une API REST existe — https://fr.kompass.com/g/webservice-rs (extrait vu le
  2026-11-26) ; offre sur devis — https://fr.kompass.com/g/easybusiness-1 (extrait vu le
  2026-11-26) ; « 2,5 millions d'e-mails dirigeants » cités par des extraits non attribués avec
  certitude. Site refusé à la lecture (HTTP 403).
- **Corporama.** Plus de 13 millions de sociétés françaises, coordonnées « en un clic », API
  REST, abonnements annuels par crédits sans prix affiché, essai de 7 jours —
  https://corporama.fr/ (lu le 2026-11-26).

## Consulter sans copier

Demande de l'utilisateur du 2026-11-26 : quand une source ne permet pas de garder ou d'afficher
ses données, noter où elles se consultent et comment y aller, pour qu'une fiche de Cimeo puisse
plus tard renvoyer vers elles. Un lien ne recopie aucune donnée ; qu'il soit permis par chaque
source est supposé (aucune condition lue n'en parle). Les adresses par SIREN n'ont pas toutes pu
être rappelées le 2026-11-26 : le mode de permission de la session a refusé leur lecture
automatique ; celles-là sont écrites « non vérifiée ».

| Source | Limite | Où consulter | Comment y aller depuis Cimeo |
|---|---|---|---|
| Annuaire du CNAJMJ | copie interdite sans accord écrit, usage privé | fiche du professionnel, `https://www.cnajmj.fr/ajmj/<prénom>-<nom>-<profession>/` (lue le 2026-11-26) ; liste de tous les professionnels, `https://www.cnajmj.fr/annuaire/` | nom du contact en cours (`contacts_judiciaires.nom`) reconnu dans la page de l'annuaire, comme le fait l'essai ; garder l'adresse de la fiche, sans son contenu ; à défaut, lien vers l'annuaire et recherche par nom dans la page |
| Société.com | extraction et stockage interdits | fiche de l'entreprise, recherche par SIREN `https://www.societe.com/cgi-bin/search?champs=<siren>` (non vérifiée) | SIREN de l'entreprise |
| Pappers | coordonnées réservées aux utilisateurs connectés, rediffusion sur accord | fiche de l'entreprise, `https://www.pappers.fr/entreprise/<siren>` (forme vue dans une adresse lue par la recherche, non vérifiée) | SIREN ; téléphone et e-mail visibles une fois connecté |
| Annuaire des entreprises | libre (Licence Ouverte) ; à respecter : l'opposition à la prospection | fiche de l'entreprise, `https://annuaire-entreprises.data.gouv.fr/entreprise/<siren>` (non vérifiée) | SIREN ; données aussi gardables, rien n'impose le lien |
| BODACC | libre (Licence Ouverte) | annonce d'origine sur `https://www.bodacc.fr/`, retrouvée par le numéro d'annonce (non vérifiée) | `contacts_judiciaires.bodacc_announcement_id` mène à l'annonce gardée par Cimeo ; données gardables, le lien sert de preuve |
| Google Places | téléphone ni gardé ni montré hors Google | fiche du lieu, URL de recherche Google Maps (`https://www.google.com/maps/search/?api=1&query=<texte>`, forme documentée par Google, non vérifiée) | nom de l'étude et ville tirés de la désignation BODACC, ou raison sociale et commune du siège |
| Pages Jaunes | fiches interdites aux robots | recherche sur `https://www.pagesjaunes.fr/` | à la main : nom et ville |
| Societeinfo, Dropcontact, Kaspr, Lusha | données nominatives, sous compte ; communication à des tiers interdite (Lusha), effacement en fin d'abonnement (Lusha) | application web ou extension du service, sous le compte de l'utilisateur | aucune adresse publique par SIREN : l'utilisateur cherche lui-même le dirigeant dans le service |

Un lien vers une coordonnée nominative ne dispense pas des règles du § Données personnelles dès
qu'un contact est pris : information au premier contact, opposition, durée de conservation.

## Données personnelles

Le nom, la fonction et les coordonnées professionnelles d'un dirigeant ou d'un mandataire sont des
données personnelles, même publiées ; le RGPD ne s'applique pas aux noms, formes juridiques et
coordonnées des sociétés — recommandations de la CNIL aux réutilisateurs de données publiées sur
internet, juin 2024, p. 32 et 43,
https://cnil.fr/sites/cnil/files/2024-06/recommandations_reutilisateurs_donnees_publiees_sur_internet.pdf
(lu le 2026-11-26). Une adresse générique de société (`contact@`) échappe aux règles de la
prospection ; une adresse nominative (`prenom.nom@`) y reste soumise —
https://www.cnil.fr/fr/la-prospection-commerciale-par-courrier-electronique (lu le 2026-11-26).
Les coordonnées de l'annuaire du CNAJMJ sont celles des études (supposé, vu sur deux fiches :
l'essai ne mesure que la présence d'un e-mail, pas s'il est générique), celles de l'Annuaire des
entreprises et de Société.com celles des établissements ; les e-mails de Societeinfo, Dropcontact
et Lusha, les « direct emails » de Kaspr et les téléphones de Lusha et Kaspr sont nominatifs.

- **Base légale de la prospection entre professionnels.** L'intérêt légitime, sans consentement
  préalable, par e-mail comme par téléphone, « lorsque l'objet de la sollicitation est en rapport
  avec la profession de la personne démarchée » —
  https://www.cnil.fr/fr/la-prospection-commerciale-par-courrier-electronique,
  https://cnil.fr/fr/prospection-commerciale-par-telephone-hors-automate-dappel-quelles-sont-les-regles
  (lu le 2026-11-26). Proposer un repreneur au dirigeant d'une entreprise ou au mandataire d'une
  procédure entre dans leur fonction (supposé : aucune page de la CNIL ne traite ce cas). Le
  consentement préalable au démarchage téléphonique, en vigueur depuis le 2026-08-11 (loi
  n° 2025-594, fin de Bloctel), ne vise que les consommateurs —
  https://entreprendre.service-public.gouv.fr/actualites/A19003 (lu le 2026-11-26). Reste incertain
  le cas d'un entrepreneur individuel démarché hors de son activité.
- **Information des personnes.** Les données ne venant pas d'elles, chaque personne est informée
  au plus tard au premier contact, et dans le mois, de la source des données, y compris des sites
  publics d'où elles viennent (RGPD, art. 14) —
  https://www.cnil.fr/fr/reglement-europeen-protection-donnees/chapitre3,
  https://www.cnil.fr/fr/conformite-rgpd-information-des-personnes-et-transparence (lu le
  2026-11-26) ; l'information se donne en principe individuellement — recommandations de 2024,
  p. 48-49 (lu le 2026-11-26).
- **Droit d'opposition.** À tout moment, par un moyen simple, signalé à chaque message ; une
  opposition arrête le traitement à cette fin (RGPD, art. 21) —
  https://www.cnil.fr/fr/reglement-europeen-protection-donnees/chapitre3 (lu le 2026-11-26).
  Collecter les données d'une personne qui s'est opposée sur le site source est un traitement
  « déloyal » — recommandations de 2024, p. 46-48 (lu le 2026-11-26). Le drapeau
  `opposition_diffusion_commerciale` du RNE, que rend l'Annuaire des entreprises, est une
  opposition déjà exprimée au titre de l'article 21 : 65 vendeurs sur 100 de l'échantillon la
  portent (EC1). Pour les 18 entrepreneurs individuels, la personne et l'entreprise ne font
  qu'un : ils ne se prospectent pas, quelle que soit la source de leurs coordonnées (supposé pour
  les sources payantes : leurs conditions n'en disent rien). Pour les 47 sociétés, la définition
  vise les données « de l'unité légale » : qu'elle couvre aussi son dirigeant est supposé, aucune
  page lue ne le dit.
- **Durée de conservation.** Trois ans à compter de la collecte ou du dernier contact venu du
  prospect, puis suppression ou archivage — référentiel « gestion des activités commerciales »,
  délibération 2021-131, p. 10,
  https://www.cnil.fr/sites/cnil/files/atoms/files/referentiel_traitements-donnees-caractere-personnel_gestion-activites-commerciales.pdf
  (lu le 2026-11-26).
- **Données publiques et extraction.** Publiques ne veut pas dire libres de réutilisation ; des
  conditions d'utilisation qui interdisent la collecte la rendent non autorisée —
  https://cnil.fr/fr/la-reutilisation-des-donnees-publiquement-accessibles-en-ligne-des-fins-de-demarchage-commercial
  (lu le 2026-11-26). C'est le cas de l'annuaire du CNAJMJ (§ 5 de ses mentions légales). Deviner
  une adresse e-mail à partir de celles des collègues demande le consentement — recommandations de
  2024, cas d'usage n° 1, p. 33-35 (lu le 2026-11-26) ; Societeinfo dit déduire ses e-mails par un
  algorithme.
- **Données achetées.** L'acheteur vérifie l'origine et la base légale de la base, et reste
  responsable de son propre traitement —
  https://cnil.fr/fr/reutilisation-de-bases-de-donnees-les-verifications-necessaires-pour-respecter-la-loi
  (lu le 2026-11-26). La CNIL a sanctionné Kaspr de 240 000 € (SAN-2024-020 du 2024-12-05) pour des
  coordonnées tirées de LinkedIn malgré leur visibilité restreinte, une conservation de cinq ans
  renouvelée, une information tardive et une réponse d'accès réduite à « sources publiquement
  accessibles » —
  https://www.cnil.fr/fr/aspiration-de-donnees-sanction-de-240-000-euros-lencontre-de-la-societe-kaspr
  (lu le 2026-11-26) ; et Solocal Marketing Services de 900 000 € (SAN-2025-001), l'acheteur de
  données de courtiers étant responsable de la preuve du consentement (prospection de
  particuliers) — https://cnil.fr/fr/sanction-de-900-000-euros-societe-solocal-marketing-services
  (lu le 2026-11-26).
- **Registre et analyse d'impact.** Un fichier de prospects s'inscrit au registre des
  traitements — https://www.cnil.fr/fr/RGPD-le-registre-des-activites-de-traitement (lu le
  2026-11-26). L'analyse d'impact est obligatoire pour un « profilage faisant appel à des données
  provenant de sources externes » —
  https://www.cnil.fr/sites/default/files/atoms/files/liste-traitements-avec-aipd-requise-v2.pdf (lu
  le 2026-11-26) ; une base qui croise BODACC, registres et enrichisseurs et note les entreprises y
  entre probablement (supposé).

Hors de ce ticket : le registre, les mentions d'information et l'analyse d'impact relèvent de
« Plus tard, en tickets » (`audit-base.md`, § Synthèse pour B1).

## Recommandation

Sans décision : le choix des sources est écrit par #473.

1. **Mandataires : le BODACC suffit pour l'adresse, le CNAJMJ pour le téléphone et l'e-mail, sur
   accord écrit.** Le BODACC, déjà lu chaque jour, donne le nom et le plus souvent l'adresse de
   l'étude (994 noms sur 1 101, EC4), jamais un téléphone ni un e-mail ; l'annuaire du CNAJMJ
   couvre toute la profession et donne les coordonnées de l'étude (919 téléphones et 924 e-mails
   sur 1 101 noms, EC5), mais ses mentions légales interdisent toute reproduction sans accord
   écrit. Demander cet accord au CNAJMJ ne coûte rien ; sans lui,
   l'écran peut seulement renvoyer à la fiche du site, sans rien garder. Ce sont des coordonnées
   d'étude (supposé, vu sur deux fiches), hors des règles de prospection quand l'adresse est
   générique.
2. **Dirigeants : aucune source gratuite ne donne de coordonnées.** L'Annuaire des entreprises
   donne le nom, la fonction et l'adresse du siège (EC1), et l'opposition à la prospection
   inscrite au RNE, que portent 65 vendeurs sur 100 : elle réduit la population à contacter de 18
   (les entrepreneurs individuels) à 65 sur 100 (si elle couvre aussi le dirigeant d'une société,
   à faire préciser), et se lit gratuitement avant tout achat de coordonnées. Sans source payante, reste le
   courrier au siège, dont l'adresse est donnée pour les 100 vendeurs.
3. **Payant : à essayer avant de choisir, dans cet ordre.** Societeinfo (seul à rendre, à partir
   d'un SIREN, l'e-mail nominatif et le LinkedIn du dirigeant ; 25 crédits gratuits par mois),
   Société.com (standard et e-mail de l'établissement, mandataire des procédures ; 200 à 500
   crédits offerts), Dropcontact (e-mail nominatif à partir d'un nom et d'une entreprise ; 50
   crédits, payés au succès), Lusha (seul téléphone nominatif sans LinkedIn ; 40 crédits par mois).
   Kaspr est à écarter : son API exige l'URL LinkedIn, et la CNIL l'a sanctionné. Liste reportée
   dans #524.
4. **Conditions d'usage, pour un usage interne.** Décision de l'utilisateur du 2026-11-26 : les
   coordonnées restent internes, aucune n'est montrée à des tiers. L'interdiction de rediffusion
   de Pappers et de Lusha ne gêne donc pas ; restent l'effacement des données de Lusha à la fin
   de l'abonnement, l'article 12.1 de Dropcontact à faire préciser, et deux interdictions que
   l'usage interne ne lève pas : Société.com interdit l'extraction et le stockage, le CNAJMJ toute
   copie sans accord écrit et tout usage autre que privé. Toute prospection à partir de ces
   coordonnées demande l'information des personnes au premier contact, l'opposition à chaque
   message, trois ans de conservation au plus, le registre et probablement l'analyse d'impact
   (§ Données personnelles).
