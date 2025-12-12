# M&A Platform - Résumé du Projet

## 🎯 Vue d'ensemble

Plateforme d'analyse et de scoring des entreprises en difficulté pour identifier les meilleures opportunités M&A (Fusions & Acquisitions).

**État actuel :** 6,888 entreprises en base | 482 enrichies avec données financières complètes

---

## 📊 Données et Couverture

### Base de données
- **6,888 entreprises** en procédure collective (source BODACC)
- **482 entreprises** enrichies avec Pappers (données financières complètes)
- **244 opportunités excellentes** (score >= 75)
- **56% de profitabilité** parmi les meilleures opportunités

### Sources de données

#### Gratuites
1. **BODACC** - Bulletin Officiel des Annonces Civiles et Commerciales
   - Annonces de procédures collectives
   - Timeline des événements
   - 100% de couverture (6,888 entreprises)

2. **Annuaire Entreprises** (API Gouvernementale)
   - Données INSEE/INPI
   - Informations de base (SIREN, NAF, adresse, effectifs)
   - 100% de couverture

3. **BOAMP Timeline** (traitement local)
   - Extraction chronologie des procédures
   - 64% de couverture (5,844 entreprises avec événements)
   - 8,913 événements créés

4. **Legifrance** (traitement local)
   - Détection des raisons de difficultés
   - 64% de couverture (5,830 entreprises)
   - 4,546 raisons identifiées

#### Premium
5. **Pappers API** (~0.10€ par entreprise)
   - Données financières (3 derniers exercices)
   - Dirigeants et bénéficiaires effectifs
   - Ratios calculés automatiquement
   - 482 entreprises enrichies (top opportunités)

---

## 🎯 Système de Scoring

### Score d'Opportunité M&A (0-100 points)

**5 critères pondérés :**

1. **Secteur d'activité** (30 points max)
   - Tech/Digital : 28-30 points
   - Services B2B : 22-25 points
   - Industrie/Production : 18-22 points
   - Commerce : 12-18 points
   - Autres : 5-12 points

2. **Taille de l'entreprise** (25 points max)
   - 50-200 salariés : 22-25 points (taille optimale)
   - 20-50 salariés : 18-22 points
   - >200 salariés : 15-18 points
   - <20 salariés : 10-15 points

3. **Stade de la procédure** (20 points max)
   - Sauvegarde : 18-20 points (meilleur timing)
   - Redressement judiciaire : 12-15 points
   - Liquidation judiciaire : 5-10 points

4. **Ancienneté de l'entreprise** (15 points max)
   - 5-15 ans : 13-15 points (maturité optimale)
   - 3-5 ans ou 15-25 ans : 10-12 points
   - <3 ans ou >25 ans : 5-10 points

5. **Localisation géographique** (10 points max)
   - Île-de-France, Auvergne-Rhône-Alpes : 9-10 points
   - Autres régions économiques fortes : 7-8 points
   - Régions moins dynamiques : 5-6 points

### Scoring avec données financières (bonus/malus)

Après enrichissement Pappers, des ajustements sont appliqués :

**Bonus (+points) :**
- ✅ Profitabilité >5% : +5 points
- ✅ Croissance CA >10% : +5 points
- ✅ Croissance CA 5-10% : +3 points
- ✅ Solvabilité >30% : +3 points
- ✅ Liquidité >1.5 : +2 points

**Malus (-points) :**
- ❌ Endettement >70% : -5 points
- ❌ Pertes récurrentes (2 exercices) : -5 points

**Résultats du recalcul :**
- 68 entreprises améliorées (+3 à +10 points)
- 55 entreprises dégradées
- 134 inchangées

### Niveaux de score

- **Excellent** (75-100) : Opportunités prioritaires
- **Good** (60-74) : Opportunités intéressantes
- **Medium** (40-59) : Opportunités à étudier
- **Low** (0-39) : Opportunités risquées

---

## 🏗️ Architecture Technique

### Backend (Laravel 12)
- **PHP 8.3**
- **MySQL 5.7**
- **Queue system** pour traitements lourds
- **Scheduler** pour automatisation quotidienne

### Frontend (React + Inertia.js)
- **React 18** avec TypeScript
- **Inertia.js** (pont Laravel ↔ React)
- **Tailwind CSS** + shadcn/ui
- **Vite** pour le build

### Services d'intégration
```
app/Services/
├── AnnuaireEntreprisesService.php
├── BoampService.php
├── LegifranceService.php
└── PappersService.php

app/Http/Integrations/
├── AnnuaireEntreprises/
├── Bodacc/
└── Pappers/
    ├── PappersConnector.php
    └── Requests/
        └── GetCompanyRequest.php
```

### Modèles principaux
```
app/Models/
├── Company.php              # Entreprise
├── OpportunityScore.php     # Score M&A
├── FinancialData.php        # Données financières
├── CompanyOfficer.php       # Dirigeants
├── BodaccAnnouncement.php   # Annonces BODACC
├── ProcedureTimeline.php    # Timeline événements
├── DifficultyReason.php     # Raisons difficultés
└── Favorite.php             # Favoris utilisateur
```

---

## 🚀 Commandes Artisan

### Enrichissement BODACC
```bash
# Scanner les nouvelles annonces BODACC
php artisan bodacc:sync

# Enrichir avec Annuaire Entreprises
php artisan companies:enrich-annuaire

# Extraire timeline des procédures
php artisan companies:enrich-boamp

# Détecter les raisons de difficultés
php artisan companies:enrich-legifrance
```

### Scoring
```bash
# Calculer les scores d'opportunité
php artisan scores:calculate

# Recalculer avec données financières
php artisan scores:recalculate-with-financials [--dry-run]
```

### Enrichissement Pappers
```bash
# Enrichir les meilleures opportunités
php artisan opportunities:enrich \
  --limit=500 \
  --min-score=60 \
  --delay=500 \
  --skip-closed

# Options disponibles
--force           # Ré-enrichir les entreprises déjà enrichies
--dry-run         # Simulation sans enrichir
--skip-closed     # Ignorer les entreprises fermées
```

### Analyse
```bash
# Analyser les patterns financiers
php artisan analyze:financial-patterns [--min-score=75]
```

---

## 📈 Résultats de l'enrichissement Pappers

### Session du 11 décembre 2025

**Statistiques :**
- Entreprises ciblées : 500 (score >= 60)
- Entreprises enrichies : 482 (96.4% de succès)
- Échecs : 18 (données manquantes dans Pappers)
- Durée : 296 secondes (~5 minutes)
- Coût : ~482 crédits (~48€)

**Analyse financière (score >= 75) :**
- 244 entreprises analysées
- 56% bénéficiaires (137 entreprises)
- 44% déficitaires (107 entreprises)

**Top 3 par chiffre d'affaires :**
1. CL DISTRIBUTION : 46.7M€ (score 75)
2. PGD BATIMENT : 41.2M€ (score 83)
3. I 2 C INGENIERIE : 38.7M€ (score 77)

**Secteurs dominants :**
1. Construction (NAF 43) : 36 entreprises
2. Restauration (NAF 56) : 25 entreprises
3. Commerce de détail (NAF 47) : 22 entreprises
4. Conseil (NAF 70) : 18 entreprises
5. Commerce de gros (NAF 46) : 17 entreprises

**Recalcul des scores :**
- 68 entreprises améliorées (26%)
- 55 entreprises dégradées (21%)
- 134 inchangées (52%)

**Meilleure amélioration :**
- LA COURONNE NETTOYAGE SERVICES : 84 → 94 (+10 points)

---

## 📱 Pages de l'application

### `/` - Dashboard
- Vue d'ensemble des métriques
- Statistiques globales
- Graphiques de distribution

### `/entreprises` - Liste des entreprises
- Tableau paginé avec filtres
- Recherche par SIREN/nom
- Export CSV

### `/entreprises/{siren}` - Détails entreprise
- Informations complètes
- Score d'opportunité avec détails
- Timeline des événements BODACC
- Données financières (si enrichi Pappers)
- Dirigeants (si enrichi Pappers)

### `/opportunites` - Opportunités M&A
- Classement par score
- Filtres avancés :
  - Score min/max
  - Niveau (excellent/good/medium/low)
  - Secteurs NAF
  - Départements
  - Effectifs
  - Statut santé
  - Favoris uniquement
- Tri par score, nom, effectifs, ville
- Export CSV
- Favoris (session-based)

### `/analytics` - Analytics
- Visualisations et insights
- Tendances sectorielles
- Distribution géographique

### `/documentation` - Documentation
- Guide complet d'utilisation
- Liste des services d'enrichissement
- Commandes Artisan
- Explication du scoring

---

## 🔄 Workflow recommandé

### 1. Enrichissement initial
```bash
# 1. Scanner BODACC (quotidien)
php artisan bodacc:sync

# 2. Enrichir les nouvelles entreprises
php artisan companies:enrich-annuaire
php artisan companies:enrich-boamp
php artisan companies:enrich-legifrance

# 3. Calculer les scores
php artisan scores:calculate
```

### 2. Enrichissement Pappers (ponctuel)
```bash
# 1. Enrichir les top 500
php artisan opportunities:enrich --limit=500 --skip-closed

# 2. Analyser les patterns
php artisan analyze:financial-patterns

# 3. Recalculer les scores
php artisan scores:recalculate-with-financials
```

### 3. Utilisation quotidienne
1. Consulter `/opportunites` pour voir les meilleures cibles
2. Filtrer par secteur/score/localisation
3. Cliquer sur une entreprise pour voir les détails complets
4. Ajouter aux favoris les cibles intéressantes
5. Export CSV des favoris pour analyse Excel

---

## 💡 Optimisations

### Gestion des crédits API Pappers
- Détection automatique des entreprises déjà enrichies
- Option `--skip-closed` pour ignorer les entreprises fermées
- Option `--force` pour forcer le ré-enrichissement si nécessaire
- Option `--dry-run` pour simuler avant d'exécuter

### Performance
- Traitement par lots (chunk de 100)
- Retry logic avec backoff exponentiel
- Délais configurables entre requêtes
- Logs détaillés des enrichissements

### Qualité des données
- Validation des SIREN
- Gestion des données manquantes
- Calculs automatiques des ratios financiers
- Détection des incohérences

---

## 📊 Métriques clés

**Base de données :**
- 6,888 entreprises totales
- 482 avec données financières complètes
- 5,844 avec timeline de procédures
- 5,830 avec raisons identifiées
- 8,913 événements BODACC
- 4,546 raisons de difficultés

**Qualité :**
- 96.4% de succès d'enrichissement Pappers
- 56% de profitabilité parmi les top opportunités
- 26% d'amélioration de scores après enrichissement

**Couverture sectorielle :**
- 5 secteurs principaux identifiés
- Construction dominant (14.7% des top opportunités)
- Diversification satisfaisante

---

## 🔐 Configuration

### Fichier .env
```env
# Base de données
DB_CONNECTION=mysql
DB_HOST=db
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=root
DB_PASSWORD=root

# API Insee
INSEE_API_KEY=votre_cle

# API Pappers (Premium)
PAPPERS_API_KEY=votre_cle

# BODACC (optionnel)
BODACC_API_KEY=votre_cle
```

### Docker
```bash
# Démarrer les services
docker-compose up -d

# Accéder au conteneur PHP
docker-compose exec app bash

# Accéder au conteneur Node
docker-compose exec node sh
```

---

## 📝 Prochaines améliorations possibles

### Court terme
- [ ] Ajouter filtres financiers sur page Opportunités (CA, profitabilité)
- [ ] Export PDF des fiches entreprises
- [ ] Système de notes/commentaires sur les entreprises
- [ ] Alertes email pour nouvelles opportunités

### Moyen terme
- [ ] Comparateur d'entreprises (side-by-side)
- [ ] Graphiques d'évolution financière
- [ ] Système d'authentification et multi-utilisateurs
- [ ] API REST pour intégrations tierces

### Long terme
- [ ] Machine Learning pour prédiction de réussite M&A
- [ ] Intégration avec d'autres sources (Infogreffe, Societe.com)
- [ ] Module de valorisation d'entreprise
- [ ] Workflow de due diligence complet

---

## 👥 Utilisation

### Cas d'usage 1 : Investisseur M&A
1. Consulte `/opportunites` filtré par secteur Tech (NAF 62, 63)
2. Trie par score décroissant
3. Identifie 5 cibles potentielles score >= 85
4. Consulte les détails financiers (CA, profitabilité, croissance)
5. Ajoute aux favoris et exporte en CSV
6. Analyse approfondie hors plateforme

### Cas d'usage 2 : Analyste financier
1. Utilise `analyze:financial-patterns` pour comprendre le marché
2. Identifie les secteurs les plus représentés
3. Consulte les entreprises avec meilleur CA dans chaque secteur
4. Compare les ratios financiers moyens
5. Produit un rapport de marché

### Cas d'usage 3 : Veille quotidienne
1. Exécute `bodacc:sync` chaque matin (CRON)
2. Nouvelles entreprises enrichies automatiquement
3. Scores calculés automatiquement
4. Notification si nouvelle opportunité score >= 80
5. Consultation rapide de la fiche entreprise

---

## 📅 Historique

### 11 décembre 2025
- ✅ Intégration Pappers API complète
- ✅ Enrichissement de 482 entreprises avec succès
- ✅ Création commande `opportunities:enrich` avec optimisations
- ✅ Création commande `scores:recalculate-with-financials`
- ✅ Création commande `analyze:financial-patterns`
- ✅ Recalcul des scores avec données financières
- ✅ Analyse des patterns financiers
- ✅ Documentation complète mise à jour
- ✅ Fix bug FinancialDataCard (formatPercent)

### Décembre 2025 (avant le 11)
- ✅ Système de scoring d'opportunité M&A
- ✅ Enrichissement BODACC + Annuaire + BOAMP + Legifrance
- ✅ Page Opportunités avec filtres et favoris
- ✅ Dashboard Analytics
- ✅ Timeline des procédures
- ✅ Détection des raisons de difficultés

---

## 📞 Support

Pour toute question ou suggestion :
- Documentation : `/documentation` dans l'application
- Issues GitHub : (à configurer)
- Email : (à configurer)

---

**Version :** 1.0.0
**Dernière mise à jour :** 11 décembre 2025
**Statut :** Production Ready ✅
