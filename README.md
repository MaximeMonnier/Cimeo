# Cimeo — Plateforme M&A : Intelligence & Scoring des Opportunités

> Automatisation de la veille M&A sur les entreprises françaises en difficulté
> et les cessions, à partir de sources publiques (BODACC, SIRENE, INPI, DECP…).

[![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel)](https://laravel.com)
[![React](https://img.shields.io/badge/React-19-61DAFB?logo=react)](https://reactjs.org)
[![TypeScript](https://img.shields.io/badge/TypeScript-5-3178C6?logo=typescript)](https://www.typescriptlang.org)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind-v4-38B2AC?logo=tailwind-css)](https://tailwindcss.com)
[![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php)](https://php.net)

---

## Vue d'ensemble

La plateforme scanne quotidiennement les sources publiques, enrichit, score et valorise
automatiquement les entreprises, puis les expose via une interface de recherche et d'analyse.
Elle s'organise autour de **trois modules métier** et d'une **carte d'accueil** transverse :

| Module | Objectif | Source principale |
|--------|----------|-------------------|
| **Reprise** | Identifier et scorer les entreprises en procédure collective (cibles d'acquisition) | BODACC + SIRENE + enrichissement multi-sources |
| **Vendeur** | Détecter les cessions volontaires en amont via des signaux pré-cession + annonces légales + veille presse | BODACC (modifications) + JAL/Greffe + RSS presse |
| **Cessions** | Analyser le marché des cessions de fonds de commerce | BODACC A + DataInfogreffe RCS |

> La page d'accueil `/` est une **carte interactive** (`CarteController`) agrégeant 3 couches
> par département × famille NAF (Reprises / Vendeurs / Annonces). Le Dashboard est sur `/tableau-de-bord`.

### Chiffres clés (juin 2026)

| Métrique | Valeur |
|----------|--------|
| Module Reprise — entreprises en procédure (`is_target`) | **47 119** |
| Module Vendeur — entreprises avec signaux pré-cession | **184 583** |
| Scores M&A calculés | **34 453** |
| Valorisations | **23 559** |
| Annonces BODACC | **1 120 215** |
| Annonces légales (`listings`) | **333** (JAL + Greffe + Transentreprise) |
| Presse M&A (`ma_news`) | **140** articles |

---

## Stack technique

| Couche | Technologie |
|--------|-------------|
| Backend | Laravel 12, PHP 8.3, Saloon (HTTP client) |
| Frontend | React 19, TypeScript, Inertia.js (SPA sans API séparée) |
| UI | Shadcn/UI + Tailwind CSS v4 |
| BDD | MySQL 5.7 |
| Charts | Recharts + React-Leaflet |
| Infra | Docker + Docker Compose + Nginx |

**Ports locaux :**
- [http://localhost:8080](http://localhost:8080) → application
- [http://localhost:8081](http://localhost:8081) → phpMyAdmin
- [http://localhost:5173](http://localhost:5173) → Vite dev server (HMR)

---

## Démarrage rapide

### Prérequis
- Docker + Docker Compose
- Clé API INSEE (gratuit — [api.insee.fr](https://api.insee.fr))
- Clé API Pappers (optionnel, payant — [pappers.fr/api](https://www.pappers.fr/api))
- Clé API Anthropic (optionnel — extraction entités Presse M&A)

### Installation

```bash
# 1. Configurer l'environnement
cp .env.example .env
# Renseigner au minimum INSEE_API_KEY dans .env

# 2. Démarrer les services Docker
docker-compose up -d

# 3. Installer les dépendances et migrer
docker-compose exec app composer install
docker-compose exec app php artisan migrate
docker-compose exec app npm install
docker-compose exec app npm run build

# 4. Premier scan + enrichissement + scoring
docker-compose exec app php artisan bodacc:scan
docker-compose exec app php artisan enrich:annuaire
docker-compose exec app php artisan scoring:calculate
docker-compose exec app php artisan valuation:calculate --no-interaction
```

> La liste complète des commandes Artisan et des crons est documentée dans
> [CLAUDE.md §7](CLAUDE.md) (source de vérité, tenue à jour).

---

## Pipeline de données

```
BODACC → BodaccScanner → CompanySynchronizer (SIRENE) → CompanyQualifier (health_status)
   → companies → enrichissement (Annuaire / Legifrance / INPI / Pappers / DECP)
   → scoring:calculate (0-100) → valuation:calculate → Interface (carte, modules)
```

Détail du flux, de la logique de scoring (5 critères / 100) et de valorisation (3 méthodes
+ bonus marchés publics) : [CLAUDE.md §3-4](CLAUDE.md).

---

## Documentation

| Document | Description |
|----------|-------------|
| [CLAUDE.md](CLAUDE.md) | Guide d'onboarding dev/IA — point d'entrée, commandes, crons, état du projet |
| [PATTERNS.md](PATTERNS.md) | Conventions d'architecture obligatoires (Repository, Service, Saloon, Inertia, SQL) |
| [DECISIONS.md](DECISIONS.md) | Décisions d'architecture (ADR) |
| [OPTIMISATION.md](OPTIMISATION.md) | Méthode et backlog d'optimisation des temps de chargement |
| [REPRISE.md](REPRISE.md) · [VENTE.md](VENTE.md) · [SCRAPPING.md](SCRAPPING.md) | Feuilles de route d'enrichissement par module |
| [ÉTUDE.md](ÉTUDE.md) | Étude des sources de données payantes (ROI) |
| [DEPLOY.md](DEPLOY.md) | Guide de déploiement VPS (Docker prod) |
| `/guide` dans l'app | Documentation utilisateur intégrée |

---

**Statut** : Production — Modules Reprise + Vendeur + Cessions
**Licence** : Propriétaire
