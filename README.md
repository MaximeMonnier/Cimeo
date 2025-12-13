# M&A Platform - Analyse d'Opportunités

> Plateforme d'analyse et de scoring des entreprises en difficulté pour identifier les meilleures opportunités M&A.

[![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel)](https://laravel.com)
[![React](https://img.shields.io/badge/React-18-61DAFB?logo=react)](https://reactjs.org)
[![TypeScript](https://img.shields.io/badge/TypeScript-5-3178C6?logo=typescript)](https://www.typescriptlang.org)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind-3-38B2AC?logo=tailwind-css)](https://tailwindcss.com)

## 🎯 Vue d'ensemble

- **6,889 entreprises** en procédure collective (BODACC)
- **4,588 entreprises** avec score M&A calculé
- **10 entreprises** avec valorisation complète (3 méthodes)
- **Score M&A 0-100** basé sur 5 critères + ratios financiers
- **Analytics avancés** : Carte géographique + graphiques temporels/sectoriels

## 🚀 Démarrage rapide

```bash
# Démarrer les services Docker
docker-compose up -d

# Installer les dépendances
docker-compose exec app composer install
docker-compose exec node npm install

# Lancer les migrations
docker-compose exec app php artisan migrate

# Scanner BODACC et calculer les scores
docker-compose exec app php artisan bodacc:sync
docker-compose exec app php artisan companies:enrich-annuaire
docker-compose exec app php artisan scores:calculate

# Build frontend
docker-compose exec node npm run build

# Accéder à l'application
http://localhost:8080
```

## 📊 Fonctionnalités

### 1. Enrichissement automatique
- **BODACC** : Annonces de procédures collectives (gratuit)
- **Annuaire Entreprises** : Données INSEE/INPI (gratuit)
- **BOAMP** : Timeline des événements (gratuit)
- **Legifrance** : Raisons de difficultés (gratuit)
- **Pappers** : Finances complètes (~0.10€/entreprise)

### 2. Scoring intelligent
- 5 critères pondérés : Secteur, Taille, Stade procédure, Ancienneté, Localisation
- Ajustements financiers : Profitabilité, Croissance, Solvabilité, Liquidité
- Niveaux : Excellent (75-100), Good (60-74), Medium (40-59), Low (0-39)

### 3. Valorisation automatique (v1.3.0)
- **3 méthodes** : Multiples de CA, Actif net, Effectifs
- **Agrégation intelligente** : Moyenne pondérée multi-méthodes
- **Fourchette de prix** : Min/Médiane/Max avec niveau de confiance
- **Composant dédié** : ValuationCard avec détails par méthode

### 4. Analytics avancés (v1.3.0)
- **Carte géographique** : 96 départements français interactifs
- **Graphique temporel** : Évolution BODACC sur 6 mois
- **Graphique sectoriel** : Top 10 secteurs NAF
- **Cache 1h** : Performances optimisées

### 5. Interface complète
- **Dashboard** : Vue d'ensemble et métriques
- **Entreprises** : Liste avec recherche et filtres
- **Opportunités** : Classement par score avec **filtres avancés** (multi-select + range slider)
- **Analytics** : Visualisations interactives
- **Documentation** : Guide complet

## 🔧 Commandes principales

```bash
# Enrichissement gratuit
php artisan bodacc:sync                    # Scanner BODACC
php artisan companies:enrich-annuaire      # Enrichir avec INSEE
php artisan companies:enrich-boamp         # Timeline procédures
php artisan companies:enrich-legifrance    # Raisons difficultés

# Scoring
php artisan scores:calculate               # Calculer scores initiaux

# Enrichissement Pappers (payant)
php artisan opportunities:enrich \
  --limit=500 \
  --min-score=60 \
  --delay=500 \
  --skip-closed

# Analyse et recalcul
php artisan analyze:financial-patterns     # Analyser patterns
php artisan scores:recalculate-with-financials  # Recalculer scores
```

## 📈 Résultats actuels

**Valorisation (13 déc 2025) :**
- ✅ 4,552 entreprises traitées
- 💰 10 entreprises valorisées (0.2%)
- 📊 Confiance moyenne pour toutes
- ⚠️ Taux faible attendu : nécessite données financières Pappers

**Enrichissement Pappers (11 déc 2025) :**
- ✅ 482 entreprises enrichies (96.4% succès)
- 💰 ~48€ de crédits consommés
- ⏱️ 5 minutes de traitement
- 📊 56% bénéficiaires parmi top opportunités

**Analytics (13 déc 2025) :**
- 📍 96 départements cartographiés
- 📊 Top 10 secteurs NAF visualisés
- 📈 6 mois d'historique BODACC

## 📚 Documentation

- **Documentation complète** : `/documentation` dans l'app
- **Résumé technique** : [PROJECT_SUMMARY.md](./PROJECT_SUMMARY.md)
- **Historique** : [CHANGELOG.md](./CHANGELOG.md)

## 🏗️ Stack technique

**Backend :**
- Laravel 12
- PHP 8.3
- MySQL 5.7

**Frontend :**
- React 18 + TypeScript
- Inertia.js
- Tailwind CSS + shadcn/ui
- Vite
- Recharts (graphiques)
- React-Leaflet (cartes)
- react-select (filtres multi-select)
- rc-slider (range sliders)

**APIs :**
- Annuaire Entreprises (gratuit)
- Pappers (premium)
- BODACC (gratuit)

## 🔐 Configuration

Créer un fichier `.env` avec :

```env
# Database
DB_CONNECTION=mysql
DB_HOST=db
DB_DATABASE=laravel
DB_USERNAME=root
DB_PASSWORD=root

# APIs
INSEE_API_KEY=votre_cle
PAPPERS_API_KEY=votre_cle_pappers
```

## 🐳 Docker

```bash
# Démarrer
docker-compose up -d

# Arrêter
docker-compose down

# Logs
docker-compose logs -f app

# Shell PHP
docker-compose exec app bash

# Shell Node
docker-compose exec node sh
```

## 📝 Workflow recommandé

1. **Scan quotidien** : `bodacc:sync` via CRON
2. **Enrichissement gratuit** : Annuaire + BOAMP + Legifrance
3. **Calcul scores** : `scores:calculate`
4. **Consultation** : Page `/opportunites`
5. **Enrichissement ciblé** : Pappers sur top 500
6. **Recalcul** : `scores:recalculate-with-financials`
7. **Analyse** : `analyze:financial-patterns`

## 🎯 Cas d'usage

**Investisseur M&A :**
1. Filtre secteur Tech (NAF 62, 63)
2. Trie par score décroissant
3. Consulte finances des top 10
4. Ajoute aux favoris
5. Export CSV pour analyse

**Analyste financier :**
1. `analyze:financial-patterns`
2. Identifie secteurs porteurs
3. Compare ratios moyens
4. Produit rapport de marché

## 🔄 Prochaines étapes

**Priorités court terme :**
- [ ] Watchlist/Favoris pour suivre entreprises
- [ ] Enrichir 500 top opportunités avec Pappers (~50€)
- [ ] Recalculer valorisations (viser 10-15% taux)
- [ ] Filtres financiers sur Opportunités (CA, profitabilité)

**Moyen terme :**
- [ ] Export PDF fiches entreprises
- [ ] Système notes/commentaires par entreprise
- [ ] Alertes email nouvelles opportunités
- [ ] Comparateur d'entreprises
- [ ] Tests automatisés (PHPUnit + Jest)

**Long terme :**
- [ ] Authentification multi-utilisateurs
- [ ] Système d'abonnements
- [ ] API publique
- [ ] Marketplace M&A

## 📞 Support

- Documentation app : `/documentation`
- Email : (à configurer)
- Issues : (à configurer)

---

**Version** : 1.3.0
**Dernière mise à jour** : 13 décembre 2025
**Statut** : ✅ Production Ready - MVP Amélioré

**Nouveautés v1.3.0 :**
- 💰 Système de valorisation (3 méthodes)
- 📊 Dashboard analytics avancé
- 🗺️ Carte géographique interactive
- 🎛️ Filtres multi-select + range slider
- 📈 Graphiques temporels et sectoriels

**Licence** : Propriétaire
