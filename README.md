# Cimeo — Plateforme M&A : Intelligence & Scoring des Opportunités

> Automatisation de la veille M&A sur les entreprises françaises en difficulté
> et les cessions, à partir de sources publiques (BODACC, SIRENE, INPI, DECP…).

[![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel)](https://laravel.com)
[![React](https://img.shields.io/badge/React-19-61DAFB?logo=react)](https://reactjs.org)
[![TypeScript](https://img.shields.io/badge/TypeScript-5-3178C6?logo=typescript)](https://www.typescriptlang.org)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind-v4-38B2AC?logo=tailwind-css)](https://tailwindcss.com)
[![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php)](https://php.net)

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

---

## Stack technique

| Couche | Technologie |
|--------|-------------|
| Backend | Laravel 12, PHP 8.4, Saloon (HTTP client) |
| Frontend | React 19, TypeScript, Inertia.js (SPA sans API séparée) |
| UI | Shadcn/UI + Tailwind CSS v4 |
| BDD | MySQL 8.4 |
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
# Renseigner au minimum INSEE_API_KEY et DB_CONNECTION=mysql dans .env

# 2. Démarrer les services Docker
docker compose up -d

# 3. Installer les dépendances et migrer
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
docker compose exec node npm install
docker compose exec node npm run build

# 4. Lecture du BODACC, enrichissement, scoring
docker compose exec app php artisan taches:enchainer procedures
docker compose exec app php artisan enrich:annuaire
docker compose exec app php artisan scoring:calculate
docker compose exec app php artisan valuation:calculate --no-interaction
```

> Sur une base neuve, la chaîne des procédures ne crée aucune entreprise : les procédures d'un SIREN
> absent de `companies` attendent dans `rattachements_en_attente` la réécriture de l'identité
> (lot 5, #343). D'ici là, une entreprise naît de `bodacc:sync-vendeurs`, de la recherche par SIREN
> ou de la fiche `/entreprise/{siren}`.

> Tâches planifiées : `docker compose exec app php artisan schedule:list`.

---

## Pipeline de données

```
BODACC → taches:enchainer procedures (lecture, rattachement, requalification : health_status, is_target)
   → companies existantes (SIREN absents : rattachements_en_attente, lot 5) → enrichissement (Annuaire / INPI / Pappers / DECP)
   → scoring:calculate (0-100) → valuation:calculate → Interface (carte, modules)
```

---

## Documentation

| Document | Description |
|----------|-------------|
| [CLAUDE.md](CLAUDE.md) | Guide dev/IA — commandes, invariants, pièges |
| [DECISIONS.md](DECISIONS.md) | Décisions d'architecture (ADR) |
| [DEPLOY.md](DEPLOY.md) | Guide de déploiement VPS (Docker prod) |

---

**Statut** : Production — Modules Reprise + Vendeur + Cessions
**Licence** : Propriétaire
