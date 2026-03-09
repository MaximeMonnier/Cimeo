# RESUMER.md — Plateforme M&A : Résumé Stratégique & Fonctionnel

> Document destiné à alimenter un cahier des charges.
> Décrit la vision, les objectifs, les fonctionnalités, l'architecture et le potentiel de la plateforme.

---

## 1. Vision & Problème Résolu

### Le contexte

Chaque année en France, plus de **35 000 entreprises** entrent en procédure collective (liquidation judiciaire, redressement judiciaire, sauvegarde). Ce flux représente un marché M&A considérable : des actifs sous-valorisés, des fonds de commerce à reprendre, des équipes qualifiées disponibles.

Parallèlement, **30 000+ cessions de fonds de commerce** sont publiées annuellement au BODACC (Bulletin Officiel des Annonces Civiles et Commerciales), représentant autant de transactions potentielles pour les investisseurs, repreneurs et cabinets M&A.

### Le problème

Ces opportunités sont **dispersées dans des sources publiques difficiles à exploiter manuellement** :

- Le BODACC publie des centaines d'annonces par jour en format non structuré
- Les données légales (SIRENE, Legifrance, BOAMP) nécessitent des croisements complexes
- Il n'existe pas d'outil unifié pour **qualifier, scorer et valoriser** ces cibles automatiquement
- Les acteurs M&A passent des heures à faire ce travail manuellement, sans exhaustivité

### La solution

Une plateforme SaaS qui **automatise intégralement la veille, la qualification et le scoring des opportunités M&A** en France :

1. **Scan automatique quotidien** du BODACC (procédures collectives + cessions de fonds)
2. **Enrichissement multi-sources** : INSEE, Legifrance, BOAMP, INPI, Pappers
3. **Scoring M&A propriétaire** (0-100) basé sur 5 critères métier
4. **Estimation de valorisation automatique** (3 méthodes combinées)
5. **Interface de recherche, filtrage, analyse et export** pour les professionnels

---

## 2. Modules de la Plateforme

La plateforme est organisée en **deux modules complémentaires**, accessibles via une sidebar dual-module :

### Module Reprise (Acquisition de cibles en difficulté)

Identifie et qualifie les entreprises en procédure collective comme opportunités d'acquisition.

### Module Cessions (Détection des cessions de fonds de commerce)

Analyse le marché des cessions de fonds de commerce publiées au BODACC, avec réconciliation par rapport aux données Altares de référence.

---

## 3. Description Fonctionnelle Détaillée

### 3.1 Module Reprise

#### Pipeline de données automatisé

```
BODACC (scan quotidien)
    ↓ extraction des SIREN
INSEE / SIRENE
    ↓ identité légale, NAF, effectifs
Qualification (health_status)
    ↓ liquidation / redressement / sauvegarde
Enrichissement
    ├── Annuaire Entreprises → adresse, effectifs
    ├── Legifrance → raisons de difficulté
    ├── BOAMP → timeline procédure
    ├── INPI → brevets, marques
    └── Pappers (premium) → financiers, dirigeants
Scoring M&A (0-100)
    ↓
Valorisation (3 méthodes)
    ↓
Interface utilisateur
```

#### Dashboard

- **KPIs globaux** : total entreprises, cibles identifiées, scores calculés, valorisations, liquidations
- **Top 10 opportunités** par score (lien vers fiche détaillée)
- **Activité récente** : derniers scans BODACC avec volume d'annonces
- Données mises en cache (30 min) pour des performances optimales

#### Liste des Entreprises (Entreprises.tsx)

**Recherche et filtres :**
- Recherche texte libre (nom, SIREN, ville) avec debounce 300ms
- Filtre par plage de score (slider 0-100)
- Filtre par niveau d'opportunité (excellent / bon / moyen / faible)
- Filtre par secteur NAF (multi-sélection)
- Filtre par département (code postal, multi-sélection)
- Filtre par tranche d'effectifs
- Filtre par statut de santé (liquidation, redressement, etc.)
- Filtre par fourchette de valorisation
- Toggle "a une valorisation" / "favoris uniquement"

**Tri :** par score, par valorisation médiane, par nom, par effectifs, par ville

**Actions :**
- Ajouter / retirer des favoris (persistance 1 an via cookie)
- Voir la fiche détaillée
- **Export CSV** de la liste filtrée (compatible Excel, UTF-8 BOM, séparateur `;`)

**Colonnes CSV export :** SIREN, Nom, Ville, Code postal, Code NAF, Activité, Effectifs, Score, Niveau, Confiance, Statut de santé, Date création, Valorisation min/médiane/max (€)

#### Fiche Entreprise (EntrepriseDetails.tsx)

7 blocs d'information :

| Bloc | Données | Source |
|------|---------|--------|
| Statut de santé | Procédure, date, badge "Cible identifiée" | BODACC + Qualification |
| Informations légales | SIREN, activité, effectifs, adresse, date création, forme juridique | INSEE + Annuaire |
| Score M&A | Score 0-100, niveau, confiance, détail des 5 critères, recommandation personnalisée | Scoring interne |
| Valorisation | Fourchette min/médiane/max, méthodes utilisées, confiance, contexte | Valorisation interne |
| Dirigeants | Noms, titres, fonctions | Pappers |
| Données financières | CA, résultat, EBITDA, ratios | Pappers |
| Raisons de difficulté | Texte + niveau de gravité | Legifrance |
| Timeline procédure | Événements datés de la procédure | BOAMP |
| Annonces BODACC | Historique chronologique complet | BODACC |

Les données d'enrichissement se chargent de façon asynchrone (client-side) pour un affichage rapide.

#### Scoring M&A — Modèle à 5 Critères (0-100 points)

| Critère | Max | Logique |
|---------|-----|---------|
| **Attractivité secteur** (NAF) | 30 pts | Tech/IT (62-63) = 28-30 ; Conseil (70) = 25 ; Commerce (46-47) = 18-20 ; Industrie = 20-22 ; Restauration = 12 |
| **Santé de l'entreprise** | 25 pts | Redressement = 25 (récupérable) ; Liquidation = 12 (actifs uniquement) ; Saine = 25 |
| **Taille** (effectifs) | 20 pts | Sweet spot 10-20 employés = 20 ; TPE (1-5) = 12 ; Grande PME (>250) = 8 |
| **Fraîcheur** (procédure) | 15 pts | < 3 mois = 15 ; < 1 an = 12 ; 1-2 ans = 8-10 ; > 3 ans = 4 |
| **Gravité des difficultés** | 10 pts | 0 raison = 10 ; pénalité si insolvabilité / fraude / défaillance dirigeant |

**Niveaux de score :**
- **Excellent** (≥ 75) : Cible prioritaire, potentiel maximum
- **Bon** (60-74) : Opportunité intéressante, analyse approfondie recommandée
- **Moyen** (40-59) : Viable avec risques identifiés
- **Faible** (< 40) : Risques significatifs

**Confiance du score :** Haute (4+ sources), Moyenne (3 sources), Faible (< 3 sources)

Chaque score inclut une **recommandation personnalisée générée automatiquement** (texte contextuel selon le niveau, les forces/faiblesses, le type de procédure).

#### Valorisation Automatique — 3 Méthodes

| Méthode | Condition | Coefficient santé |
|---------|-----------|------------------|
| **Multiples d'effectifs** | Toujours (si effectifs > 0) | Liquidation : 0,20 / Redressement : 0,50 / Saine : 1,0 |
| **Multiples de CA** | Si données Pappers disponibles | Liquidation : 0,20 / Redressement : 0,50 |
| **Patrimoniale** (bilan) | Si bilan complet Pappers | Liquidation : 0,30 / Saine : 1,0 |

Résultat = moyenne pondérée → fourchette **Min / Médiane / Max** + niveau de confiance + explication contextuelle.

Garde-fous : valorisation max plafonnée à 500 M€, effectifs max 10 000.

#### Analytics (Analytics.tsx)

- **Distribution des scores** : histogramme par tranches (0-39, 40-49, ..., 90-100)
- **Distribution de la confiance** : répartition haute/moyenne/faible
- **Top secteurs** par volume d'opportunités et score moyen
- **Top départements** par volume et score moyen
- **Carte de France interactive** (React-Leaflet) : cercles par département, taille = volume, couleur = score moyen
- **Timeline 6 mois** : évolution mensuelle du volume d'annonces BODACC

---

### 3.2 Module Cessions

Dédié à l'analyse du marché des **cessions de fonds de commerce** publiées au BODACC, avec réconciliation vs la référence Altares (standard de marché).

#### Sources de données

| Source | Données | Volume |
|--------|---------|--------|
| BODACC A | Cessions de fonds, modifications, radiations | ~30 000/an |
| DataInfogreffe (RCS) | Changements de gérance, dissolutions, liquidations 2025 | Variable |

#### Dashboard Cessions (ModuleCessions/Dashboard.tsx)

**KPIs en temps réel :**
- Total détecté (BODACC + RCS)
- Cessions de fonds
- Modifications
- Radiations
- Changements RCS 2025
- Taux d'enrichissement SIRENE (%)
- Taux d'enrichissement INPI (%)

**Monitoring des jobs de scan :**
- Barre de progression par job (scan_year, type_annonce)
- Dernière page traitée / total pages
- Statut : en attente / en cours / terminé / échoué
- Auto-refresh toutes les 30 secondes si des jobs sont en cours

**Graphique mensuel :**
- Répartition mensuelle : cessions / modifications / radiations (barres empilées)

#### Liste des Entreprises Cessions (ModuleCessions/Entreprises.tsx)

**Données fusionnées (BODACC + RCS) :**
- Requête union normalisée entre `bodacc_scan_2025` et `rcs_changes_2025`
- Identification de la source pour chaque ligne

**Filtres disponibles :**
- Année (2024 / 2025)
- Type d'annonce (BODACC A, BODACC B modif, BODACC B radiation, RCS)
- Sous-type (cession_fonds, modification, radiation)
- Plage de dates (mois par mois : YYYY-MM)
- Code postal (préfixe département 2 chiffres)
- Code NAF (matching LIKE)
- Tranche d'effectifs
- Forme juridique (SARL / EURL / SAS / EI / Autres)
- Toggle "enrichi INPI uniquement"

**Export CSV** : SIREN, raison sociale, flags d'enrichissement, source

#### Réconciliation Altares (ModuleCessions/Comparaison.tsx)

Permet de **valider la complétude du scan** par rapport à la référence de marché Altares.

**Analyses disponibles :**

1. **Comparaison annuelle 2024 vs 2025**
   - Références Altares : 31 703 (2024) / 31 700 (2025)
   - Écart absolu et % par rapport à la référence
   - Évolution % entre les deux années
   - Avertissement "année partielle" si scan incomplet

2. **Réconciliation filtrée**
   - Total brut vs total ajusté après filtres
   - Décomposition par sous-type avec % (annulation, rectificatif, annonce normale)
   - Taux d'enrichissement INPI

3. **Tendance mensuelle** : 2024 vs 2025 côte à côte

4. **Comparaison sectorielle** : familles NAF (Commerce, RH, Construction, Tech, Services, Éducation-Santé, Transport-Logistique)

#### Analyse Sectorielle (ModuleCessions/AnalyseSectorielle.tsx)

- Distribution par famille sectorielle (NAF)
- Volume, %, taux d'enrichissement INPI, capital moyen par famille
- Top département par famille
- Variation mensuelle vs mois précédent
- Évolution mensuelle par secteur (graphique en aire / lignes)
- Carte géographique des transactions par département

**Filtres :** période, type d'acte (apport / location-gérance / vente), département, familles sectorielles

#### Import CSV RCS (ModuleCessions/CsvImport.tsx)

- **Analyse pré-import** : détection automatique du séparateur, jusqu'à 200 Mo
- **Mapping flexible** des colonnes (SIREN, raison_sociale, type_changement, date_changement, etc.)
- **Validation** : format SIREN (9 chiffres), dates (2025 uniquement), types de signaux
- **Détection des doublons** avant insertion
- **Traitement asynchrone** avec suivi de progression en temps réel
- **Rollback possible** : annulation d'un import avec suppression des enregistrements

---

## 4. Architecture Technique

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

### Architecture Backend (Pattern Service Layer)

```
Controller (HTTP) → Service (métier) → Connector Saloon (API) → DTO → Repository → Model Eloquent
```

- **Services** : logique métier pure, jamais dans les Controllers
- **DTOs** : typage fort entre services (CompanyDto, InseeDto, BodaccDto, ValuationResult)
- **Connecteurs Saloon** : un par API externe, avec rate limit automatique
- **Repository** : requêtes complexes centralisées (CompanyRepository)
- **Jobs asynchrones** : ScanBodaccProceduresJob, ProcessCsvImportJob, SyncCompanyJob
- **Cache** : Laravel Cache (TTL 5-60 min selon la criticité)

### Architecture Frontend (Inertia.js)

Pas d'API REST séparée : les données arrivent **directement en props** via Inertia.js.

```
Controller Laravel
    ↓ Inertia::render('PageName', ['data' => $data])
Page React (.tsx)
    ↓ function Page({ data }: Props) { ... }
Rendu React
```

**Exception** : les données d'enrichissement se chargent côté client via `useEffect` (données volumineuses et optionnelles).

**Hooks personnalisés :**
- `useDebounce` : debounce générique (300ms)
- `usePaginatedFetch` : fetch paginé avec gestion des race conditions
- `useIsMobile` : détection viewport < 768px

### Modèle de Données Principal

```
Company (hub central)
├── OpportunityScore (HasOne)      → Score 0-100 + niveau + confiance + détail critères
├── CompanyValuation (HasOne)      → Fourchette min/médiane/max + méthodes + confiance
├── FinancialData (HasMany)        → CA, résultat, EBITDA, bilan (Pappers)
├── CompanyOfficer (HasMany)       → Dirigeants (Pappers)
├── DifficultyReason (HasMany)     → Raisons de difficulté (Legifrance)
├── ProcedureTimeline (HasMany)    → Timeline événements (BOAMP)
├── BodaccAnnouncement (HasMany)   → Annonces brutes BODACC
├── CompanyDocument (HasMany)      → Documents liés
├── Favorite (HasMany)             → Favoris utilisateurs
└── EnrichmentLog (HasMany)        → Audit trail enrichissements
```

**Modèles Module Cessions :** `BodaccScan2025`, `RcsChange2025`, `CsvImport`, `BodaccScanJob`, `ScanHistory`, `DataCoverageStat`

---

## 5. Sources de Données

| Source | Usage | Coût | Disponibilité |
|--------|-------|------|---------------|
| BODACC | Procédures collectives + cessions de fonds | Gratuit | ✅ Production |
| SIRENE (INSEE) | Identité légale, NAF, effectifs | Gratuit | ✅ Production |
| Annuaire Entreprises | Adresse, effectifs (fallback) | Gratuit | ✅ Production |
| Legifrance | Raisons de difficulté (texte juridique) | Gratuit | ✅ Production |
| BOAMP | Timeline événements de procédure | Gratuit | ✅ Production |
| INPI | Brevets, marques, bilans PDF | Gratuit | ✅ Production |
| Pappers | Financiers (CA, bilan) + dirigeants | ~0,10 €/appel | ⏳ Partiel (~482 entreprises) |
| DataInfogreffe (RCS) | Changements gestion 2025 | Variable | ✅ Production |

**Rate limits gérés automatiquement :**
- SIRENE : 500ms entre appels (pause 60s si erreur 429)
- Annuaire Entreprises : 300ms entre appels
- BODACC : 200ms entre appels
- Pappers / Autres : 1s entre appels

---

## 6. État Actuel de la Base de Données

| Métrique | Valeur |
|----------|--------|
| Entreprises en base (Module Reprise) | 6 889 |
| Cibles M&A (is_target = true) | ~5 000 |
| Scores calculés | 4 588 (66,6 %) |
| Valorisations calculées | 2 347 (51,1 % des scorées) |
| Opportunités excellentes (≥ 75) | 430 |
| Opportunités bonnes (60-74) | 1 546 |
| Liquidations | 3 862 |
| Score moyen | 60,4 / 100 |
| Données Module Cessions 2025 | ~31 700 (cible Altares) |
| Budget Pappers restant | ~552 € |

---

## 7. Commandes d'Exploitation

```bash
# Infrastructure
docker-compose up -d                  # Démarrer l'application

# Acquisition de données
php artisan bodacc:scan               # Scan BODACC 7 jours
php artisan bodacc:scan-year          # Scan BODACC sur une année complète

# Enrichissement (gratuit)
php artisan enrich:annuaire
php artisan enrich:legifrance
php artisan enrich:boamp
php artisan enrich:bodacc-sirene
php artisan enrich:bodacc-inpi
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

**Crons configurés :**
- Scan BODACC : quotidien à 11h
- Enrichissement Annuaire : toutes les 4h
- Autres enrichissements : quotidien

---

## 8. Roadmap & Potentiel

### Réalisé (v1.3.1 → actuel)
- [x] Module Cessions complet (6 pages, réconciliation Altares, import CSV)
- [x] Migration TypeScript complète (toutes les pages en .tsx)
- [x] Enrichissement INPI (brevets, marques)
- [x] Architecture composants refactorisée (analytics, company, dashboard, etc.)
- [x] Hooks personnalisés (useDebounce, usePaginatedFetch, useIsMobile)
- [x] Sidebar dual-module (Module Reprise + Module Cession)
- [x] Authentification Fortify configurée

### Court terme (Quick Wins)
- [ ] **Watchlist/Favoris persistants** (BDD, pas cookie) — skeleton déjà en place
- [ ] **Enrichissement Pappers top 500** (~50€ budget, couverture valorisation → 80%+)
- [ ] **Filtres financiers** sur page Opportunités (CA, profitabilité)

### Moyen terme
- [ ] **Export PDF** fiche entreprise (rapport M&A)
- [ ] **Alertes email** sur nouvelles opportunités (critères personnalisables)
- [ ] **Tests automatisés** (PHPUnit + Jest)

### Long terme — Phase Marketplace
- [ ] **Authentification multi-utilisateurs** (Laravel Breeze + Fortify déjà installés)
- [ ] **Abonnements** (freemium → pro → enterprise)
- [ ] **Messagerie + NDA** entre vendeur et acheteur
- [ ] **Data room sécurisée**
- [ ] **API publique** pour cabinets M&A et fonds d'investissement

---

## 9. Potentiel Commercial

### Marché adressable

| Segment | Volume annuel | Valeur |
|---------|--------------|--------|
| Procédures collectives (liquidations + redressements) | ~35 000 entreprises/an | Marché primaire |
| Cessions de fonds de commerce | ~30 000/an | Marché secondaire |
| Cabinets M&A spécialisés TPE/PME en France | ~300 cabinets | Clients potentiels B2B |
| Fonds de retournement | ~50 fonds actifs | Clients premium |
| Investisseurs individuels / family offices | Milliers | Clients B2C |

### Modèles de monétisation envisageables

1. **SaaS B2B** : abonnement mensuel par cabinet (200-2000€/mois selon fonctionnalités)
2. **Pay-per-use** : accès par fiche entreprise (modèle Pappers-like)
3. **API** : accès programmatique pour intégration dans les outils tiers des cabinets
4. **Alertes premium** : notifications en temps réel sur nouveaux deals selon critères
5. **Data room** : commission % sur transactions facilitées via la plateforme

### Avantages concurrentiels

- **Automatisation complète** : veille quotidienne sans intervention humaine
- **Score propriétaire** : algorithme de qualification métier unique (5 critères, 100 points)
- **Multi-sources** : croisement de 7 sources publiques + 1 premium (Pappers)
- **Double module** : seul outil couvrant à la fois les procédures collectives ET les cessions de fonds
- **Réconciliation Altares** : benchmark qualité unique sur le marché des cessions
- **Données françaises maîtrisées** : conformité RGPD, sources officielles

---

## 10. Variables d'Environnement Requises

```env
DB_CONNECTION=mysql
DB_HOST=db
DB_DATABASE=laravel
DB_USERNAME=root
DB_PASSWORD=root

INSEE_API_KEY=       # Clé API SIRENE (gratuit, api.insee.fr)
PAPPERS_API_KEY=     # Clé Pappers (payant, pappers.fr/api)
```

---

*Dernière mise à jour : mars 2026 — Version courante post-v1.3.1*
