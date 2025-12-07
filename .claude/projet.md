# Boîte à idée
**18 Novembre 2025**  
**M&A**

---

## Introduction

Le présent document décrit le cahier des charges fonctionnel et technique du projet de création d’une plateforme digitale dédiée à l’audit, l’analyse et la mise en relation pour la transmission de petites et moyennes entreprises (PME).

L’objectif est de proposer un outil innovant permettant d’accompagner les entreprises réalisant moins de 5 millions d’euros de chiffre d’affaires dans leurs étapes clefs : diagnostic, évaluation, préparation à la vente et mise en relation avec des repreneurs ou investisseurs.

Cette plateforme a pour vocation d’automatiser la collecte de données, d’effectuer un audit intelligent, de produire une estimation de valorisation et de faciliter les transactions grâce à une marketplace sécurisée.

---

## Présentation du projet

Le projet consiste à développer une plateforme web qui centralise des données publiques, privées et déclaratives afin d’évaluer la santé d’une entreprise, identifier ses axes d’amélioration et optimiser son attractivité pour une éventuelle cession ou levée de fonds.

L’outil s’adresse à la fois :
- aux dirigeants,
- aux cabinets d’accompagnement,
- aux repreneurs,
- aux investisseurs

souhaitant accéder à des informations fiabilisées et structurées.

La plateforme combinera :
- une base de données nationale enrichie,
- un moteur d’audit automatisé,
- un module de valorisation,
- une marketplace B2B de mise en relation sécurisée,
- un espace collaboratif entre vendeur, conseiller et acheteur.

---

## Définitions des besoins et des objectifs

### Besoins identifiés

- Disposer d’une base de données fiable regroupant les entreprises françaises (< 5 M€ de CA).
- Automatiser la collecte d’informations (SIRENE, BODACC, INPI, scraping corporate…).
- Analyser l’entreprise à l’aide d’un audit structuré (financier, stratégique, organisationnel).
- Générer une estimation de valorisation reposant sur des données vérifiées.
- Proposer aux dirigeants un plan d’amélioration automatique (recommandations).
- Permettre aux acheteurs d’identifier facilement les opportunités correspondant à leurs critères.
- Sécuriser et fluidifier la mise en relation (NDA, data room, messagerie).

### Objectifs

- Fournir une plateforme d’audit intelligent simple d’utilisation.
- Centraliser et harmoniser les données provenant de multiples sources.
- Produire des rapports clairs, actionnables et compréhensibles pour les dirigeants.
- Améliorer la transparence et la fluidité dans les processus de transmission d’entreprises.
- Réduire le temps et les coûts associés aux audits préalables (due diligence).
- Permettre une mise en relation pertinente et sécurisée entre vendeurs et repreneurs.
- Rendre accessibles des outils M&A souvent réservés aux grandes entreprises.

### Cible du projet

Dirigeants de PME (CA < 5M€) souhaitant :
- auditer leur entreprise,
- améliorer leur performance,
- préparer une cession,
- obtenir une estimation de valorisation.

Autres cibles :
- Repreneurs individuels (cadres, entrepreneurs).
- Investisseurs (fonds régionaux, family offices, business angels).
- Cabinets d’accompagnement / experts-comptables recherchant un outil d’analyse.
- Conseillers M&A spécialisés dans le small-cap / micro-cap.

---

## User Stories

- En tant que dirigeant, je veux renseigner les informations de mon entreprise ou les importer automatiquement afin de recevoir un audit.
- En tant que repreneur, je veux filtrer les entreprises selon le secteur, la localisation ou le prix pour trouver une cible pertinente.
- En tant que conseiller, je veux disposer d’un tableau de bord pour suivre mes dossiers.
- En tant qu’investisseur, je veux accéder aux fiches anonymisées avec des données fiables avant d’initier un contact sécurisé.

---

## Fonctionnalités du projet

### Fonctionnalités principales

#### 1. Collecte automatique de données (Data Pipeline)

- Connexion à l’API SIRENE pour récupérer l’identité légale d’une entreprise (SIREN, activité, adresse, statut…).
- Intégration des données BODACC (procédures, annonces légales, modifications majeures).
- Import des documents légaux (bilans, comptes publiés lorsque disponibles).
- Scraping léger des sites corporate pour enrichissement (présentation, services, effectifs estimés).
- Centralisation dans une base normalisée.

#### 2. Base de données centralisée des entreprises

- Fiche entreprise unifiée (identité + finances + événements + sources).
- Historique des données (versions, dates, sources).
- Classification automatique par secteur, taille, zone géographique.

#### 3. Moteur d’audit automatisé

- Analyse financière (CA, EBITDA, rentabilité, dettes, trésorerie…)
- Analyse organisationnelle (taille, structure, gouvernance, dépendances).
- Analyse stratégique (secteur, attractivité, risques).
- Scoring global (notation) + indicateurs visuels (couleurs, jauges).
- Détection automatique des red flags (procédure judiciaire, comptes manquants, variation anormale…).

#### 4. Estimation de valorisation

- Méthodes multiples (multiples sectoriels, DCF simplifié, valeur patrimoniale…).
- Calcul automatique basé sur les données collectées.
- Indication d’une fourchette de valorisation (minimum / médiane / maximum).
- Visualisation sous forme de graphiques.

#### 5. Génération de rapports

Rapport PDF automatique comprenant :
- synthèse financière,
- analyse stratégique,
- scoring,
- valorisation estimée,
- axes d’amélioration recommandés.

Autres exports :
- Export CSV / Excel des données brutes.

#### 6. Espace dirigeant (entreprise vendeuse)

- Création de compte et profil dirigeant.
- Ajout / import automatique de la fiche entreprise.
- Validation ou correction des données collectées.
- Accès à l’audit complet.
- Publication de l’entreprise en mode anonymisé pour la marketplace.

#### 7. Marketplace B2B

- Liste d’entreprises à reprendre (anonymisées).
- Filtres : secteur, localisation, prix estimé, taille, score.
- Fiches anonymisées consultables (avec restrictions selon rôle utilisateur).
- Prise de contact sécurisée.

#### 8. Espace acheteur / investisseur

- Création de profil acheteur / repreneur.
- Définition de critères (budget, secteurs, régions).
- Moteur de matching (recommandations automatiques).
- Demande de mise en relation via NDA.

#### 9. Messagerie interne & NDA

- Messagerie sécurisée vendeur ↔ acheteur.
- Gestion des NDA (signature électronique ou confirmation simple).
- Déblocage progressif d’informations après validation.

---

## Fonctionnalités futures

### 1. Data Room complète

- Espace sécurisé pour documents sensibles (bilan comptable, contrats, baux…).
- Permissions différenciées selon acheteur / conseiller.
- Historique des téléchargements.

### 2. API publique / connecteurs

- API pour cabinets comptables ou conseillers M&A.
- Connecteurs avec outils comptables (Pennylane, Quickbooks, Sage…).

### 3. Intelligence artificielle

- Analyse automatique des documents déposés.
- Détection IA des risques dans les contrats ou bilans.
- Création automatique de dossiers de reprise / teaser.

### 4. Outil de simulation financière

- Simulation post-reprise (trésorerie, investissement, rendement).
- Analyse de sensibilité.
- Projection sur 3 à 5 ans.

### 5. Outil CRM interne pour cabinets

- Gestion du pipeline de reprise.
- Suivi prospects / mandat de vente.
- Tableaux de bord personnalisés.

### 6. Système d’abonnement

- Plan gratuit (accès limité).
- Plans pro & premium (audit complet, documents, matching illimité…).
- Paiement par carte ou prélèvement SEPA.

### 7. Intégration KYC / KYB

- Vérification identité acheteurs.
- Validation société (KBis, dirigeant réel).

### 8. Tableau de bord avancé analytics

- Statistiques sur le marché des PME.
- Analyse par secteur.
- Indice de santé globale des entreprises.

---

## Contraintes du projet

Le développement de la plateforme s’inscrit dans un contexte technique, légal et opérationnel qui impose un ensemble de contraintes. Ces contraintes doivent être prises en compte dès la conception afin d’assurer la fiabilité, la conformité et l’évolutivité du système.

### 1. Contraintes techniques

#### 1.1. Architecture technique

- L’architecture doit permettre de gérer un volume important de données (plusieurs centaines de milliers d’entreprises).
- Le système doit être modulaire : séparation claire entre application (Laravel) et pipeline de données (Python / ETL).
- L’infrastructure doit pouvoir évoluer (scalabilité horizontale, workers, queues).
- Base de données optimisée pour la recherche et l’analyse (PostgreSQL + moteur de recherche dédié).

#### 1.2. Traitement de données massives

- Import et mise à jour de milliers d’enregistrements via API publiques et sources externes.
- Job scheduler robuste (cron, workers, queues).
- Gestion des débits API (rate limiting).
- Optimisation des performances de scraping (respect robots.txt, limitation de charge).

#### 1.3. Sécurité

- Chiffrement des données sensibles en base et en transit (HTTPS, AES-256).
- Authentification sécurisée (JWT ou Sanctum).
- Permissions différenciées selon les rôles (vendeur, conseiller, acheteur, admin).
- Protection contre attaques courantes : injection SQL, XSS, CSRF, brute force.
- Sauvegardes régulières automatisées.

---

### 2. Contraintes légales & réglementaires

#### 2.1. RGPD

- Respect total du règlement européen sur la protection des données (RGPD).
- Droit d’accès, rectification et suppression pour chaque utilisateur.
- Séparation données personnelles / données publiques SIRENE.
- Conservation limitée des données sensibles.

#### 2.2. Open Data & licences

- Respect des licences associées :
  - API SIRENE (Licence Ouverte)
  - BODACC (Data.gouv)
  - INPI (licences spécifiques si documents payants)
- Mention obligatoire des sources lorsque requis.

#### 2.3. Scraping & respect des CGU

- Scraping admis uniquement sur les sources autorisées.
- Interdiction d’extraire ou republier certaines données si contraires aux CGU.
- Vérification des limitations légales propres aux données financières.
- Obligation en cas de scraping : logs et contrôle des accès pour éviter la surcharge des serveurs tiers.

#### 2.4. Confidentialité & transactions

- Gestion stricte des NDA (accords de confidentialité).
- Accès aux fiches détaillées limité aux utilisateurs authentifiés et validés.
- Aucun document sensible accessible sans validation préalable du vendeur.

---

### 3. Contraintes opérationnelles

#### 3.1. Fiabilité de la donnée

- Les données doivent être accompagnées de métadonnées (date, source, niveau de confiance).
- Réconciliation obligatoire en cas de conflit entre deux sources (ex : BODACC vs SIRENE).
- Distinction claire entre données officielles et données estimées.

#### 3.2. Maintenance & mise à jour

- Mise à jour automatisée quotidienne / hebdomadaire selon source.
- Système de surveillance interne :
  - erreurs d’import
  - anomalies de données
  - indisponibilité des API externes

#### 3.3. Disponibilité

- Disponibilité minimum souhaitée : 99 %.
- Temps d’indisponibilité planifié pour maintenance (nocturne).

---

### 4. Contraintes liées aux utilisateurs

#### 4.1. Accessibilité & expérience utilisateur

- Interface intuitive, accessible pour des dirigeants non experts en outils numériques.
- Terminologie adaptée (audit, valorisation, recommandation).
- Présentation claire des résultats (indicateurs, couleurs, graphiques).

#### 4.2. Niveau d’information

- Pas d’exposition brute de données complexes sans explication.
- Valeur de la plateforme = simplification et valorisation des données.

---

### 5. Contraintes économiques

#### 5.1. Coûts d’accès aux données

Certaines données (INPI, Infogreffe, bases financières) peuvent être payantes.  
Le budget doit intégrer :
- prix par document (bilans, actes),
- licences éventuelles,
- partenariats de données (D&B, Altares, Ellisphere…).

#### 5.2. Coûts d’infrastructure

- Hébergement cloud
- Stockage (S3 / MinIO)
- Load balancers
- Workers / queues
- Outils de sécurité

---

### 6. Contraintes temporelles (MVP)

- Durée estimée du développement MVP : 8 à 12 semaines selon périmètre.
- Priorité à la collecte SIRENE + BODACC + audit minimal + listing marketplace.
- Phase 2 : valorisation + messagerie + documents.

---

## Annexe

### Charte graphique

*(À définir)*

### Maquette

*(À intégrer)*

### Exemple d’autres sites similaires

- https://www.placedescommerces.com/fr
- https://www.cessionpme.com/
- https://www.transentreprise.com/
- https://reprise-entreprise.bpifrance.fr/
- https://www.fusacq.com/fr
- https://www.jetransmetsamessalaries.fr/
- https://obiz-concept.fr/
- https://www.bizbuysell.com/
- https://www.bizquest.com/

### Sources de données

- **SIRENE (INSEE)** - API gratuit (base entreprise)  
  https://portail-api.insee.fr/catalog/api/2ba0e549-5587-3ef1-9082-99cd865de66f/doc?page=85c5657d-b1a1-4466-8565-7db1a194667b
- **BODACC** – API gratuit (détecter entreprise en difficulté)  
  https://www.bodacc.fr/pages/home/
- **INPI** (dépôts de compte annuels) – API partiellement gratuit (dépôts des comptes annuels)  
  https://www.inpi.fr/
- **Infogreffe** - Payant (très complet, permet de récupérer les documents légaux)  
  https://www.infogreffe.fr/
- **APIEtalab / Data.gouv** (géolocaliser les entreprises)  
  https://www.data.gouv.fr/datasets
