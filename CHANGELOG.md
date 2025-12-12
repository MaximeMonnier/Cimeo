# Changelog

Tous les changements notables de ce projet seront documentés dans ce fichier.

## [1.0.0] - 2025-12-11

### 🎉 Enrichissement Pappers - Version Production

#### Ajouté
- **Intégration API Pappers complète**
  - `PappersConnector` pour l'authentification et connexion API
  - `GetCompanyRequest` pour récupérer les données d'entreprise
  - `PappersService` pour l'enrichissement complet

- **Nouvelles commandes Artisan**
  - `opportunities:enrich` - Enrichit les meilleures opportunités avec Pappers
    - Options: `--limit`, `--min-score`, `--delay`, `--skip-closed`, `--force`, `--dry-run`
    - Détection automatique des entreprises déjà enrichies
    - Barre de progression et statistiques détaillées
    - Estimation des coûts avant enrichissement

  - `scores:recalculate-with-financials` - Recalcule les scores avec données financières
    - Bonus/malus basés sur profitabilité, croissance, solvabilité, liquidité
    - Mode `--dry-run` pour tester sans modifier
    - Top 10 des améliorations affichées

  - `analyze:financial-patterns` - Analyse les patterns financiers
    - Taux de profitabilité
    - Ratios moyens (solvabilité, endettement)
    - Top 10 par chiffre d'affaires
    - Top 5 secteurs NAF

- **Migrations base de données**
  - `add_pappers_fields_to_officers_and_financial_data` - Ajout champs Pappers
  - `make_fiscal_year_end_nullable_in_financial_data` - fiscal_year_end nullable

- **Documentation**
  - Section "Pappers Enrichissement Premium" dans page Documentation
  - Section "Commandes Enrichissement Pappers" avec exemples détaillés
  - Mise à jour du compteur de services (4 au lieu de 3)
  - Ajout PappersService dans liste des services Laravel
  - `PROJECT_SUMMARY.md` - Documentation complète du projet
  - `CHANGELOG.md` - Historique des versions

#### Modifié
- **Modèles Eloquent**
  - `CompanyOfficer` - Ajout champs : nationality, birth_date, address, is_active
  - `FinancialData` - Ajout champs : fiscal_year, gross_result

- **Composants React**
  - `FinancialDataCard.tsx` - Fix bug formatPercent/formatCurrency
    - Gestion correcte des valeurs string/number
    - Gestion des valeurs null/undefined
    - Prévention erreur `toFixed is not a function`

- **Page Documentation**
  - Mise à jour "Vue d'ensemble" (4 services au lieu de 3)
  - Mise à jour "Sources de données" (distinction gratuit/premium)

#### Résultats
- ✅ 482 entreprises enrichies avec succès (96.4% de succès)
- ✅ 56% d'entreprises bénéficiaires parmi les meilleures opportunités
- ✅ 68 scores améliorés après recalcul (+3 à +10 points)
- ✅ Top 5 secteurs identifiés (Construction, Restauration, Commerce, Conseil, Gros)

---

## [0.9.0] - 2025-12-10

### 📊 Système de Scoring et Opportunités

#### Ajouté
- **Page Opportunités** (`/opportunites`)
  - Tableau paginé avec filtres avancés
  - Tri par score, nom, effectifs, ville
  - Système de favoris (session-based)
  - Export CSV des opportunités
  - Filtres : search, score min/max, level, secteurs, départements, effectifs, statut santé

- **OpportunityScore Model & Migration**
  - Score 0-100 basé sur 5 critères
  - Niveau (excellent/good/medium/low)
  - Confiance du calcul
  - Détails des critères
  - Recommandation textuelle

- **OpportunitiesController**
  - `index()` - Affiche la page avec filtres
  - `list()` - API avec filtres et pagination
  - `toggleFavorite()` - Gestion favoris
  - `exportCsv()` - Export CSV avec BOM UTF-8

- **Favorite Model & Migration**
  - Système de favoris par session
  - Notes optionnelles
  - Relation avec Company

- **Commande `scores:calculate`**
  - Calcul automatique des scores M&A
  - 5 critères pondérés
  - Progression et statistiques

#### Modifié
- `app-sidebar-layout.tsx` - Ajout menu "Opportunités" avec icône Target
- `Company` model - Ajout relation `opportunityScore` et `favorites`

---

## [0.8.0] - 2025-12-09

### 🔍 Services d'Enrichissement

#### Ajouté
- **AnnuaireEntreprisesService**
  - Enrichissement via API gouvernementale gratuite
  - 100% de couverture (6,888 entreprises)
  - Données : SIREN, NAF, adresse, effectifs, dates

- **BoampService**
  - Extraction timeline procédures collectives
  - Analyse locale des annonces BODACC
  - 64% couverture (5,844 entreprises, 8,913 événements)

- **LegifranceService**
  - Détection raisons de difficultés
  - Classification par confiance
  - 64% couverture (5,830 entreprises, 4,546 raisons)

- **ProcedureTimeline Model**
- **DifficultyReason Model**
- **EnrichmentLog Model**

#### Commandes ajoutées
- `companies:enrich-annuaire`
- `companies:enrich-boamp`
- `companies:enrich-legifrance`

---

## [0.7.0] - 2025-12-08

### 📱 Interface Utilisateur

#### Ajouté
- **Page Dashboard** (`/`)
  - Métriques globales
  - Graphiques de distribution

- **Page Entreprises** (`/entreprises`)
  - Liste avec recherche et filtres
  - Pagination

- **Page Détails Entreprise** (`/entreprises/{siren}`)
  - Informations complètes
  - Timeline BODACC
  - Raisons de difficultés

- **Page Analytics** (`/analytics`)
  - Visualisations avancées

- **Page Documentation** (`/documentation`)
  - Guide complet
  - Accordéons interactifs

- **AppSidebarLayout**
  - Sidebar persistante
  - Navigation simplifiée
  - Responsive

#### Stack technique
- Laravel 12 + React 18 + Inertia.js
- TypeScript + Tailwind CSS
- shadcn/ui components
- Vite pour le build

---

## [0.6.0] - 2025-12-07

### 🏗️ Architecture et Modèles

#### Ajouté
- **Modèles Eloquent**
  - Company
  - BodaccAnnouncement
  - CompanyOfficer
  - FinancialData
  - ProcedureTimeline
  - DifficultyReason
  - EnrichmentLog

- **Migrations complètes**
  - Structure base de données
  - Relations
  - Indexes pour performance

- **Base BODACC**
  - 6,888 entreprises importées
  - Données procédures collectives

---

## [0.5.0] - 2025-12-05

### 🔧 Configuration Initiale

#### Ajouté
- Setup Laravel 12
- Configuration Docker (PHP 8.3, MySQL 5.7, Node 20)
- Configuration Inertia.js + React
- Configuration Tailwind CSS
- Setup Vite

---

## Notes de Version

### À venir (Roadmap)
- [ ] Filtres financiers sur page Opportunités
- [ ] Export PDF des fiches entreprises
- [ ] Système de notes et commentaires
- [ ] Alertes email pour nouvelles opportunités
- [ ] Comparateur d'entreprises
- [ ] Graphiques évolution financière
- [ ] Authentification multi-utilisateurs
- [ ] API REST
- [ ] Machine Learning pour prédiction succès M&A

### Convention de versioning
- **MAJOR** : Changements incompatibles avec versions précédentes
- **MINOR** : Nouvelles fonctionnalités compatibles
- **PATCH** : Corrections de bugs

---

**Légende :**
- ✅ Complété
- 🚀 En cours
- 📋 Planifié
- ❌ Abandonné
