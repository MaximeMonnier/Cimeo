# Contexte du Projet M-A

## Architecture

### Frontend (React + Inertia.js)

#### Types TypeScript
- **vite-env.d.ts**: Déclarations TypeScript pour Vite
  - Interface `ImportMetaEnv` pour les variables d'environnement (VITE_APP_NAME)
  - Extension de `ImportMeta` avec support pour `glob()`

#### Pages
- **Dashboard.tsx**: Page de tableau de bord principal
  - Composant React simple
  - Localisation: `resources/js/pages/Dashboard.tsx`

#### Application
- **app.tsx**: Point d'entrée de l'application Inertia.js
  - Configuration Inertia avec React
  - Fonction `initializeTheme()`: Initialise le thème dark/light depuis localStorage
  - Résolution automatique des composants de page via `laravel-vite-plugin`

### Backend (Laravel)

#### Routes
- **company.php**: Routes liées aux entreprises
  - `GET /entreprise/{siren}`: Affichage des informations d'une entreprise
  - `POST /companies/{siren}/sync`: Synchronisation des données d'entreprise

#### Architecture Backend
- **DTOs, Services, Agrégateur**: Architecture pour les appels API
- **Caching**: Mise en cache des requêtes API
- **Job**: Enregistrement automatique des données

## Technologies
- Laravel (Backend)
- React (Frontend)
- Inertia.js (Bridge Laravel-React)
- TypeScript
- Vite (Build tool)
- Docker

## Fonctionnalités Récentes
- Système de thème dark/light
- Tracking des métriques d'utilisation d'entreprises (SIREN)
- Synchronisation des données d'entreprises
- Architecture DTO/Services pour les API externes
