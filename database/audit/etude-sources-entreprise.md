# Étude des sources des données d'entreprise (#471)

Écrite le 2026-11-25. Elle compare les sources possibles du compte de résultat et du bilan, des
comptes déposés en PDF, de la structure juridique, des dirigeants, des effectifs et des signaux de
risque, gratuites et payantes. Elle prépare le choix de #473 et ne décide rien.

Mesures de départ, #470 :
- `database/audit/mesures-sources-prod.txt` (prod, lue le 2026-11-25 10:20 UTC, fichier SIRENE du
  2026-11-01) : sur 35 592 cibles, 8 859 ont des comptes en base et 1 481 un dernier exercice de
  moins de 24 mois (MS1) ; sur 382 226 vendeurs, 36 203 ont des comptes et 9 730 un dernier exercice
  de moins de 24 mois (MS2).
- `database/audit/mesure-comptes-inpi.txt` (INPI, échantillon de 400 cibles et 400 vendeurs) :
  45 cibles et 98 vendeurs ont un bilan clos dans les 24 mois, 75 et 116 dans les 36 mois ; parmi
  eux, 32 cibles et 30 vendeurs ont au moins un bilan non public (MI1, MI2).

Essais de ce ticket : `database/audit/essais-sources-entreprise.txt`, produit par
`database/audit/essais-sources-entreprise.php` sur les 100 premières cibles et les 100 premiers
vendeurs de l'échantillon de #470. Seules les sources gratuites ont été essayées : aucun compte
d'essai payant n'a été ouvert (décision de l'utilisateur du 2026-11-25, faute de budget) ; la clé
Pappers de dev est valide mais n'a plus de jeton (ligne `# Pappers` de la sortie). La couverture des
sources payantes est donc « annoncée », jamais mesurée.

| Source | Accès | Compte de résultat | Bilan | Structure juridique | Dirigeants | Effectifs | Risques | Couverture | Coût | Conditions d'usage | Limites |
|---|---|---|---|---|---|---|---|---|---|---|---|
| API du RNE (INPI) | gratuit | postes de la liasse (comptes saisis, refusés en 403 au niveau d'accès actuel) ; PDF | postes de la liasse ; PDF | forme, capital ; bénéficiaires effectifs sur demande justifiée, sans API | identité, rôle, mois et année de naissance, historique | non (indicateur « salarié en France ») | non | dirigeant daté 93 cibles et 90 vendeurs sur 100, capital 93 et 76 (ES1, ES2) ; bilan dans les 24 mois 45 et 98 sur 400 (MI1, MI2) | gratuit | licence RNE, réutilisation commerciale permise, sans prospection | 10 000 appels par jour ; coupure en 401 vers 250 appels (#470, ce ticket) |
| Stock des comptes annuels (INPI) | gratuit | comme l'API, en masse | comme l'API | - | - | - | - | annoncée : comptes non confidentiels déposés depuis 2017 | gratuit, licence à demander | licence RNE | non vérifiées |
| API Recherche d'entreprises | gratuit | CA et résultat net, dernière année | - | forme juridique | identité, qualité, mois de naissance, sans mandat | tranche et année | - | CA récent 15 et 15, dirigeant daté 92 et 87, effectif 63 et 36 sur 100 (ES3, ES4) | gratuit | Licence Ouverte 2.0 | 7 appels par seconde |
| Open data DataInfogreffe | gratuit | plus publié | plus publié | - | - | - | statistiques seulement | jeux de chiffres clés retirés (404) | gratuit | Licence Ouverte | - |
| BODACC | gratuit | - | - | - | - | - | procédures collectives, dépôts des comptes (date de clôture, confidentialité), ventes et cessions, changements de dirigeant | procédure 100 cibles et 1 vendeur, dépôt récent 38 et 49, dépôt en retard 62 et 26, cession comme cédant 9 et 8 (toutes annonces de vente, achats et locations-gérances compris, 25 et 15), deux changements de dirigeant ou plus en 36 mois 6 et 7 sur 100 (ES5, ES6) | gratuit | Licence Ouverte | 100 lignes par page, 10 000 par recherche |
| Répertoire SIRENE (INSEE) | gratuit | - | - | forme juridique | - | tranche au 2024-12-31 | - | effectif 59 cibles et 32 vendeurs sur 100 ; 84 et 82 présents dans `sirene_entreprises` de dev (ES9, ES10) | gratuit | Licence Ouverte 2.0 | 30 appels par minute (API) ; stock mensuel |
| Ratios financiers BCE / INPI | gratuit | CA, marge, EBE, EBIT, résultat net, ratios | ratios seulement | - | - | - | délais clients et fournisseurs (ratios) | trouvés 45 et 26, compte récent 12 et 15 sur 100 (ES7, ES8) | gratuit | Licence Ouverte 2.0 | non publiées |
| Données financières détaillées (Signaux Faibles) | gratuit | liasse complète | liasse complète | - | - | - | - | annoncée : comptes publics de l'INPI ; non essayée | gratuit | Licence Ouverte 2.0 | fichier de 2,6 Go |
| API Entreprise | gratuit | réservée aux administrations | réservée | réservée | réservée | réservée | réservée | inaccessible à Cimeo | - | administrations seulement | 15 par minute |
| Pappers | payant | finances par année, comptes en JSON | comptes | bénéficiaires effectifs (accès réservé) | dates de poste, date de naissance | oui | procédures, score AFDCC | non essayée (0 jeton) | fiche 1 jeton, score +30 ; 30 € par mois pour 500 jetons (extrait) | usage propre, rediffusion sur accord écrit (extrait) | non trouvées |
| Infogreffe (payant) | payant | comptes annuels | comptes annuels | bénéficiaires effectifs, actes | Kbis | - | état d'endettement (privilèges), procédures | non essayée | crédits sur devis ; copie des comptes 9,08 € TTC (extrait) | non trouvées | non trouvées |
| Société.com (API) | payant | postes, EBE, résultat d'exploitation, résultat net | actif, passif | bénéficiaires effectifs sur demande, événements | mandats datés, date de naissance, âge | effectif moyen et tranche | score financier, procédures | non essayée | 0,1 à 5 crédits par appel ; 99 € les 5 000 crédits | pas de rediffusion ni d'intégration dans un produit vendu (extrait) | 60 par minute |
| Societeinfo | payant | synthétique ou complet, statut confidentiel | synthétique ou complet | bénéficiaires effectifs | mandats datés, date de naissance | valeur ou tranche, source et date | procédures, `risk_level` 0 à 4 | non essayée | 1 crédit par appel ; 59 à 449 € HT par mois | non trouvées | non trouvées |
| Ellisphere | payant | comptes annuels partagés | comptes annuels partagés | actionnaires, liens financiers, bénéficiaires effectifs | date et ville de naissance | non trouvés | score, comportements de paiement | annoncée : « plus grande base française de bénéficiaires effectifs » | sur devis | RGPD, « liberté totale d'usage », licence non publiée | non publiées |
| Altares (D&B) | payant | bilans, 900 000 par an | bilans, comptes consolidés | actionnariat direct et indirect, 7 millions de bénéficiaires effectifs | 4,4 millions, mandats | taille | score de défaillance, Paydex, privilèges, annonces | annoncée : 11,20 millions d'entreprises scorées | sur devis | usage interne uniquement, rien pour des tiers | non publiées |
| Creditsafe | payant | états financiers | états financiers | capital, groupe | dirigeants | non vérifiés | score de crédit, paiements, informations négatives | annoncée : plus de 430 millions dans le monde | sur devis, essai réservé aux entreprises | non lues (PDF en 404) | par minute, non chiffrées |
| Corporama | payant | CA, EBE | capitaux propres | capital | fonction, sans date | tranche | signaux (nominations) | annoncée : 13 millions | sur devis ; essai de 7 jours | non trouvées | appels à espacer |
| Verif.com | payant | états financiers | états financiers | actionnaires, maison mère | - | - | délai de paiement réel, score Altares, procédures | non trouvée | 99 € par mois, sans API | non trouvées | sans API |
| Allianz Trade | payant | - | - | - | - | - | note de solvabilité 1 à 10 | assurés en France seulement | réservé aux assurés | non trouvées | non trouvées |

Légende : « - » la source ne rend pas cette donnée ; « annoncée » chiffre du fournisseur, non
mesuré ; ES<n> ligne de `essais-sources-entreprise.txt`, sur 100 SIREN par population.

## Sources, une par une

Sauf mention contraire, chaque page a été lue le 2026-11-25. Pappers et Infogreffe refusent la
lecture automatique de leurs pages (HTTP 403) : ce qui vient d'eux est tiré des extraits que le
moteur de recherche montre de leurs pages, écrit « extrait vu le 2026-11-25 », et reste à
confirmer à la main avant un abonnement.

### API du RNE (INPI) — gratuit

- Connexion par `POST /api/sso/login`, jeton porté en `Authorization: Bearer` ; fiche d'une
  entreprise `GET /api/companies/{siren}`, documents `GET /api/companies/{siren}/attachments`,
  comptes saisis `GET /api/bilans-saisis/{id}`, PDF `GET /api/bilans/{id}/download` — documentation
  « Accéder aux comptes annuels », v4 de mai 2024, p. 4-7 et 41-42,
  https://www.inpi.fr/sites/default/files/documentation%20technique%20API_comptes_annuels%20v4_0.pdf (lu le 2026-11-25).
- Comptes saisis : bloc `identite` (date de clôture, `codeConfidentialite`, type de bilan) et
  postes de la liasse (actif, passif, compte de résultat, codes AB, FS, HK…, colonnes `m1` à `m4`),
  pour les comptes complets, simplifiés, consolidés et agricoles ; codes de non-saisie (dépôt avant
  2017, bilan de liquidation…) — même document, p. 5-7, 19-35 et 40 (lu le 2026-11-25). Le niveau
  d'accès de Cimeo rend `bilansSaisis` en 403
  (`app/Http/Integrations/Inpi/Requests/CheckBilansRequest.php`, ligne 12) ; « Les informations
  confidentielles sont accessibles aux seules entités habilitées » (articles L. 123-52 et
  R. 123-318 du code de commerce), le rôle à demander n'est écrit nulle part — documentation « API
  formalités » v3.0, p. 4 et 12,
  https://www.inpi.fr/sites/default/files/documentation%20technique%20API%20formalit%C3%A9s_v3.0.pdf (lu le 2026-11-25).
- Confidentialité : `codeConfidentialite` 0 tout rediffusé, 1 comptes confidentiels (identité
  seule), 2 compte de résultat confidentiel, 3 publication simplifiée, 4 rapport du commissaire aux
  comptes et compte de résultat confidentiels — documentation comptes annuels, p. 41 (lu le
  2026-11-25). Environ 1,5 million de comptes déposés par an, « dont environ 45 % avec déclaration
  de confidentialité » — https://www.inpi.fr/node/6390 (lu le 2026-11-25) ; données non
  confidentielles des comptes déposés depuis 2017, mises à jour chaque jour —
  https://www.inpi.fr/ressources/formalites-dentreprises/acces-lapi-formalite-rne (lu le 2026-11-25).
- Dirigeants : `composition.pouvoirs[]` (rôle, date d'effet), historique et état à une date
  (`?date=AAAA-MM-JJ`) ; données publiques des personnes limitées aux « nom, nom d'usage,
  pseudonyme, prénoms, mois, année de naissance et commune de résidence » ; capital
  (`montantCapital`), cessation et repreneurs ; aucun actionnaire, aucune valeur d'effectif
  (seulement `salarieEnFrance`) — documentation formalités, p. 11-27 (lu le 2026-11-25). Mesuré :
  ES1 et ES2.
- Bénéficiaires effectifs : depuis le 2024-07-31, réservés aux autorités, aux assujettis à la lutte
  contre le blanchiment et à « toute personne ou organisation présentant un intérêt légitime », sur
  demande justifiée par formulaire, fiche PDF par courriel, sans API —
  https://www.inpi.fr/ressources/formalites-dentreprises/beneficiaires-effectifs (lu le 2026-11-25).
- Quota : « 10 000 appels API/IHM ou de 10 000 Mo » par jour (erreur 429), documentation comptes
  annuels (lu le 2026-11-25) ; constaté par #470 : refus en 401 après environ 250 appels, rendu
  sous une heure.
- Licence : « droit non exclusif et gratuit de libre Réutilisation… à des fins commerciales ou
  non », source et date à citer, données personnelles à protéger —
  https://www.inpi.fr/sites/default/files/Licence%20donn%C3%A9es%20RNE_2024_0.pdf (lu le 2026-11-25) ;
  les documentations ajoutent l'interdiction de la prospection, notamment commerciale, et la
  protection contre l'indexation et le téléchargement en masse (p. 3), et le respect de
  l'opposition à la prospection (`diffusionCommerciale`, article R. 123-320).

### Stock des comptes annuels de l'INPI — gratuit

- Diffusion par un serveur « FTP Entreprises », ouvert par un formulaire de licence envoyé à
  licences@inpi.fr — https://www.inpi.fr/acces-aux-api-et-ftp-data-inpi et
  https://www.inpi.fr/inpi-block/download-document?id=20338 (lus le 2026-11-25) ; la page du
  serveur (https://data.inpi.fr/content/editorial/Serveur_ftp_entreprises) répond 403. Format
  (XML par compte) et quota (1 Go par jour, documentation de 2021) ne sont connus que par des
  extraits : non vérifiés.
- Le jeu « Documents et comptes des entreprises » de data.gouv.fr renvoie à l'API de data.inpi.fr
  « après création d'un compte (sans validation nécessaire) », Licence Ouverte 2.0 —
  https://www.data.gouv.fr/datasets/documents-et-comptes-des-entreprises (lu le 2026-11-25).
- Même contenu que l'API, en masse : il évite les quotas par appel, pas la confidentialité.

### API Recherche d'entreprises (Annuaire des entreprises) — gratuit

- Débit : « Au maximum 7 requêtes par seconde par adresse IP », 30 par seconde par opérateur
  réseau, 429 au-delà ; `per_page` au plus 25 ; entreprises non diffusibles absentes —
  https://recherche-entreprises.api.gouv.fr/openapi.json (lu le 2026-11-25).
- Finances : `finances` par année, `ca` et `resultat_net` seulement, sans date de clôture ni
  bilan ; source « Ratios financiers (BCE / INPI) » —
  https://annuaire-entreprises.data.gouv.fr/donnees/sources (lu le 2026-11-25).
- Dirigeants : nom, prénoms, qualité, `date_de_naissance` au mois près, sans dates de mandat ;
  tranche d'effectif et son année, caractère employeur, catégorie d'entreprise, labels ; pas de
  bénéficiaires effectifs — spécification OpenAPI (lue le 2026-11-25).
- Licence Ouverte 2.0, « 7 appels / seconde » —
  https://www.data.gouv.fr/dataservices/api-recherche-dentreprises (lu le 2026-11-25). Appelée par
  la porte (service `annuaire`, `config/appels_externes.php`). Mesuré : ES3 et ES4.

### Open data de DataInfogreffe — gratuit

- Le catalogue public compte 9 jeux, tous statistiques (immatriculations, radiations, procédures
  collectives), aucun jeu de chiffres clés — requête
  https://opendata.datainfogreffe.fr/api/explore/v2.1/catalog/datasets?limit=100 (lue le 2026-11-25).
- `chiffres-cles-2021` à `chiffres-cles-2025` répondent 404 sans connexion — requête
  https://opendata.datainfogreffe.fr/api/explore/v2.1/catalog/datasets/chiffres-cles-2023 (lue le
  2026-11-25) ; sur data.gouv.fr, « Chiffres Clés 2021/2022/2023 » sont archivés le 2026-04-26,
  « contenu disponible uniquement pour les utilisateurs connectés » —
  https://www.data.gouv.fr/api/1/datasets/chiffres-cles-2023/ (lu le 2026-11-25).
- Conséquence : les montants DataInfogreffe de `financial_data` ne se renouvellent plus ; ils
  servent ici de référence de justesse pour les PDF.

### BODACC — gratuit

- 51,5 millions d'annonces : 26,8 millions de dépôts des comptes, 3,38 millions de procédures
  collectives, 0,90 million de ventes et cessions, 8,6 millions de modifications ; une annonce de
  dépôt porte la date de clôture, le type de dépôt et la déclaration de confidentialité
  (article L. 232-25), aucun montant — requêtes sur
  https://bodacc-datadila.opendatasoft.com/api/explore/v2.1/catalog/datasets/annonces-commerciales (lues le 2026-11-25).
- Limites : 100 lignes par page, 10 000 par recherche ; en-tête `X-RateLimit-Limit: 5000000` par
  jour, portée non documentée (même requête).
- BODACC A (ventes, procédures), B (modifications, radiations), C (dépôts des comptes), cinq
  parutions par semaine, Licence Ouverte, demandes de mise à jour à prendre en compte —
  https://www.data.gouv.fr/datasets/bodacc (lu le 2026-11-25).
- Seule source gratuite de quatre besoins de `METIER.md` : le retard de dépôt des comptes (date de
  clôture du dernier dépôt), les changements de dirigeant (annonces de modification), la cession
  d'un fonds (annonces de vente dont l'entreprise est le précédent propriétaire : le SIREN d'une
  annonce de vente est souvent celui de l'acquéreur) et la procédure collective. Mesuré : ES5 et ES6.

### Répertoire SIRENE (INSEE) — gratuit

- API : « 30 interrogations par minute », stocks publiés le premier jour du mois —
  https://www.insee.fr/fr/information/9019311 (lu le 2026-11-25) ; « 30 requêtes par minute pour
  les usages open data » — https://www.data.gouv.fr/dataservices/api-sirene-open-data (lu le
  2026-11-25).
- Effectif en tranche seulement ; les tranches des unités légales ont été mises à jour au
  2024-12-31 le 1er octobre 2026 (`anneeEffectifs` 2024) ; Licence Ouverte 2.0 —
  https://www.data.gouv.fr/api/1/datasets/base-sirene-des-entreprises-et-de-leurs-etablissements-siren-siret/ (lu le 2026-11-25).
- Déjà chargé chaque mois dans `sirene_entreprises` (`tranche_effectif`, `annee_effectif`) ; lu
  dans la base de dev pour l'essai : ES9 et ES10.

### Ratios financiers BCE / INPI (data.economie.gouv.fr) — gratuit

- 6 813 145 lignes, une par SIREN et exercice : chiffre d'affaires, marge brute, EBE, EBIT, résultat
  net, taux d'endettement, ratio de liquidité, autonomie financière, capacité de remboursement,
  délais clients et fournisseurs en jours, type de bilan (C, S, K) et confidentialité ; calculé par
  le ministère à partir des comptes de l'INPI, Licence Ouverte 2.0, mis à jour le 2026-09-15 ;
  environ 670 000 à 723 000 lignes par exercice de 2017 à 2024, 406 000 pour 2025 —
  https://www.data.gouv.fr/datasets/ratios-financiers-bce-inpi et requêtes
  https://data.economie.gouv.fr/api/explore/v2.1/catalog/datasets/ratios_inpi_bce (lus le 2026-11-25).
- Aucun total du bilan ni capitaux propres en valeur ; pas de débit publié (essai à 1 appel par
  seconde). Mesuré : ES7 et ES8 ; justesse des PDF comparée à lui (§ Comptes en PDF).

### Données financières détaillées des entreprises (Signaux Faibles) — gratuit

- Tous les postes de la liasse fiscale (formulaires 2033 et 2050) par SIREN et date de clôture,
  fichier parquet de 2,6 Go, Licence Ouverte 2.0, mis à jour le 2026-02-10 —
  https://www.data.gouv.fr/datasets/6587efa36e80ab61d5792fdd (lu le 2026-11-25).
- Non essayé : un fichier entier à charger, non une API ; fraîcheur de février 2026 à vérifier.

### API Entreprise (DINUM) — gratuit

- « Seules les entités administratives sont éligibles » — https://entreprise.api.gouv.fr/ (lu le
  2026-11-25) ; « Actes et bilans INPI » réservée aux administrations, 15 requêtes par minute —
  https://www.data.gouv.fr/dataservices/api-actes-et-bilans-inpi-bouquet-api-entreprise (lu le
  2026-11-25). Inaccessible à Cimeo.

### Pappers — payant

- Coût par appel en jetons : fiche 1, document PDF 3, comptes en JSON 2, score seul 30 ; options de
  `champs_supplementaires` : `scoring_financier` +30, `scoring_non_financier` +30 — extrait vu le
  2026-11-25 de https://www.pappers.fr/api et https://www.pappers.fr/api/documentation (v2.20.0).
- 100 jetons offerts à l'ouverture d'un compte (adresse professionnelle) ; 500 jetons par mois pour
  30 € par mois, 20 % de moins à l'année — extrait vu le 2026-11-25 de https://www.pappers.fr/mcp.
- `/v2/entreprise` : finances par année (`chiffre_affaires`, `excedent_brut_exploitation`…),
  `representants` (dates de prise et de départ de poste, date de naissance), `beneficiaires_effectifs`
  (accès réservé aux personnes autorisées), `comptes`, `depots_actes`, `procedures_collectives`,
  `scoring_financier` (méthode AFDCC, six ratios, seulement pour les entreprises qui publient leurs
  comptes) — extraits vus le 2026-11-25 de la documentation, de
  https://www.pappers.fr/acces-beneficiaires-effectifs et de https://www.pappers.fr/scoring.
- Conditions : accès réservé aux besoins propres de l'abonné ; toute mise à disposition à des tiers,
  y compris dans un produit qui intègre les données, exige un accord écrit — extrait vu le
  2026-11-25 de https://www.pappers.fr/mentions-legales. Débit : non trouvé.
- Clé de dev valide, solde nul (sortie des essais) : seule source payante déjà branchée
  (`app/Http/Integrations/Pappers`), qui remplissait les ratios de `financial_data` (audit-base.md).

### Infogreffe (offre payante) — payant

- Trois offres : Open Data gratuite, API par achat de crédits, « Access » illimité sur demande ;
  Kbis, bénéficiaires effectifs, état d'endettement (privilèges), actes, comptes annuels,
  procédures collectives — extrait vu le 2026-11-25 de https://www.infogreffe.fr/services/datainfogreffe.
- Prix des crédits : non publié. Tarif réglementé à l'unité : copie des comptes annuels 9,08 € TTC,
  certificat de dépôt 3,06 € TTC — extrait vu le 2026-11-25 de https://www.infogreffe.fr/tarifs.
- L'ancien client (`enrich:infogreffe`, API v1) échoue sur toute entreprise (`BACKLOG.md`, D2).

### Société.com (API) — payant

- Crédits par appel : recherche 0,1, informations légales et score 0,5, dirigeants, bénéficiaires
  effectifs (sur demande), bilans, procédures collectives et événements 2, document officiel 5 ;
  packs de 5 000 crédits pour 99 € à 2 000 000 pour 8 890 €, sans expiration ; compte gratuit
  avec 200 crédits (500 selon la FAQ de la même page) — https://www.societe.com/solutions/api (lu le 2026-11-25).
- Abonnements PLUS (19,90 € HT par mois, 500 crédits) et PRO (49,90 € HT, 2 500 crédits) —
  https://www.societe.com/offres-comparatif.html (lu le 2026-11-25).
- Champs : bilans poste par poste (actif, passif, CA, EBE, résultat d'exploitation, résultat net,
  ratios), dirigeants avec dates de début et de fin de mandat, date de naissance et âge,
  bénéficiaires effectifs avec parts et votes, effectif moyen des bilans et tranche INSEE, score
  financier, procédures collectives, événements, PDF des comptes ; 60 requêtes par minute par
  défaut — https://api.societe.com/apisite/documentations/v1/documentation-api.html (lu le
  2026-11-25) ; dates de mandat ajoutées en v1.20 du 2026-03-18 —
  https://www.societe.com/api/versions.html (lu le 2026-11-25).
- Conditions : ni extraction substantielle ni rediffusion ; pas d'intégration dans un produit
  vendu — extrait vu le 2026-11-25 de https://www.societe.com/pages/cgu-cgv.html ; contrat propre à
  l'API non trouvé.

### Societeinfo — payant

- Offres de 59 à 449 € HT par mois pour 300 à 6 000 crédits (39 à 299 € à l'année), offre
  gratuite de 25 crédits par mois, crédits à l'unité de 0,25 à 0,05 € ; fiche, comptes et
  annonces BODACC à 1 crédit, document à 5 — https://societeinfo.com/tarifs (lu le 2026-11-25 ;
  la page montre deux grilles qui se contredisent).
- `company.json` : dernier CA, résultat net et effectif, dirigeants avec dates de mandat et de
  naissance, bénéficiaires effectifs, effectif avec sa source et sa date, procédures collectives,
  `risk_level` de 0 à 4 ; `financial/statements.json` : bilan et compte de résultat, synthétiques
  ou complets, statut `CONFIDENTIEL` par exercice — https://societeinfo.com/api-doc/ (lu le
  2026-11-25). Débit et licence : non trouvés.

### Ellisphere — payant

- Offre SHARE « Data Management & API » : référentiel SIREN, scores et indicateurs financiers,
  comptes annuels partagés, comportements de paiement ; API, fichiers ou flux ; sur devis —
  https://www.ellisphere.com/solution/share et https://www.ellisphere.com/donnees (lus le 2026-11-25).
- Dirigeants avec date et ville de naissance « (hors confidentialité légale) », actionnaires et
  liens financiers (plus de 4 millions de liens directs), bénéficiaires effectifs du RBE de l'INPI
  et calculés ; « Aucune source officielle ne fournit directement les actionnaires » —
  https://www.ellisphere.com/solution/kyc-and-beneficiaires-effectifs-conformite-aml (lu le
  2026-11-25). Essai, licence et débit : non publiés.

### Altares (Dun & Bradstreet) — payant

- intuiz+ : plus de 900 000 bilans collectés par an, 4,4 millions de dirigeants par leurs mandats,
  liens financiers, 7 millions de bénéficiaires effectifs, score de défaillance avec 24 mois
  d'historique, Paydex (comportement de paiement), privilèges, annonces légales —
  https://www.altares.com/en/solutions/intuiz/ (lu le 2026-11-25) ; score de procédure collective
  à 12 mois, 11,20 millions d'entreprises françaises scorées —
  https://www.altares.com/en/our-data/altares-scores-ratings/ (lu le 2026-11-25).
- Conditions générales FR1121 : licence limitée à la France, « usage interne uniquement », aucune
  mise à disposition d'un tiers ni information produite pour des tiers, fichiers gardés 12 mois —
  https://www.altares.com/wp-content/uploads/CONDITIONS_GENERALES_DE_SERVICES_ALTARES-DB_%E2%80%93_FR1121_FR.pdf (lu le 2026-11-25).
  Sur devis, sans essai trouvé.

### Creditsafe — payant

- API Connect : jeton par `POST /authenticate`, rapport `GET /companies/{connectId}` avec score de
  crédit, capital, dirigeants, structure de groupe, états financiers, données de paiement et
  informations négatives, selon le pays et les droits —
  https://doc.creditsafe.com/connect-apis-catalog/product-catalog/connect-api-full/connectapi/companies/companycreditreport (lu le 2026-11-25).
- Essai gratuit réservé aux entreprises, prix sur devis — https://www.creditsafe.com/fr/fr.html
  (lu le 2026-11-25) ; limite par minute non chiffrée, 429 au-delà —
  https://doc.creditsafe.com/country-apis-catalog/information/ratelimiting (lu le 2026-11-25).
  Conditions françaises : PDF en 404.

### Corporama — payant

- 13 millions d'entreprises, 35 types de signaux, formules Bronze (5 000, essai de 7 jours),
  Silver, Gold (avec API), prix non affichés — https://corporama.fr/ (lu le 2026-11-25) ; API :
  capital, CA, EBE, capitaux propres, dirigeants sans date de naissance, tranche d'effectif —
  https://corporama.fr/solutions/offre-data/api-corporama/ (lu le 2026-11-25).

### Verif.com — payant

- Abonnement « Finance & Risk » à 99 € par mois : états financiers, délai moyen réel de paiement
  des fournisseurs, score de défaillance Altares sur 100, procédures, actionnaires ; essai de 48 h
  à 1,99 € HT ; aucune API mentionnée — https://offers.verif.com/en/finance-risk-subscription/ (lu
  le 2026-11-25).

### Allianz Trade — payant

- API Grade Check : note de solvabilité de 1 à 10 sur 12 mois, pour les assurés en France —
  https://developers.allianz-trade.com/information-product-grade-check (lu le 2026-11-25). Réservée
  aux clients assurés ; le reste non publié.

## Comptes en PDF

Pour une petite entreprise, le PDF déposé est souvent la seule trace de ses comptes : les comptes
saisis de l'INPI sont refusés au niveau d'accès de Cimeo, et les montants publiés en clair
(Annuaire, ratios) ne couvrent un compte de résultat récent que pour 12 à 15 entreprises sur 100
(ES3, ES4, ES7, ES8). L'essai mesure si ces PDF se lisent.

- **Téléchargement.** `GET https://registre-national-entreprises.inpi.fr/api/bilans/{id}/download`
  rend le PDF en binaire — documentation comptes annuels v4, p. 42,
  https://www.inpi.fr/sites/default/files/documentation%20technique%20API_comptes_annuels%20v4_0.pdf (lu le 2026-11-25).
  Sur 50 bilans (25 cibles, 25 vendeurs, en tête de la liste de #470), les 50 sont téléchargés
  (PDF1) ; à la première passe, l'INPI a coupé l'accès en 401 après 245 appels de la soirée, comme
  pendant #470, et les 5 derniers sont venus à la relance, vingt minutes plus tard.
- **Lecture.** Par Claude seul (`claude-sonnet-5-5`), le PDF joint en document base64, les
  montants rendus par un outil. L'API convertit chaque page en image et en extrait aussi le texte ;
  128 Mo et 600 pages au plus par requête (100 sous 1 million de jetons de contexte) —
  https://platform.claude.com/docs/en/build-with-claude/pdf-support (lu le 2026-11-25). 41 PDF lus ;
  9 non lus : crédit du compte de l'API épuisé, l'essai s'arrête au premier refus (note d'arrêt de
  la sortie).
  L'utilisateur a gardé ces 41 lectures le 2026-11-25 plutôt que de racheter du crédit (PDF2).
- **Scans.** 24 des 41 PDF lus sont des scans d'après Claude ; 23 des 50 téléchargés n'ont aucune
  police, donc aucune couche texte (plancher : un objet compressé peut cacher la sienne) (PDF2).
  Une lecture par extraction de texte seule perdrait donc la moitié des comptes.
- **Montants.** 151 des 164 montants demandés lus (CA, résultat net, total du bilan, capitaux
  propres). Justesse, à exercice égal et à 1 % près : 55 sur 59 contre le jeu des ratios, 5 sur 5
  contre DataInfogreffe, dont les montants ne couvrent que d'anciens exercices (PDF3). Sur les
  4 écarts, trois sont d'un facteur supérieur à 10 000, signe d'une unité (milliers d'euros) ou
  d'une référence aberrante, cause non vérifiée (relevé sur les réponses gardées hors du dépôt, non
  versionné) ; le quatrième est de 77 % sur un résultat net.
  12 des 41 entreprises manquent à la base de dev (`absents_dev`).
- **Coût.** 37 314 jetons d'entrée et 426 de sortie en moyenne, soit 0,079 $ par PDF au prix de
  2 $ et 10 $ par million de jetons — https://platform.claude.com/docs/en/about-claude/pricing (lu
  le 2026-11-25) ; 3,23 $ pour les 41. L'API par lots (Batch) divise ce prix par deux (même page).
  Sur les 116 vendeurs et 75 cibles de l'échantillon qui ont un bilan dans les 36 mois (MI1, MI2),
  rapportés aux 382 226 vendeurs et 35 592 cibles de la prod (MS1, MS2), un passage complet lirait
  environ 117 000 PDF, soit 9 300 $, 4 600 $ par lots (supposé : proportion de l'échantillon
  étendue à la prod) ; ensuite, seuls les nouveaux dépôts.
- **Données.** L'API ne garde pas les requêtes par défaut et ne s'en sert pas pour entraîner un
  modèle sans accord — https://platform.claude.com/docs/en/manage-claude/api-and-data-retention (lu
  le 2026-11-25). Le téléchargement en masse est à protéger selon la licence RNE (§ API du RNE),
  et un bilan marqué `deleted` doit être supprimé de la copie (documentation comptes annuels, p. 3).
- **Limite.** Un PDF confidentiel ne contient pas le compte de résultat (codes 1, 2 et 4 de
  `codeConfidentialite`) : la lecture ne rend pas ce que l'entreprise n'a pas publié. 32 cibles et
  30 vendeurs de l'échantillon ont au moins un bilan non public dans les 36 mois (MI1, MI2).

## Signaux de fragilité renvoyés au lot 6

`METIER.md` attend l'étude pour trois signaux de fragilité (§ Difficulté, « Fragile » : retard de
dépôt, changements de dirigeant, baisse des effectifs) et pour la vente d'une partie de l'activité
(liste des défauts connus) ; la perte et les capitaux propres négatifs, déjà dans la définition,
demandent des montants. Sources gratuites :

- **Retard de dépôt des comptes** : BODACC, date de clôture du dernier dépôt ; 62 cibles et 26
  vendeurs sur 100 ont un dernier dépôt clos depuis plus de 19 mois (ES5, ES6).
- **Changements répétés de dirigeant** : BODACC, annonces de modification de l'administration, du
  gérant ou du représentant ; 6 cibles et 7 vendeurs sur 100 en ont au moins deux dans les 36 mois
  (ES5, ES6 ; plancher : 100 annonces lues par entreprise, libellé libre). L'historique des pouvoirs
  du RNE (`historique`, état à une date) les daterait plus finement, non essayé.
- **Baisse des effectifs** : aucune source gratuite essayée ne la mesure. SIRENE et l'Annuaire ne
  rendent que la dernière tranche, avec son année (ES3, ES4, ES9, ES10) ; le fichier d'historique
  des unités légales de SIRENE (`StockUniteLegaleHistorique`, base SIRENE de data.gouv.fr, lu le
  2026-11-25) n'a pas été ouvert : s'il ne porte pas la tranche, la baisse ne se lira qu'en gardant
  chaque mois la tranche chargée (supposé). Payant : Societeinfo et Société.com annoncent un
  effectif daté, non essayé.
- **Vente d'une partie de l'activité** : BODACC, annonce de vente dont l'entreprise est le
  précédent propriétaire ; 9 cibles et 8 vendeurs sur 100 (`cession_comme_cedant`, ES5, ES6 ;
  plancher : 100 annonces lues). Toutes annonces de vente comptées, achats et locations-gérances compris : 25 et 15. Le
  BODACC ne dit pas si le fonds cédé est toute l'activité ou une partie : vente partielle et vente
  totale restent indistinctes, comme `METIER.md` le note.
- **Perte ou capitaux propres négatifs au dernier exercice** (déjà dans la définition) : jeu des
  ratios pour le résultat net, lecture des PDF pour les deux (§ Comptes en PDF).

## Recommandation

Sans décision : le choix des sources est écrit par #473.

1. **Gratuit d'abord, pour tout ce qui n'est pas un montant.** Dirigeants et âge par l'INPI ou
   l'Annuaire (87 à 93 sur 100) ; effectif par SIRENE, déjà chargé (59 cibles, 32 vendeurs sur
   100) ; signaux de risque par le BODACC : procédure, retard de dépôt des comptes, changements de
   dirigeant, cession d'un fonds. Aucune source payante n'est nécessaire pour ces quatre signaux ;
   la baisse des effectifs reste sans source gratuite mesurée, et la cession ne dit pas si elle
   porte sur une partie de l'activité (§ Signaux de fragilité renvoyés au lot 6).
2. **Montants : le jeu des ratios BCE / INPI, puis la lecture des PDF.** Le jeu des ratios donne le
   compte de résultat publié, gratuitement, mais pour peu d'entreprises récentes ; la lecture des
   PDF de l'INPI par Claude complète, scans compris, juste à plus de 90 %, pour environ 8 centimes
   par PDF. Elle demande un budget de l'API, un passage par lots et une reprise après les coupures
   de l'INPI.
3. **Payant : à essayer avant de choisir.** Les sources payantes ne donnent en plus que les scores
   de défaillance, les retards de paiement, les privilèges et les actionnaires. Pappers,
   Société.com et Altares interdisent, d'après leurs conditions, de montrer leurs données à des
   tiers sans accord : un usage dans Cimeo, montré à des investisseurs, demande une licence de
   rediffusion à négocier. Leurs essais sont reportés faute de budget (issue « Essayer les sources
   payantes des données d'entreprise et des coordonnées »).
4. **Niveau d'accès de l'INPI.** Les comptes saisis (`bilansSaisis`) rendraient la lecture des PDF
   inutile pour les comptes publics (supposé : leur contenu n'a pas pu être lu) : demander à l'INPI le
   niveau d'habilitation qui les ouvre coûte moins qu'un abonnement.
