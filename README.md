# Plateforme M&A — Intelligence & Scoring des Opportunités

> Automatisation complète de la veille M&A sur les entreprises françaises en difficulté et les cessions de fonds de commerce.

[![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel)](https://laravel.com)
[![React](https://img.shields.io/badge/React-19-61DAFB?logo=react)](https://reactjs.org)
[![TypeScript](https://img.shields.io/badge/TypeScript-5-3178C6?logo=typescript)](https://www.typescriptlang.org)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind-v4-38B2AC?logo=tailwind-css)](https://tailwindcss.com)
[![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php)](https://php.net)

---

## Vue d'ensemble

La plateforme se compose de **deux modules complémentaires** :

| Module | Objectif | Source principale |
|--------|----------|-------------------|
| **Module Reprise** | Identifier et scorer les entreprises en procédure collective (cibles d'acquisition) | BODACC + SIRENE + enrichissement multi-sources |
| **Module Cessions** | Analyser le marché des cessions de fonds de commerce et réconcilier avec la référence Altares | BODACC A + DataInfogreffe RCS |

### Chiffres clés (mars 2026)

| Métrique | Valeur |
|----------|--------|
| Entreprises en base | **6 889** |
| Cibles M&A (is_target) | **~5 000** |
| Scores M&A calculés | **4 588** (66,6 %) |
| Valorisations | **2 347** (51,1 % des scorées) |
| Opportunités excellentes (≥ 75) | **430** |
| Opportunités bonnes (60-74) | **1 546** |
| Score moyen | **60,4 / 100** |
| Données cessions 2025 | **~31 700** (cible Altares) |

---

## Démarrage rapide

### Prérequis
- Docker + Docker Compose
- Clé API INSEE (gratuit — [api.insee.fr](https://api.insee.fr))
- Clé API Pappers (optionnel, payant — [pappers.fr/api](https://www.pappers.fr/api))

### Installation

```bash
# 1. Cloner et configurer l'environnement
cp .env.example .env
# Renseigner INSEE_API_KEY et PAPPERS_API_KEY dans .env

# 2. Démarrer les services Docker
docker-compose up -d

# 3. Installer les dépendances
docker-compose exec app composer install
docker-compose exec app php artisan migrate
docker-compose exec app npm install
docker-compose exec app npm run build

# 4. Premier scan BODACC (7 derniers jours)
docker-compose exec app php artisan bodacc:scan

# 5. Enrichissement gratuit
docker-compose exec app php artisan enrich:annuaire
docker-compose exec app php artisan enrich:legifrance
docker-compose exec app php artisan enrich:boamp

# 6. Calcul des scores et valorisations
docker-compose exec app php artisan scoring:calculate
docker-compose exec app php artisan valuation:calculate
```

**Accès :**
- Application : [http://localhost:8080](http://localhost:8080)
- phpMyAdmin : [http://localhost:8081](http://localhost:8081)
- Vite HMR (dev) : [http://localhost:5173](http://localhost:5173)

---

## Fonctionnalités

### Module Reprise

#### Pipeline de données automatisé

```
BODACC (scan quotidien)
    ↓ extraction SIREN
INSEE / SIRENE
    ↓ identité légale, NAF, effectifs
Qualification → health_status (liquidation / redressement / sauvegarde)
    ↓
Enrichissement (Annuaire + Legifrance + BOAMP + INPI + Pappers)
    ↓
Scoring M&A 0-100 (5 critères)
    ↓
Valorisation automatique (3 méthodes)
```

#### Scoring M&A — 5 critères (100 points)

| Critère | Max | Logique |
|---------|-----|---------|
| Attractivité secteur (NAF) | 30 | Tech/IT = 28-30 pts ; Commerce = 18-20 pts |
| Santé de l'entreprise | 25 | Redressement = 25 pts ; Liquidation = 12 pts |
| Taille (effectifs) | 20 | Sweet spot 10-20 employés = 20 pts |
| Fraîcheur (procédure) | 15 | < 3 mois = 15 pts ; > 3 ans = 4 pts |
| Gravité des difficultés | 10 | 0 raison = 10 pts ; pénalité insolvabilité/fraude |

**Niveaux :** Excellent (≥ 75) / Bon (60-74) / Moyen (40-59) / Faible (< 40)

#### Valorisation automatique — 3 méthodes

| Méthode | Condition | Coefficient liquidation |
|---------|-----------|------------------------|
| Multiples effectifs | Toujours (si effectifs > 0) | × 0,20 |
| Multiples CA | Si données Pappers disponibles | × 0,20 |
| Patrimoniale (bilan) | Si bilan complet Pappers | × 0,30 |

Résultat = moyenne pondérée → fourchette **Min / Médiane / Max** + niveau de confiance

#### Pages disponibles

| Page | Description |
|------|-------------|
| **Dashboard** | KPIs globaux + top 10 opportunités + activité récente |
| **Entreprises** | Liste avec 10+ filtres, tri, favoris, export CSV |
| **Fiche entreprise** | 7 blocs : score, valorisation, dirigeants, financiers, raisons difficulté, timeline, annonces BODACC |
| **Analytics** | Carte France interactive + distribution scores + top secteurs + évolution 6 mois |
| **Guide** | Documentation intégrée (2 onglets) |
| **Présentation** | Landing page marketing |

---

### Module Cessions

Analyse du marché des cessions de fonds de commerce avec réconciliation vs la **référence Altares** (31 700 transactions/an).

#### Pages disponibles

| Page | Description |
|------|-------------|
| **Dashboard** | KPIs temps réel + monitoring jobs de scan (auto-refresh 30s) + graphique mensuel |
| **Entreprises** | Table fusionnée BODACC + RCS avec 8+ filtres, export CSV |
| **Comparaison** | Réconciliation vs Altares (2024 vs 2025) + décomposition par sous-type + tendance mensuelle |
| **Analyse sectorielle** | Distribution par famille NAF + carte géographique + évolution mensuelle |
| **Import CSV** | Import RCS avec validation, suivi temps réel, rollback possible |
| **Guide** | Documentation du module |

#### Sources de données Module Cessions

- **BODACC A** : Cessions de fonds, modifications, radiations
- **DataInfogreffe (RCS)** : Changements de gérance 2025
- **INPI** : Enrichissement actes de cession + bilans PDF

---

## Architecture Technique

### Stack

| Couche | Technologie |
|--------|-------------|
| Backend | Laravel 12, PHP 8.3, Saloon (HTTP client) |
| Frontend | React 19, TypeScript, Inertia.js |
| UI | Shadcn/UI + Tailwind CSS v4 |
| BDD | MySQL 5.7 |
| Charts | Recharts + React-Leaflet |
| Filtres | react-select + rc-slider |
| Infra | Docker + Docker Compose + Nginx |

### Pattern Service Layer (Backend)

```
Controller → Service (métier) → Connector Saloon (API) → DTO → Repository → Model Eloquent
```

- **Services** : logique métier pure, jamais dans les Controllers
- **DTOs** : typage fort entre services (`CompanyDto`, `ValuationResult`, `OpportunityScoreDto`)
- **Connecteurs Saloon** : un par API externe, rate limit automatique
- **Repository** : requêtes complexes centralisées (`CompanyRepository`)
- **Jobs asynchrones** : scan BODACC, import CSV, sync SIRENE

### Structure des dossiers clés

```
app/
├── Console/Commands/       # 13 commandes Artisan
├── Http/
│   ├── Controllers/        # Company/, Bodacc/, INSEE/, Inpi/, ModuleCessions/, Settings/
│   └── Integrations/       # Connecteurs Saloon (INSEE, BODACC, Annuaire, Pappers)
├── Services/               # Bodacc/, Company/, INSEE/, Scoring/, Valuation/
│   └── Scoring/Criteria/   # 5 critères (SectorCriterion, HealthCriterion, etc.)
├── Models/                 # 19 modèles Eloquent
└── Repository/             # CompanyRepository

resources/js/
├── pages/                  # 7 pages Reprise + 6 pages ModuleCessions/
├── components/             # ui/, common/, analytics/, company/, dashboard/, entreprise-details/, entreprises/, module-cessions/
├── hooks/                  # use-debounce, use-paginated-fetch, use-mobile
└── layouts/                # app-sidebar-layout.tsx (sidebar dual-module)
```

### Frontend — Pattern Inertia.js

Pas d'API REST séparée : les données arrivent directement en **props** depuis Laravel.

```typescript
// Controller Laravel
return Inertia::render('Dashboard', ['stats' => $stats]);

// Page React
export default function Dashboard({ stats }: Props) { ... }
```

**Exception :** les données d'enrichissement se chargent en `useEffect` côté client (endpoint `/api/companies/{id}/enrichment`).

---

## Commandes Artisan

```bash
# Scan BODACC
php artisan bodacc:scan                    # 7 derniers jours (défaut)
php artisan bodacc:scan --days=14
php artisan bodacc:scan --deep             # 30 jours
php artisan bodacc:scan-year               # Scan sur une année complète

# Enrichissement (gratuit)
php artisan enrich:annuaire
php artisan enrich:legifrance
php artisan enrich:boamp
php artisan enrich:bodacc-sirene
php artisan enrich:inpi

# Enrichissement Pappers (payant ~0,10€/appel)
php artisan opportunities:enrich --limit=500 --min-score=60 --delay=500 --skip-closed

# Scoring & Valorisation
php artisan scoring:calculate
php artisan valuation:calculate
php artisan scores:recalculate-with-financials   # Après enrichissement Pappers

# Analyse
php artisan analyze:financial-patterns
```

### Crons configurés

| Tâche | Fréquence |
|-------|-----------|
| Scan BODACC | Quotidien à 11h |
| Enrichissement Annuaire | Toutes les 4h |
| Autres enrichissements | Quotidien |

```bash
# Vérifier les crons
docker-compose exec app php artisan schedule:list

# Logs
docker-compose logs -f
```

---

## Sources de Données

| Source | Données | Coût | Statut |
|--------|---------|------|--------|
| BODACC | Procédures collectives + cessions de fonds | Gratuit | ✅ Production |
| SIRENE (INSEE) | Identité légale, NAF, effectifs | Gratuit | ✅ Production |
| Annuaire Entreprises | Adresse, effectifs (fallback) | Gratuit | ✅ Production |
| Legifrance | Raisons de difficulté (texte juridique) | Gratuit | ✅ Production |
| BOAMP | Timeline événements de procédure | Gratuit | ✅ Production |
| INPI | Brevets, marques, actes de cession | Gratuit | ✅ Production |
| DataInfogreffe (RCS) | Changements de gérance 2025 | Variable | ✅ Production |
| Pappers | Financiers (CA, bilan) + dirigeants | ~0,10€/appel | ⏳ Partiel (482 enrichies) |

**Rate limits gérés automatiquement :**
- SIRENE : 500ms + pause 60s si erreur 429
- BODACC : 200ms
- Annuaire Entreprises : 300ms
- Pappers / autres : 1s

---

## Configuration

```env
# Base de données
DB_CONNECTION=mysql
DB_HOST=db
DB_DATABASE=laravel
DB_USERNAME=root
DB_PASSWORD=root

# APIs
INSEE_API_KEY=       # Gratuit — api.insee.fr
PAPPERS_API_KEY=     # Payant — pappers.fr/api
```

---

## Docker

```bash
docker-compose up -d        # Démarrer
docker-compose down         # Arrêter
docker-compose logs -f app  # Logs application
docker-compose exec app bash         # Shell PHP
docker-compose exec app php artisan tinker  # REPL Laravel
```

---

## Workflow Recommandé

```
1. bodacc:scan           → Récupérer les nouvelles annonces
2. enrich:annuaire       → Enrichir adresses + effectifs
3. enrich:legifrance     → Raisons de difficulté
4. enrich:boamp          → Timeline procédures
5. enrich:inpi           → Brevets et marques
6. scoring:calculate     → Calculer les scores M&A
7. valuation:calculate   → Estimer les valorisations
8. [optionnel] opportunities:enrich  → Enrichir Pappers (payant)
9. [optionnel] scores:recalculate-with-financials
```

---

## Roadmap

### Réalisé
- [x] Module Cessions complet (6 pages, réconciliation Altares, import CSV)
- [x] Enrichissement INPI (brevets, marques)
- [x] Migration TypeScript complète (.jsx → .tsx)
- [x] Architecture composants refactorisée
- [x] Sidebar dual-module (Reprise + Cession)
- [x] Authentification Fortify configurée

### Court terme
- [ ] Watchlist/Favoris persistants (BDD, pas cookie)
- [ ] Enrichissement Pappers top 500 (~50€, couverture valorisation → 80%+)
- [ ] Filtres financiers sur Opportunités (CA, profitabilité)

### Moyen terme
- [ ] Export PDF fiche entreprise
- [ ] Alertes email nouvelles opportunités
- [ ] Tests automatisés (PHPUnit + Jest)

### Long terme — Phase Marketplace
- [ ] Authentification multi-utilisateurs
- [ ] Abonnements (freemium → pro → enterprise)
- [ ] Messagerie + NDA entre vendeur et acheteur
- [ ] Data room sécurisée
- [ ] API publique pour cabinets M&A

---

## Documentation

| Document | Description |
|----------|-------------|
| [RESUMER.md](./RESUMER.md) | Résumé stratégique & fonctionnel complet (cahier des charges) |
| [CLAUDE.md](./CLAUDE.md) | Guide d'onboarding développeur / IA |
| [app/CLAUDE.md](./app/CLAUDE.md) | Architecture backend détaillée |
| [resources/CLAUDE.md](./resources/CLAUDE.md) | Architecture frontend détaillée |
| `/guide` dans l'app | Documentation utilisateur intégrée |

---

**Version** : post-v1.3.1 — Mars 2026
**Statut** : Production Ready — Dual Module (Reprise + Cessions)
**Licence** : Propriétaire
