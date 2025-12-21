# CHANGELOG - Plateforme M&A

Toutes les modifications notables du projet sont documentées dans ce fichier.

Le format est basé sur [Keep a Changelog](https://keepachangelog.com/fr/1.0.0/).

---

## [1.3.1] - 2025-12-13

### Ajouté

#### Guide complet - Documentation associés & développeurs
- **Guide.tsx** : Refonte complète avec 2 onglets (1,393 lignes)
  - **Onglet "Fonctionnement"** (pour associés) :
    - Pipeline de données détaillé (5 étapes visuelles)
    - Sources de données avec URLs, coûts, et détails techniques
    - Processus d'identification des opportunités (critères précis)
    - Système de scoring complet avec formules et points exacts
    - Méthodes de valorisation (3 méthodes avec coefficients)
  - **Onglet "Référence Technique"** (pour développeurs) :
    - Architecture technique (stack complet)
    - Commandes Artisan avec tous les paramètres
    - Structure de la base de données (tables détaillées)
    - Services & classes principales
    - Configuration CRON pour automatisation
- **Documentation sources** :
  - BODACC : https://www.data.gouv.fr/fr/datasets/bodacc/
  - Annuaire Entreprises : https://api.gouv.fr/les-api/api-entreprise
  - Pappers : https://www.pappers.fr/api (coût 0.10€/appel, 137€ dépensés)
  - INPI : Marques et brevets

#### Dashboard - API stats enrichie
- **CompanyController@stats** : Ajout de toutes les données manquantes
  - `total_companies`, `total_targets`, `total_scored`, `total_valuations`
  - `avg_score` : Score moyen des opportunités (60.4/100)
  - `excellent_count` (430), `good_count` (1,546)
  - `liquidations` : Nombre d'entreprises en liquidation (3,862)
  - `recent_scans` : Historique des synchronisations BODACC groupées par date

### Modifié

#### Dashboard - Refonte orientée données
- **Suppression** : Section marketing "Prêt à explorer les opportunités"
- **Top 10 Opportunités** :
  - Correction affichage score (accès à `company.opportunity_score?.score`)
  - Interface TypeScript corrigée pour refléter la structure réelle de l'API
  - Affiche `--` si score manquant au lieu de crasher
- **Stats Breakdown** conservés et améliorés :
  - Liquidations : 3,862 entreprises
  - Taux de Qualification : 66.6% (4,588/6,889)
  - Taux de Valorisation : 51.1% (2,347/4,588)
- **Orientation** : Dashboard professionnel pour associés et développeurs

### Corrigé
- Dashboard : Crash "Cannot read properties of undefined" sur `toLocaleString()`
- Dashboard : Affichage "--/100" au lieu du score réel
- Dashboard : Conversion Number() pour `avg_score`, `excellent_count`, `good_count`

---

## [1.3.0] - 2025-12-13

### Ajouté

#### Analytics Dashboard - Visualisations avancées
- **Graphique temporel** (`TimelineChart.tsx`) : Évolution des annonces BODACC sur 6 mois avec Recharts
- **Carte géographique interactive** (`GeographicMap.tsx`) :
  - Carte de France avec React-Leaflet et OpenStreetMap
  - Cercles proportionnels par département
  - Popups détaillées avec statistiques
  - Code couleur selon score moyen (Excellent/Bon/Moyen/Faible)
  - Coordonnées de 96 départements français
- **Graphique sectoriel** (`SectorChart.tsx`) : BarChart des top 10 secteurs NAF
- **Backend Analytics** : Données temporelles et géographiques dans `AnalyticsController.php`
- **Dépendances** : recharts, react-leaflet, leaflet

#### Page Opportunités - Filtres avancés
- **Filtres multi-select** :
  - Secteurs d'activité (NAF) avec recherche
  - Départements français
  - Implémentation avec react-select
- **Slider de score** : Range slider interactif (0-100) avec rc-slider
- **Backend** : Support filtres secteurs/départements déjà présent, maintenant utilisé
- **Export CSV** : Inclut tous les nouveaux filtres

#### Système de valorisation - 3 méthodes complètes
- **RevenueMultipleMethod** : Valorisation par multiples de CA
  - Multiples sectoriels (0.3x à 1.5x selon secteur)
  - Ajustements : rentabilité, croissance, santé, difficultés
  - Fourchette ±25% (volatilité CA)
  - 10 entreprises valorisées (0.2% du total)
- **PatrimonialMethod** : Valorisation par actif net
  - Formule : (Actifs - Passifs) × Coefficient de réalisation
  - Coefficients : 30% liquidation → 100% entreprise saine
  - Ajustements : qualité actifs, âge bilan, endettement
  - Fourchette ±30% (dépréciation actifs)
- **ValuationCalculator** : Agrégation intelligente multi-méthodes
  - Moyenne pondérée des résultats
  - Confiance globale (high/medium/low)
  - Explication contextuelle
- **ValuationCard** (`ValuationCard.tsx`) : Composant d'affichage
  - Valeur médiane mise en avant
  - Fourchette min/max avec visualisation
  - Badges de confiance
  - Liste des méthodes utilisées
  - Accordéon avec détails par méthode
  - Avertissement légal
- **Calcul de masse** : 4,552 entreprises traitées, 10 valorisées

#### Corrections & Améliorations
- **Leaflet CSS** : Ajouté via CDN dans `app.blade.php`
- **Documentation.tsx** : Correction caractères JSX non échappés (`>` → `{'>'}`)
- **Package installation** : react-select, rc-slider installés dans Docker

### Modifié
- **ValuationCalculator** : 3 stratégies enregistrées (priorité CA > Patrimoine > Effectifs)
- **EntrepriseDetails** : Import ValuationCard corrigé

### Métriques
- **Temps de développement** : ~6 heures
- **Fichiers créés** : 6 composants React + 2 stratégies PHP
- **Lignes de code** : ~1,200 lignes
- **Valorisations calculées** : 10/4,552 (0.2%)
- **Confiance** : 10 moyennes, 0 élevées, 0 faibles
- **Dépendances ajoutées** : 4 packages npm

### Notes
- Taux de valorisation faible (0.2%) normal : nécessite données financières Pappers
- 1,369/6,889 entreprises ont données Pappers (20%)
- Enrichir 5,520 entreprises restantes coûterait ~€550
- Valorisation basée sur multiples CA très fiable quand données disponibles

---

## [1.2.0] - 2025-12-07

### Ajouté

#### Backend
- **API Endpoint d'Enrichissement** : `/api/companies/{company}/enrichment`
- **CompanyEnrichmentController** : Contrôleur pour gérer l'enrichissement des données
- **Corrections de mappings** : Alignement avec les migrations
  - `fiscal_year_end` → `fiscal_year`
  - `total_liabilities` → `debt`
  - `profitability_ratio` → `profitability_margin`
  - `details` → `description` (procedure_timeline)
  - `name` → `full_name` (officers)
  - `whereNull('removal_date')` → filtre officers actifs

#### Frontend
- **4 nouveaux composants React** pour l'enrichissement :
  - `DifficultyReasonsCard.tsx` : Affichage des raisons de difficulté (9 types)
  - `ProcedureTimelineCard.tsx` : Timeline des procédures judiciaires
  - `FinancialDataCard.tsx` : Données financières avec tendances
  - `OfficersListCard.tsx` : Liste des dirigeants
- **Composants shadcn/ui** : Card et Badge installés
- **Intégration EntrepriseDetails** : Fetch API avec useEffect et rendu conditionnel

#### Services d'enrichissement
- **Annuaire Entreprises** : Service opérationnel (progression 18% - 1270/6884)
- **Legifrance** : Service en cours d'enrichissement
- **BOAMP** : Service en cours d'enrichissement
- **Rate limiting** : 300ms Annuaire, 1s autres services

#### Documentation
- `docs/ENRICHMENT_API.md` : Documentation complète de l'API
- Mise à jour `DATA_ENRICHMENT_PLAN.md` avec statut d'implémentation

### Corrigé
- **Erreur 500** : Column not found sur `fiscal_year` et `is_active`
- **Mappings de colonnes** : Correspondance avec migrations dans CompanyEnrichmentController

### Métriques
- Temps de développement : ~4 heures
- Lignes de code ajoutées : ~650 lignes
- Composants créés : 4 composants React
- Bugs résolus : 1 (erreur 500)

---

## [1.1.0] - 2025-12-06

### Ajouté

#### Parsing et affichage BODACC
- **BodaccDataParser** service : Parsing JSON/texte des annonces
  - Extraction des personnes (morale/physique)
  - Formatage des adresses et immatriculations
  - Extraction de l'administration (liquidateurs, syndics)
  - Génération de résumés lisibles
- **BodaccAnnouncementDisplay** composant React : Affichage structuré
  - Section Entités avec icônes et rôles
  - Section Administration en évidence (alerte orange)
  - Métadonnées avec tags colorés
- **Tests unitaires** : 8 tests PHPUnit (26 assertions, 100% passage)

#### Qualification améliorée
- Méthode `analyzeJsonContent()` dans CompanyQualifier
- Analyse des champs JSON : `administration`, `typeavis`, `jugement`
- Meilleure détection des procédures collectives depuis JSON

### Amélioré
- **Affichage des annonces** : JSON brut → Structure lisible
- **Détection des statuts** : Réduction des statuts "Inconnus"
- **EntrepriseDetails** : Intégration du nouveau composant d'affichage

---

## [1.0.0] - 2025-12-04

### Ajouté

#### Scanner BODACC
- **Pagination complète** : Récupération de TOUS les résultats (pas limité à 50)
  - Boucle de pagination automatique
  - Délai 200ms entre requêtes BODACC
  - Limite de sécurité 10 000 résultats/mot-clé
- **ScanBodaccCommand** : Commande Artisan pour scans manuels
  - Options : `--days`, `--deep`, `--limit`
  - Barre de progression en temps réel
  - Statistiques détaillées en fin de scan
  - Estimation de temps avant démarrage

#### Scheduler automatique
- **Configuration Laravel 12** : Scheduler dans `bootstrap/app.php`
  - Scan quotidien à 6h00 (Europe/Paris)
  - Protection `withoutOverlapping()` et `onOneServer()`
  - Mode non-bloquant `runInBackground()`
- **Service Docker scheduler** : Container dédié avec `schedule:work`
  - Auto-restart si crash
  - Logs faciles à consulter

#### Rate limiting et fiabilité
- **Délai 500ms** entre appels API SIRENE
- **Gestion automatique 429** : Pause 60s + retry automatique
- **Sauvegarde progression** : Tous les 100 entreprises
- **ScanHistory** : Historique complet des scans en base
  - Métriques : SIREN détectés, entreprises synchronisées, cibles, erreurs, durée
  - Statut : success/partial/failed

#### Frontend Dashboard
- **Dashboard KPIs** : 4 cartes statistiques
  - Total entreprises
  - Liquidations (rouge)
  - Redressements (orange)
  - Cibles identifiées (bleu)
- **Status badges** : Badges colorés sur liste et détails
  - Liquidation (rouge)
  - Redressement (orange)
  - Procédure collective (jaune)
  - Saine (vert)
  - Inconnu (gris)
- **Section "Dernières synchronisations"** : 5 dernières entreprises

#### Documentation
- `README.md` : Guide rapide d'utilisation
- `IMPLEMENTATION.md` : Documentation technique complète
- `TROUBLESHOOTING.md` : Guide de dépannage (9 problèmes courants)
- `SESSION-2025-12-04.md` : Notes détaillées de session

### Performances
- **Scan 7 jours** : 30-60 minutes pour ~3000-5000 entreprises
- **Scan 30 jours** : 3-4 heures pour ~15000-20000 entreprises

---

## [0.1.0] - 2025-11-30

### Ajouté

#### Architecture initiale
- **Stack technique** : Laravel 12, React, Inertia.js, TypeScript, Docker
- **Base de données** : MySQL avec Docker Compose
- **API Connectors** : Saloon HTTP pour SIRENE et BODACC
  - InseeConnector : API SIRENE (INSEE)
  - BodaccConnector : API BODACC (OpenDataSoft)

#### Modèles et migrations
- **Company** : Entreprises françaises
  - Informations légales (SIREN, nom, activité, adresse)
  - Statut de santé (health_status)
  - Qualification M&A (is_target)
- **BodaccAnnouncement** : Annonces BODACC liées aux entreprises
  - Classification automatique (liquidation, redressement, sauvegarde)

#### Services
- **BodaccScanner** : Scanner automatique BODACC
  - Recherche par mots-clés
  - Extraction SIREN uniques
- **CompanySynchronizer** : Synchronisation données SIRENE + BODACC
- **CompanyQualifier** : Qualification automatique santé entreprise
- **CompanyAggregator** : Fusion des données multi-sources

#### Frontend
- **Dashboard** : Page d'accueil avec recherche SIREN
- **Liste entreprises** : Table paginée
- **Détails entreprise** : Informations complètes + annonces BODACC

---

## Conventions

### Types de changements
- **Ajouté** : Nouvelles fonctionnalités
- **Modifié** : Changements aux fonctionnalités existantes
- **Déprécié** : Fonctionnalités bientôt supprimées
- **Supprimé** : Fonctionnalités supprimées
- **Corrigé** : Corrections de bugs
- **Sécurité** : Vulnérabilités corrigées

### Versioning
Le projet suit le [Semantic Versioning](https://semver.org/lang/fr/) :
- **MAJOR** : Changements incompatibles
- **MINOR** : Nouvelles fonctionnalités compatibles
- **PATCH** : Corrections compatibles
