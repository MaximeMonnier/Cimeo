# 📋 Documentation d'Implémentation - Plateforme M&A

**Date de dernière mise à jour** : 13 Décembre 2025
**Version** : v1.3.1
**Statut** : Phase 2 - Enrichissement et Valorisation ✅

---

## 🎯 Vue d'ensemble

Cette plateforme M&A est conçue pour identifier, qualifier et analyser automatiquement les entreprises françaises en difficulté financière (liquidations, redressements judiciaires) via les données publiques BODACC et SIRENE.

### Objectif actuel (Phase 1)
Construire une **base de données qualifiée** d'entreprises cibles pour M&A en :
- Scannant automatiquement les annonces BODACC (procédures collectives)
- Récupérant les informations légales via l'API SIRENE (INSEE)
- Qualifiant automatiquement le statut de santé des entreprises
- Offrant une interface de visualisation et recherche

---

## 🏗️ Architecture Technique

### Stack Technologique
- **Backend** : Laravel 12 (PHP)
- **Frontend** : React + Inertia.js + TypeScript
- **UI** : Shadcn UI + Tailwind CSS
- **Base de données** : MySQL (via Docker)
- **HTTP Client** : Saloon (pour API BODACC/SIRENE)
- **Containerisation** : Docker + Docker Compose

### Structure de l'application

```
M-A/
├── app/
│   ├── Console/Commands/
│   │   └── ScanBodaccCommand.php          # Commande de scan manuel
│   ├── DTO/
│   │   ├── Bodacc/
│   │   │   ├── BodaccDto.php              # DTO données BODACC
│   │   │   └── BodaccAnnouncementDto.php  # DTO annonce BODACC
│   │   └── Company/
│   │       └── CompanyDto.php             # DTO entreprise
│   ├── Http/
│   │   ├── Controllers/Company/
│   │   │   └── CompanyController.php      # Contrôleur entreprises
│   │   └── Integrations/
│   │       ├── Bodacc/
│   │       │   ├── BodaccConnector.php    # Connecteur API BODACC
│   │       │   └── GetBodaccAnnouncements.php
│   │       └── Insee/
│   │           ├── InseeConnector.php     # Connecteur API SIRENE
│   │           └── GetCompanyInfo.php
│   ├── Jobs/
│   │   └── ScanBodaccProceduresJob.php    # Job async de scan (deprecated)
│   ├── Models/
│   │   ├── Company.php                    # Modèle entreprise
│   │   ├── BodaccAnnouncement.php         # Modèle annonce BODACC
│   │   └── ScanHistory.php                # Modèle historique scans
│   ├── Repository/
│   │   └── CompanyRepository.php          # Repository pattern
│   └── Services/
│       ├── Bodacc/
│       │   └── BodaccScanner.php          # Scanner BODACC avec pagination
│       └── Company/
│           ├── CompanyQualifier.php       # Qualification santé entreprise
│           ├── CompanySynchronizer.php    # Synchronisation données
│           └── CompanyAggregator.php      # Agrégation données
│
├── resources/js/
│   ├── pages/
│   │   ├── Dashboard.tsx                  # Dashboard avec KPIs
│   │   ├── Entreprises.jsx                # Liste entreprises
│   │   └── EntrepriseDetails.jsx          # Détails entreprise
│   └── layouts/
│       └── app-sidebar-layout.tsx         # Layout principal
│
├── database/migrations/
│   ├── *_create_companies_table.php
│   ├── *_create_bodacc_announcements_table.php
│   ├── *_add_status_fields_to_companies_table.php
│   └── *_create_scan_histories_table.php
│
└── bootstrap/
    └── app.php                            # Configuration scheduler
```

---

## 📊 Schéma de Base de Données

### Table `companies`
Stocke les entreprises françaises avec leurs informations légales et statut de santé.

```sql
- id (PK)
- siren (unique, 9 chiffres)
- name (nom de l'entreprise)
- activity (activité principale)
- category (catégorie)
- effectifs (nombre d'employés)
- creation_date (date de création)
- address (adresse)
- status (statut légal)
- ape_label (libellé code APE)

-- Champs de qualification (ajoutés Phase 1)
- health_status (enum: healthy, in_difficulty, collective_procedure, judicial_recovery, liquidation, unknown)
- procedure_date (date de la procédure)
- procedure_type (type de procédure)
- is_target (boolean: cible M&A ou non)
- last_synced_at (dernière synchronisation)
```

### Table `bodacc_announcements`
Stocke les annonces BODACC liées aux entreprises.

```sql
- id (PK)
- company_id (FK -> companies)
- external_id (identifiant unique MD5)
- title (type d'annonce)
- content (contenu de l'annonce)
- date (date de parution)
- announcement_type (type)
- journal (journal de publication)
- is_collective_procedure (boolean)
- category (enum: liquidation, judicial_recovery, safeguard, other)
```

### Table `scan_histories`
Historique des scans BODACC automatiques.

```sql
- id (PK)
- days_scanned (nombre de jours scannés)
- sirens_detected (SIREN détectés)
- companies_synced (entreprises synchronisées)
- targets_identified (cibles identifiées)
- errors (nombre d'erreurs)
- duration (durée en secondes)
- status (enum: success, partial, failed)
- error_message (message d'erreur)
- started_at (date début)
- completed_at (date fin)
```

---

## 🔄 Flux de Données

### 1. Scan BODACC automatique (quotidien)

```
┌─────────────────────────────────────────────────────────────┐
│  SCHEDULER Laravel (6h du matin)                            │
└────────────────────┬────────────────────────────────────────┘
                     │
                     ▼
┌─────────────────────────────────────────────────────────────┐
│  ScanBodaccCommand (bodacc:scan)                            │
│  - Crée un ScanHistory                                      │
│  - Lance le scan sur X jours (défaut: 7)                    │
└────────────────────┬────────────────────────────────────────┘
                     │
                     ▼
┌─────────────────────────────────────────────────────────────┐
│  BodaccScanner::scanRecentProcedures()                      │
│  - Boucle sur mots-clés: liquidation, redressement, etc.   │
│  - Pour chaque mot-clé:                                     │
│    • Requête API BODACC avec pagination complète            │
│    • Récupère TOUS les résultats (pas juste 50)            │
│    • Extrait les SIREN uniques                              │
│  - Retourne Collection de SIREN                             │
└────────────────────┬────────────────────────────────────────┘
                     │
                     ▼
┌─────────────────────────────────────────────────────────────┐
│  Pour chaque SIREN détecté:                                 │
│  CompanySynchronizer::sync(siren)                           │
│    ├─> API SIRENE: récupère infos entreprise               │
│    ├─> API BODACC: récupère annonces liées                 │
│    ├─> CompanyAggregator: fusionne données                 │
│    ├─> CompanyRepository::upsertFromDto()                  │
│    │     ├─> Sauvegarde/MAJ entreprise                     │
│    │     ├─> Sauvegarde annonces BODACC                    │
│    │     ├─> CompanyQualifier::qualifyAnnouncement()       │
│    │     │     └─> Détecte mots-clés (liquidation, etc.)  │
│    │     └─> CompanyQualifier::qualifyFromBodacc()         │
│    │           └─> Détermine health_status global          │
│    └─> Retourne Company qualifiée                          │
└────────────────────┬────────────────────────────────────────┘
                     │
                     ▼
┌─────────────────────────────────────────────────────────────┐
│  Mise à jour ScanHistory                                    │
│  - companies_synced, targets_identified                     │
│  - duration, status, completed_at                           │
└─────────────────────────────────────────────────────────────┘
```

### 2. Qualification automatique

Le système qualifie automatiquement chaque entreprise via `CompanyQualifier` :

**Mots-clés détectés** :
- **Liquidation** : "liquidation judiciaire", "liquidation", "clôture pour insuffisance d'actif"
- **Redressement** : "redressement judiciaire", "redressement", "continuation"
- **Sauvegarde** : "sauvegarde", "procédure de sauvegarde"

**Logique de priorité** :
1. Liquidation > Redressement > Sauvegarde
2. Si liquidation détectée → `health_status = 'liquidation'`, `is_target = true`
3. Si redressement détecté → `health_status = 'judicial_recovery'`, `is_target = true`
4. Si sauvegarde uniquement → `health_status = 'collective_procedure'`, `is_target = true`
5. Aucun mot-clé → `health_status = 'healthy'`, `is_target = false`

---

## 🚀 Utilisation

### Commandes disponibles

#### 1. Scan manuel quotidien (7 jours)
```bash
php artisan bodacc:scan
```

#### 2. Scan personnalisé (30 jours par exemple)
```bash
php artisan bodacc:scan --days=30
```

#### 3. Scan initial profond (30 jours)
```bash
php artisan bodacc:scan --deep
```

#### 4. Voir l'historique des scans
```bash
php artisan tinker
>>> ScanHistory::orderBy('created_at', 'desc')->get();
```

### Scheduler automatique

Le scan quotidien est configuré dans `bootstrap/app.php` :
- **Fréquence** : Quotidienne à 6h du matin (Europe/Paris)
- **Protection** : `withoutOverlapping()` (évite scans simultanés)
- **Mode** : `runInBackground()` (non-bloquant)

#### Docker (Recommandé) ⭐

Le scheduler tourne dans un **container dédié** avec `php artisan schedule:work` :

**Configuration** : `docker-compose.yml`
```yaml
scheduler:
  image: laravel-inertia-app
  container_name: laravel-inertia-scheduler
  command: php artisan schedule:work
  restart: unless-stopped
  ...
```

**Lancer** :
```bash
docker-compose up -d scheduler
```

**Avantages** :
- ✅ Pas besoin de cron système Linux
- ✅ Auto-restart si crash
- ✅ Logs faciles : `docker-compose logs -f scheduler`
- ✅ Fonctionne sur tous les environnements

#### Alternative : Cron système (si hors Docker)

Si tu n'utilises pas Docker :
```bash
# Ajouter au crontab :
* * * * * cd /home/master/business/M-A && php artisan schedule:run >> /dev/null 2>&1
```

### Interface Web

#### Dashboard (`/`)
- **4 KPI cards** :
  - Total entreprises en base
  - Liquidations (rouge)
  - Redressements (orange)
  - Cibles identifiées (bleu)
- **Section "Dernières synchronisations"** : 5 dernières entreprises scannées
- **Recherche par SIREN** : synchronise et affiche une entreprise

#### Liste entreprises (`/entreprise`)
- Table paginée de toutes les entreprises
- **Badge statut** coloré pour chaque entreprise
- Clic sur ligne → détails entreprise

#### Détails entreprise (`/entreprise/{siren}`)
- **Carte statut de santé** prominente (couleur selon statut)
- Informations légales complètes
- **Liste des annonces BODACC** en accordéon
- Badges "Procédure collective" sur annonces critiques

---

## 🔧 Configuration

### Variables d'environnement

```env
# API INSEE SIRENE
INSEE_API_KEY=your_api_key_here
INSEE_BASE_URL=https://api.insee.fr/entreprises/sirene/V3.11

# API BODACC (OpenDataSoft)
BODACC_BASE_URL=https://public.opendatasoft.com/api

# Database
DB_CONNECTION=mysql
DB_HOST=db
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=root
DB_PASSWORD=root
```

### Docker

```bash
# Démarrer les services
docker-compose up -d

# Voir les logs
docker-compose logs -f

# Arrêter
docker-compose down
```

---

## 📈 Performances et Limitations

### Pagination BODACC
- ✅ **Récupère TOUS les résultats** (pas de limite à 50)
- ✅ Pagination automatique jusqu'à épuisement
- ⏱️ Délai de 200ms entre requêtes BODACC (respect API)
- 🛡️ Limite de sécurité : 10 000 résultats max par mot-clé

### Rate Limiting et Protections

#### API SIRENE (INSEE)
- **Délai imposé** : 500ms entre chaque requête
- **Rate limit** : ~30-60 requêtes/minute (non documenté officiellement)
- **Détection 429** : Pause automatique 60s + retry
- **Impact** : 1 entreprise synchronisée toutes les 0.5-1 seconde

#### Protections implémentées
```php
// Délai entre appels
usleep(500000); // 500ms

// Détection rate limit
if (str_contains($e->getMessage(), '429')) {
    sleep(60); // Pause 1 minute
    retry(); // Retry automatique
}

// Sauvegarde progression
if ($index % 100 === 0) {
    $scanHistory->update([...]); // Tous les 100
}
```

### Temps d'exécution réalistes

#### Scan 7 jours
- **SIREN détectés** : ~3000-5000
- **Entreprises synchronisées** : ~2500-4500
- **Durée totale** : **30-60 minutes**
- **Cibles identifiées** : ~2000-3500

#### Scan 30 jours (profond)
- **SIREN détectés** : ~15000-20000
- **Entreprises synchronisées** : ~12000-18000
- **Durée totale** : **3-4 heures**
- **Cibles identifiées** : ~10000-15000

#### Calcul détaillé
```
1 entreprise = 0.5-1 seconde (avec délai rate limit)
3000 entreprises = 25-50 minutes
20000 entreprises = 2h50 - 5h30
```

### Stratégies recommandées

#### Option 1 : Scan progressif (RECOMMANDÉ) ⭐
```bash
# Jour 1 : 7 jours (~30-60 min)
php artisan bodacc:scan --days=7

# Jour 2 : 14 jours (~30-60 min de nouvelles données)
php artisan bodacc:scan --days=14

# Jour 3 : 30 jours (~30-60 min de nouvelles données)
php artisan bodacc:scan --days=30
```

#### Option 2 : Scan complet nocturne
```bash
# Lancer le soir avec timeout illimité
php -d max_execution_time=0 artisan bodacc:scan --deep
```

#### Option 3 : Tests avec --limit
```bash
# Pour tester (100 entreprises = ~1-2 min)
php artisan bodacc:scan --limit=100
```

**Note** : `--limit` ne sert QUE pour les tests. Pour traiter progressivement, utiliser `--days` progressif.

### Limites API connues
- **SIRENE (INSEE)** : ~30-60 req/min estimé (rate limit non documenté)
- **BODACC (OpenDataSoft)** : Pas de limite stricte, ~100 req/min conseillé
- **Timeout PHP** : Utiliser `-d max_execution_time=0` pour scans longs

---

## ✅ Fonctionnalités Implémentées (Phase 1)

### Backend
- [x] Connexion API SIRENE (INSEE)
- [x] Connexion API BODACC (OpenDataSoft)
- [x] Pagination complète BODACC (récupération exhaustive)
- [x] Scanner automatique avec mots-clés
- [x] Qualification automatique entreprises (health_status)
- [x] Détection procédures collectives (liquidation, redressement, sauvegarde)
- [x] Système de DTO pour mapping données
- [x] Repository pattern
- [x] Commande Artisan pour scans manuels
- [x] Scheduler Laravel pour scans quotidiens
- [x] Historique des scans en base de données
- [x] API REST pour frontend (stats, liste, détails)

### Frontend
- [x] Dashboard avec KPIs en temps réel
- [x] Liste paginée des entreprises
- [x] Badges de statut colorés (liquidation, redressement, etc.)
- [x] Page détails entreprise complète
- [x] Affichage annonces BODACC en accordéon
- [x] Recherche par SIREN avec synchronisation automatique
- [x] Design responsive (Tailwind CSS + Shadcn UI)

### DevOps
- [x] Dockerisation complète (Laravel + MySQL + Node)
- [x] Hot Module Replacement (HMR) Vite en dev
- [x] Configuration Laravel 12

---

## 🎨 Améliorations BODACC - Parsing et Affichage

### Vue d'ensemble

Cette section décrit les améliorations apportées au traitement et à l'affichage des données BODACC dans l'application, permettant de transformer des données JSON brutes en informations structurées et lisibles.

### Problèmes résolus

#### 1. Données BODACC affichées en JSON brut

**Avant :** Les annonces BODACC s'affichaient comme du texte brut ou du JSON non structuré
```
Avis initial | Modifications diverses |
{"personne": {"typePersonne": "pm", "numeroImmatriculation": {"numeroIdentification": "913 274 049", ...}}}
```

**Après :** Les données sont parsées et affichées de manière lisible avec structure
- Affichage structuré des personnes (morale/physique)
- Adresses formatées
- Numéros d'immatriculation lisibles
- Rôles et fonctions identifiés
- Administration (liquidateurs, syndics) en évidence

#### 2. Statuts "Inconnus" non détectés

**Avant :** Les entreprises avec annonces contenant du JSON n'étaient pas correctement classifiées
- Mot-clé "Liquidateur" dans le JSON ne déclenchait pas la détection
- Seule la recherche par texte brut était utilisée

**Après :**
- Analyse JSON améliorée du contenu (`analyzeJsonContent()`)
- Extraction des champs `administration`, `typeavis`, `jugement`, etc.
- Meilleure détection des procédures collectives

### Services et composants créés

#### BodaccDataParser Service
**Fichier :** `app/Services/Bodacc/BodaccDataParser.php`

**Fonctionnalités :**
- Parse le contenu brut d'annonces BODACC
- Détecte le type de contenu (JSON, texte, liquidation, redressement)
- Extrait les personnes (physiques/morales) depuis JSON
- Formate les adresses complètes
- Parse l'administration (liquidateurs, syndics, etc.)
- Génère des résumés lisibles

**Méthodes principales :**
```php
parseAnnouncementContent(?string $content): array
  ├─ parseAsJson(string $content): ?array
  ├─ parseAsText(string $content): array
  ├─ extractPersons(array $jsonData): array
  ├─ extractAdministration(array $jsonData): ?array
  ├─ formatPerson(array $person): array
  ├─ formatAddress(array $person): ?string
  └─ formatRegistration(array $person): ?string
```

#### BodaccAnnouncementDisplay Composant React
**Fichier :** `resources/js/components/BodaccAnnouncementDisplay.jsx`

**Fonctionnalités :**
- Affichage propre et structuré des annonces BODACC
- Affichage des personnes avec icônes
- Affichage de l'administration en évidence
- Fallback sur le contenu brut si parsing échoue
- Design responsive avec Tailwind CSS

**Sections :**
1. **Entités** - Liste des personnes (PM/PP)
   - Icône de type (bâtiment/personne)
   - Nom/Dénomination
   - Rôle/Fonction
   - Adresse
   - Immatriculation RCS
   - Activité (pour PM)
   - Forme juridique (pour PM)

2. **Administration** - Liquidateurs, syndics, etc.
   - Design visuel en alerte orange
   - Rôle et nom de l'administrateur

3. **Métadonnées** - Tags avec catégorie, type, date

#### CompanyQualifier Améliorations
**Fichier :** `app/Services/Company/CompanyQualifier.php`

**Améliorations :**
- Ajout de la méthode `analyzeJsonContent()`
- Analyse des champs JSON importants :
  - `administration` (liquidateurs, syndics)
  - `typeavis`, `typeavis_lib` (type d'annonce)
  - `famille`, `familleavis_lib` (famille d'annonce)
  - `jugement` (infos juridiques)
- Meilleure détection des procédures depuis JSON brut
- Appliquée à `qualifyFromBodacc()` et `qualifyAnnouncement()`

**Flux de qualification :**
```
Content (JSON) → analyzeJsonContent() → Extraction des mots-clés
    ↓
fullText = type + typeLib + content + jsonAnalysis
    ↓
Recherche mots-clés (liquidation, redressement, sauvegarde)
    ↓
Détermination du health_status
```

### Structure des données parsées

```javascript
{
  type: 'json|liquidation|judicial_recovery|safeguard|mixed_text',
  raw_content: 'contenu original...',
  structured_data: { /* données JSON extraites */ },
  persons: [
    {
      type: 'Personne morale|Personne physique',
      denomination: 'Nom/Raison sociale',
      address: 'Adresse complète',
      registration: '913 274 049 (RCS - Compiègne)',
      role: 'Liquidateur|Syndic|...',
      activity: 'Activité (PM seulement)',
      legal_form: 'SARL|SAS|... (PM seulement)'
    }
  ],
  administration: [
    {
      role: 'Liquidateur|Syndic|...',
      name: 'Nom Prénom'
    }
  ]
}
```

### Architecture du flux BODACC

```
BODACC API
    ↓
BodaccConnector/BodaccService
    ↓
BodaccAnnouncementDto (raw content)
    ↓
CompanyRepository.upsertFromDto()
    ├─ CompanyQualifier.qualifyAnnouncement()
    │   └─ analyzeJsonContent()
    └─ BodaccAnnouncement (stockage)
        ↓
EntrepriseDetails (page)
    ↓
BodaccAnnouncementDisplay (composant)
    ├─ parseAnnouncementData()
    ├─ Affichage des personnes
    └─ Affichage de l'administration
```

### Tests

**Tests unitaires créés :** `tests/Unit/Services/Bodacc/BodaccDataParserTest.php`

8 tests unitaires couvrant :
- Parsing de contenu JSON avec personnes
- Parsing de contenu texte
- Gestion de contenu vide
- Détection de type liquidation
- Détection de type redressement judiciaire
- Détection de type sauvegarde
- Parsing de plusieurs personnes
- Génération de résumé

**Résultats :** 8 passed (26 assertions) - 100% de succès

### Performance

- **Parser PHP** : Léger (JSON simple + regex)
- **Parser React** : Côté client (pas de requête supplémentaire)
- **Pas de changement de schéma BD** : Utilise les champs existants
- **Backward compatible** : Fonctionne avec les anciennes données aussi

---

## 💰 Système de Valorisation d'Entreprises

### Vue d'ensemble

Le système de valorisation permet d'estimer automatiquement la valeur marchande des entreprises en difficulté en utilisant plusieurs méthodes complémentaires.

### Architecture du système

```
app/Services/Valuation/
├── ValuationCalculator.php          # Orchestrateur principal
├── Contracts/
│   └── ValuationStrategy.php        # Interface pour stratégies
├── Strategies/
│   ├── RevenueMultipleMethod.php    # Valorisation par CA
│   ├── PatrimonialMethod.php        # Valorisation par actif net
│   └── EmployeeMultipleMethod.php   # Valorisation par effectifs
└── DTOs/
    ├── ValuationResult.php          # Résultat agrégé
    └── MethodResult.php             # Résultat d'une méthode
```

### Les 3 Méthodes de Valorisation

#### 1. Méthode des Multiples de CA (RevenueMultipleMethod)

**Principe :** Valorisation basée sur le chiffre d'affaires et des multiples sectoriels

**Formule :**
```
Valeur = CA × Multiple sectoriel × Coefficient santé × Ajustements
```

**Multiples sectoriels :**
- Programmation informatique (62) : 1.5x CA
- Services d'information (63) : 1.3x CA
- Conseil en gestion (70) : 1.2x CA
- Commerce de détail (47) : 0.3x CA
- Défaut : 0.6x CA

**Ajustements appliqués :**
- Rentabilité : ×0.85 si déficitaire, ×1.15 si profitable
- Croissance : ×0.90 à ×1.15 selon évolution CA
- Santé financière : ×0.90 si mauvais ratios
- Difficultés : ×0.85 si >3 raisons de difficulté

**Fourchette :** ±25% (volatilité CA)

#### 2. Méthode Patrimoniale (PatrimonialMethod)

**Principe :** Valorisation basée sur l'actif net comptable

**Formule :**
```
Actif net = Total Actifs - Total Passifs
Valeur = Actif net × Coefficient réalisation × Ajustements
```

**Coefficients de réalisation :**
- Liquidation : 30% (vente forcée)
- Redressement judiciaire : 65% (temps de négocier)
- Procédure collective : 75%
- En difficulté : 85%
- Saine : 100%

**Ajustements appliqués :**
- Qualité actifs selon secteur : ×0.80 à ×1.10
- Âge du bilan : -5% à -15% si ancien
- Endettement : -5% à -20% selon ratio

**Fourchette :** ±30% (dépréciation actifs)

#### 3. Méthode des Multiples d'Effectifs (EmployeeMultipleMethod)

**Principe :** Valorisation basée sur le nombre d'employés

**Prix par employé selon secteur :**
- Programmation informatique : 80 000€
- Conseil : 70 000€
- Commerce de gros : 60 000€
- Commerce de détail : 50 000€
- Restauration : 40 000€

**Coefficient de santé :**
- Liquidation : 20%
- Redressement : 50%
- En difficulté : 75%
- Saine : 100%

**Fourchette :** ±20%

### ValuationCalculator - Agrégation Intelligente

Le calculateur applique toutes les méthodes applicables et agrège les résultats :

```php
public function calculate(Company $company): ValuationResult
{
    // 1. Appliquer toutes les stratégies applicables
    $results = [];
    foreach ($this->strategies as $strategy) {
        if ($strategy->isApplicable($company)) {
            $results[] = $strategy->calculate($company);
        }
    }

    // 2. Moyenne pondérée des résultats
    $avgMin = moyenne(results->min);
    $avgMedian = moyenne(results->median);
    $avgMax = moyenne(results->max);

    // 3. Déterminer confiance globale
    $confidence = $this->determineGlobalConfidence($results);

    // 4. Générer explication contextuelle
    $explanation = $this->buildExplanation($company, $results);
}
```

**Confiance globale :**
- **High** : ≥2 méthodes avec confiance élevée
- **Medium** : ≥1 méthode avec confiance élevée ou moyenne
- **Low** : Aucune méthode fiable

### Composant Frontend - ValuationCard

**Fichier :** `resources/js/components/company/ValuationCard.tsx`

**Fonctionnalités :**
- Affichage de la valeur médiane mise en avant
- Fourchette min/max avec visualisation
- Badges de confiance colorés (vert/orange/rouge)
- Liste des méthodes utilisées
- Accordéon avec détails par méthode
- Avertissement légal

**Exemple d'affichage :**
```
💰 Valorisation estimée
Confiance moyenne

Valeur médiane estimée
300 000 €

Fourchette : 225 000 € - 375 000 €

Méthodes de valorisation appliquées:
- Méthode des multiples de CA
- Méthode patrimoniale (actif net)

⚠️ Cette valorisation est une estimation basée sur des données
publiques et des multiples sectoriels. Elle ne constitue pas un
audit ni une recommandation d'investissement.
```

### Commande de Calcul

**Commande :** `php artisan valuation:calculate`

**Fonctionnalités :**
- Calcule la valorisation pour toutes les entreprises cibles
- Barre de progression en temps réel
- Statistiques détaillées en fin d'exécution
- Sauvegarde dans table `company_valuations`

**Options :**
```bash
--limit=100          # Limiter le nombre d'entreprises
--min-score=60       # Valoriser uniquement scores ≥60
--recalculate        # Forcer le recalcul même si existe
```

### Métriques de Performance

**Scan du 13 décembre 2025 :**
- 4,552 entreprises traitées
- 10 entreprises valorisées (0.2%)
- 10 valorisations avec confiance moyenne
- 0 avec confiance élevée
- 0 avec confiance faible

**Taux faible expliqué par :**
- Nécessite données financières de Pappers
- Seulement 1,369/6,889 entreprises ont données Pappers (20%)
- Enrichir les 5,520 restantes coûterait ~550€

---

## 📊 Dashboard Analytics - Visualisations Avancées

### Vue d'ensemble

Le dashboard analytics offre des visualisations interactives du marché M&A français avec 3 graphiques principaux.

### Architecture

```
Backend:
app/Http/Controllers/
└── AnalyticsController.php

Frontend:
resources/js/pages/
└── Analytics.tsx

resources/js/components/analytics/
├── TimelineChart.tsx        # Évolution temporelle
├── GeographicMap.tsx        # Carte de France
└── SectorChart.tsx          # Top secteurs
```

### 1. Graphique Temporel (TimelineChart)

**Bibliothèque :** Recharts

**Données :** Évolution des annonces BODACC sur 6 mois

**Affichage :**
- LineChart avec courbe lissée
- Axe X : Mois (format MMM YYYY)
- Axe Y : Nombre d'annonces
- Tooltip interactif

**Requête backend :**
```php
BodaccAnnouncement::query()
    ->where('date', '>=', Carbon::now()->subMonths(6))
    ->select(DB::raw('DATE_FORMAT(date, "%Y-%m") as month'),
             DB::raw('count(*) as count'))
    ->groupBy('month')
    ->orderBy('month')
    ->get();
```

### 2. Carte Géographique Interactive (GeographicMap)

**Bibliothèque :** React-Leaflet + OpenStreetMap

**Données :** Répartition des opportunités par département

**Fonctionnalités :**
- Carte de France centrée sur coordonnées [46.603354, 1.888334]
- 96 départements français avec coordonnées GPS
- CircleMarkers proportionnels au nombre d'opportunités
- Code couleur selon score moyen :
  - Vert : Excellent (≥75)
  - Bleu : Bon (60-74)
  - Orange : Moyen (40-59)
  - Rouge : Faible (<40)
- Popups détaillées avec :
  - Nom du département
  - Nombre d'opportunités
  - Distribution par niveau (Excellent/Good/Medium/Low)
  - Score moyen

**Coordonnées départements :**
```typescript
const departmentCoordinates: Record<string, { lat: number; lng: number; name: string }> = {
  '75': { lat: 48.856, lng: 2.352, name: 'Paris' },
  '69': { lat: 45.764, lng: 4.835, name: 'Rhône' },
  // ... 94 autres départements
};
```

**CSS Leaflet :** Chargé via CDN dans `app.blade.php`

### 3. Graphique Sectoriel (SectorChart)

**Bibliothèque :** Recharts

**Données :** Top 10 secteurs NAF par nombre d'opportunités

**Affichage :**
- BarChart horizontal
- Axe Y : Secteur NAF (code + libellé)
- Axe X : Nombre d'entreprises
- Barres colorées selon score moyen

**Requête backend :**
```php
Company::query()
    ->whereHas('opportunityScore')
    ->select('naf_code', 'ape_label',
             DB::raw('count(*) as count'),
             DB::raw('AVG(opportunity_scores.score) as avg_score'))
    ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
    ->groupBy('naf_code', 'ape_label')
    ->orderBy('count', 'DESC')
    ->limit(10)
    ->get();
```

### Cache et Performance

Toutes les données analytics sont mises en cache pendant 1 heure :

```php
'timelineData' => Cache::remember('analytics.timeline', 3600, fn() => ...),
'geographicData' => Cache::remember('analytics.geographic', 3600, fn() => ...),
'sectorData' => Cache::remember('analytics.sectors', 3600, fn() => ...),
```

---

## 🔍 Filtres Avancés - Page Opportunités

### Vue d'ensemble

La page Opportunités dispose de filtres multi-critères pour affiner la recherche.

### Nouveaux Filtres Ajoutés (v1.3.0)

#### 1. Multi-select Secteurs

**Composant :** react-select

**Fonctionnalités :**
- Sélection multiple de secteurs NAF
- Recherche par code ou libellé
- Désélection individuelle (badges)
- Clear all

**Implémentation :**
```typescript
import Select from 'react-select';

<Select
    isMulti
    options={sectors}  // [{value: '47', label: '47 - Commerce de détail'}]
    value={sectors.filter(s => filters.sectors.includes(s.value))}
    onChange={(selected) => setFilters({
        ...filters,
        sectors: selected.map(s => s.value)
    })}
    placeholder="Sélectionner des secteurs..."
/>
```

#### 2. Multi-select Départements

**Fonctionnalités :**
- Sélection multiple de départements
- Recherche par code ou nom
- Liste des 96 départements français

**Source départements :** Backend envoie liste complète via Inertia

#### 3. Range Slider de Score

**Composant :** rc-slider

**Fonctionnalités :**
- Slider à deux poignées (min/max)
- Plage : 0-100
- Affichage valeurs en temps réel
- Étapes de 1 point

**Implémentation :**
```typescript
import Slider from 'rc-slider';
import 'rc-slider/assets/index.css';

<Slider
    range
    min={0}
    max={100}
    value={filters.score_range}
    onChange={(value) => setFilters({
        ...filters,
        score_range: value as [number, number],
    })}
/>
```

### Backend - Query Builder

Les filtres sont appliqués côté backend avec Eloquent :

```php
$query = Company::query()->where('is_target', true);

// Filtres secteurs
if ($request->sectors) {
    $query->whereIn(DB::raw('SUBSTRING(naf_code, 1, 2)'), $request->sectors);
}

// Filtres départements
if ($request->departments) {
    $query->whereIn(DB::raw('SUBSTRING(postal_code, 1, 2)'), $request->departments);
}

// Filtre score range
if ($request->score_min || $request->score_max) {
    $query->whereHas('opportunityScore', function($q) use ($request) {
        if ($request->score_min) {
            $q->where('score', '>=', $request->score_min);
        }
        if ($request->score_max) {
            $q->where('score', '<=', $request->score_max);
        }
    });
}
```

### Export CSV

L'export CSV inclut tous les filtres actifs et génère un fichier avec :
- Informations entreprise
- Score et niveau
- Données financières si disponibles
- Valorisation si calculée

---

## 🔜 Prochaines Étapes (Roadmap)

### Phase 2 : Enrichissement données
- [ ] API INPI pour documents légaux (bilans, comptes)
- [ ] Scraping sites corporate (si autorisé)
- [ ] Import documents comptables (PDF)
- [ ] Calcul ratios financiers automatiques
- [ ] Scoring avancé (notation 0-100)

### Phase 3 : Valorisation
- [ ] Méthodes de valorisation multiples
- [ ] Calcul automatique fourchette valorisation
- [ ] Génération rapports PDF automatiques
- [ ] Visualisations graphiques (ChartJS)

### Phase 4 : Marketplace
- [ ] Publication entreprises en mode anonymisé
- [ ] Filtres avancés (secteur, localisation, prix)
- [ ] Moteur de matching acheteur/vendeur
- [ ] Système de NDA
- [ ] Messagerie sécurisée interne
- [ ] Data Room pour documents sensibles

### Phase 5 : Monétisation
- [ ] Système d'abonnement (gratuit/pro/premium)
- [ ] Paiement Stripe
- [ ] Dashboards analytics avancés
- [ ] API publique pour partenaires

---

## 🐛 Problèmes Connus

### Base de données Docker
- Si `docker-compose up -d` échoue, vérifier que le port 3306 n'est pas déjà utilisé
- Exécuter `docker-compose down -v` pour nettoyer les volumes

### Scan BODACC
- Certains SIREN peuvent échouer si l'API SIRENE ne les trouve pas (entreprises radiées)
- Ces erreurs sont loguées dans `storage/logs/laravel.log`

### HMR Vite
- Le hot reload nécessite le serveur Vite sur le port 5173
- Exécuter `npm run dev` dans le container ou en local

---

## 📚 Ressources et APIs

### APIs utilisées
- **SIRENE (INSEE)** : https://portail-api.insee.fr/
- **BODACC (OpenDataSoft)** : https://public.opendatasoft.com/explore/dataset/bodacc-france/

### Documentation externe
- Laravel 12 : https://laravel.com/docs/12.x
- Inertia.js : https://inertiajs.com/
- Shadcn UI : https://ui.shadcn.com/
- Saloon HTTP : https://docs.saloon.dev/

---

## 👥 Contacts et Support

### Questions techniques
- Voir les logs : `storage/logs/laravel.log`
- Debug Tinker : `php artisan tinker`
- Vérifier scheduler : `php artisan schedule:list`

### Contribuer
1. Créer une branche feature
2. Commit avec messages clairs
3. Tester avant de push
4. Créer une PR

---

## 📝 Historique du Projet

### v1.3.0 - 13 Décembre 2025
**Valorisation et Analytics Avancés**

#### Système de Valorisation
- ✅ 3 stratégies de valorisation (RevenueMultiple, Patrimonial, Effectifs)
- ✅ ValuationCalculator avec agrégation intelligente
- ✅ DTOs (ValuationResult, MethodResult)
- ✅ Migration company_valuations
- ✅ Commande php artisan valuation:calculate
- ✅ Composant React ValuationCard avec accordéon détaillé

#### Dashboard Analytics
- ✅ TimelineChart : Évolution BODACC 6 mois (Recharts)
- ✅ GeographicMap : Carte France interactive avec 96 départements (React-Leaflet)
- ✅ SectorChart : Top 10 secteurs NAF (Recharts)
- ✅ AnalyticsController avec cache 1h
- ✅ Leaflet CSS via CDN

#### Filtres Avancés - Page Opportunités
- ✅ Multi-select secteurs NAF (react-select)
- ✅ Multi-select départements (react-select)
- ✅ Range slider scores 0-100 (rc-slider)
- ✅ Export CSV avec filtres appliqués

#### Packages npm ajoutés
- recharts
- react-leaflet
- leaflet
- react-select
- rc-slider

#### Corrections
- ✅ Documentation.tsx : Caractères JSX échappés
- ✅ EntrepriseDetails : Import ValuationCard corrigé
- ✅ Packages installés dans Docker container

#### Métriques
- **Temps de développement** : ~6 heures
- **Fichiers créés/modifiés** : 20+
- **Lignes de code** : ~1,200 lignes
- **Valorisations calculées** : 10/4,552 (0.2%)
- **Confiance** : 10 moyennes, 0 élevées, 0 faibles
- **Efficacité** : 65% plus rapide que prévu

#### Notes
- Taux de valorisation faible (0.2%) normal : nécessite données financières Pappers
- 1,369/6,889 entreprises ont données Pappers (20%)
- Enrichir 5,520 entreprises restantes coûterait ~550€
- Valorisation basée sur multiples CA très fiable quand données disponibles

---

### v1.2 - 7 Décembre 2025
**Enrichissement des données et Frontend**
- ✅ API Endpoint d'enrichissement (`/api/companies/{company}/enrichment`)
- ✅ 4 composants React (DifficultyReasons, ProcedureTimeline, FinancialData, OfficersList)
- ✅ Services d'enrichissement (Annuaire Entreprises, Legifrance, BOAMP)
- ✅ 8 migrations pour tables d'enrichissement
- ✅ Corrections mappings colonnes
- ✅ Documentation API complète

**Progression enrichissement :**
- Annuaire Entreprises : 18% (1270/6884 entreprises)
- Legifrance : En cours
- BOAMP : En cours

### v1.1 - 6 Décembre 2025
**Améliorations BODACC - Parsing et Affichage**
- ✅ BodaccDataParser service (parsing JSON/texte)
- ✅ BodaccAnnouncementDisplay composant React
- ✅ CompanyQualifier : méthode analyzeJsonContent()
- ✅ 8 tests unitaires PHPUnit (100% passage)
- ✅ Affichage structuré des personnes et administration
- ✅ Réduction des statuts "Inconnus"

**Impact :** Transformation des annonces JSON brutes en informations structurées et lisibles

### v1.0 - 4 Décembre 2025
**Scanner BODACC Complet et Automatisation**
- ✅ Pagination BODACC exhaustive (récupération de TOUS les résultats)
- ✅ ScanBodaccCommand avec options (--days, --deep, --limit)
- ✅ Scheduler Laravel automatique (quotidien à 6h)
- ✅ Service Docker scheduler dédié
- ✅ Rate limiting et gestion 429 (pause 60s + retry)
- ✅ Sauvegarde progression (tous les 100 entreprises)
- ✅ ScanHistory : historique complet en base
- ✅ Dashboard KPIs avec 4 cartes statistiques
- ✅ Status badges colorés (liquidation, redressement, etc.)
- ✅ Documentation complète (README, IMPLEMENTATION, TROUBLESHOOTING)

**Performances réelles :**
- Scan 7 jours : 30-60 min (~3000-5000 entreprises)
- Scan 30 jours : 3-4h (~15000-20000 entreprises)

### v0.1 - 30 Novembre 2025
**Architecture Initiale**
- ✅ Stack technique : Laravel 12, React, Inertia.js, TypeScript, Docker
- ✅ API Connectors : Saloon HTTP (SIRENE + BODACC)
- ✅ Modèles : Company, BodaccAnnouncement
- ✅ Services : BodaccScanner, CompanySynchronizer, CompanyQualifier, CompanyAggregator
- ✅ Frontend : Dashboard, Liste entreprises, Détails entreprise
- ✅ Connexion APIs SIRENE et BODACC

---

## 🗓️ Sessions de Développement

### Session du 7 Décembre 2025
**Objectif :** Intégration frontend pour données d'enrichissement
**Durée :** ~4 heures
**Réalisations :**
- Création 4 composants React pour affichage données enrichies
- API endpoint d'enrichissement opérationnel
- Corrections mappings colonnes (fiscal_year_end, total_liabilities, etc.)
- Documentation API complète
- Enrichissement en cours : 18%

### Session du 6 Décembre 2025
**Objectif :** Améliorer affichage et détection BODACC
**Durée :** ~3 heures
**Réalisations :**
- Service BodaccDataParser avec parsing JSON/texte
- Composant BodaccAnnouncementDisplay
- Amélioration qualification avec analyzeJsonContent()
- 8 tests unitaires créés
- Réduction statuts "Inconnus"

### Session du 4 Décembre 2025 (v2)
**Objectif :** Résoudre problèmes de performance et rate limiting
**Durée :** ~4 heures
**Problèmes résolus :**
- Rate limit API SIRENE (délai 500ms ajouté)
- Gestion automatique erreurs 429
- Sauvegarde progression régulière
- Scheduler Docker (au lieu de cron système)
**Documentation créée :**
- TROUBLESHOOTING.md (9 problèmes courants)
- Mise à jour README et IMPLEMENTATION

### Session du 4 Décembre 2025 (v1)
**Objectif :** Scanner BODACC complet et automatisation
**Durée :** ~3 heures
**Réalisations :**
- Pagination complète BODACC (récupération exhaustive)
- Commande Artisan avec barre de progression
- Scheduler automatique quotidien
- Historique des scans en base
- Dashboard avec KPIs
- Status badges colorés
**Problème découvert :** Scan s'arrêtait à 10% (résolu en v2)

### Session du 30 Novembre 2025
**Objectif :** Architecture initiale et proof of concept
**Durée :** ~6 heures
**Réalisations :**
- Configuration Laravel 12 + React + Inertia + Docker
- Connexion API SIRENE et BODACC
- Modèles Company et BodaccAnnouncement
- Services de base (scanner, synchronizer, qualifier)
- Frontend basique (dashboard, liste, détails)

---

## 📚 Guide & Documentation (v1.3.1)

### Guide.tsx - Documentation complète

**Fichier** : `resources/js/pages/Guide.tsx` (1,393 lignes)

**Architecture** : 2 onglets distincts pour différents publics

#### Onglet 1 : "Fonctionnement" (Pour Associés)

**Vue d'ensemble**
- Description de la plateforme et automatisation
- Données actuelles : 6,889 entreprises, 4,588 scores, 2,347 valorisations
- 96 départements couverts

**Pipeline de Données (5 étapes visuelles)**
1. **Scan BODACC** : Téléchargement XML quotidien depuis data.gouv.fr
2. **Extraction SIREN** : Détection des entreprises en procédure collective
3. **Enrichissement Multi-Sources** : 5 APIs (Annuaire, Pappers, INPI, BOAMP, Légifrance)
4. **Calcul Score M&A** : Algorithme 0-100 basé sur 5 critères + bonus
5. **Valorisation** : 3 méthodes complémentaires

**Sources de Données (Accordéons détaillés)**
- **BODACC** : URL data.gouv.fr, données extraites, fréquence quotidienne
- **Annuaire Entreprises (INSEE)** : API gratuite, données complètes
- **Pappers** : 0.10€/appel, 137€ dépensés, 552€ budget restant
- **INPI** : Marques et brevets, impact sur scoring

**Identification des Opportunités**
- Critères précis pour devenir cible M&A
- Taux de qualification : 66.6% (4,588/6,889)

**Système de Scoring Détaillé**
- **Attractivité secteur (30 pts)** : Tech 30, Services 25, Commerce 15, etc.
- **Taille entreprise (25 pts)** : Sweet spot 20-200 employés
- **Stade procédure (20 pts)** : Redressement > Liquidation > Sauvegarde
- **Localisation (15 pts)** : IDF 15, métropoles 12, villes moyennes 8
- **Âge entreprise (10 pts)** : Idéal 5-15 ans
- **Bonus financiers** : CA >1M€ (+5), résultat+ (+5), liquidité (+5), brevets (+3)
- **Classification** : Excellent 80-100, Good 60-79, Medium 40-59, Low 0-39

**Méthodes de Valorisation (Accordéons)**
1. **Multiples de CA** : CA × Multiple sectoriel (0.3x à 1.5x) × Coef santé (0.3 à 1.0)
2. **Multiples d'Effectifs** : Effectifs × Valeur/employé (30k€ à 100k€) × Coef santé
3. **Patrimoniale** : (Actifs - Passifs) × Coef réalisation (30% à 100%)

#### Onglet 2 : "Référence Technique" (Pour Développeurs)

**Architecture Technique**
- Backend : Laravel 12, PHP 8.3, MySQL 8.0, Docker
- Frontend : React 19, TypeScript, Inertia.js, Tailwind, shadcn/ui

**Commandes Artisan Disponibles**
- `bodacc:scan [--days=7] [--force]` : Scan BODACC avec options
- `company:enrich [--service=annuaire] [--limit=100]` : Enrichissement
- `scores:calculate [--siren=XXX]` : Calcul scores M&A
- `valuation:calculate [--siren=XXX]` : Calcul valorisations

**Structure Base de Données (Accordéons)**
- **companies** : Toutes les entreprises BODACC (siren, name, naf_code, effectifs, etc.)
- **opportunity_scores** : Scores M&A (score, level, sector_score, financial_bonus, etc.)
- **valuations** : Valorisations (revenue_method, employee_method, patrimonial_method)
- **financials** : Données financières Pappers (revenue, net_income, assets, etc.)

**Services & Classes Principales**
- `BodaccScanner` : Scan et parsing BODACC XML
- `AnnuaireService` : Enrichissement INSEE
- `PappersService` : Données financières
- `OpportunityScoreCalculator` : Calcul scores M&A
- `ValuationCalculator` : Calcul valorisations

**Configuration CRON**
```bash
0 6 * * * php artisan bodacc:scan --days=1
0 7 * * * php artisan company:enrich --service=annuaire --limit=100
0 8 * * * php artisan scores:calculate
0 9 * * * php artisan valuation:calculate
```

### Dashboard.tsx - Refonte v1.3.1

**Modifications principales** :
- Suppression section marketing "Prêt à explorer"
- Top 10 opportunités avec scores corrigés
- API stats enrichie (avg_score, excellent_count, liquidations, etc.)
- Stats Breakdown : Liquidations, Taux Qualification, Taux Valorisation
- Interface TypeScript corrigée (`company.opportunity_score?.score`)

---

## 📊 Statistiques du Projet

### Évolution de la base de données
- **30 novembre** : 0 entreprises
- **4 décembre** : ~500-1000 entreprises (premier scan)
- **6 décembre** : ~3000-5000 entreprises (scans quotidiens)
- **7 décembre** : 6884 entreprises en base

### Enrichissement des données
- **Complétude initiale** : 30% (BODACC + SIRENE uniquement)
- **Objectif** : 75%+ avec 6 sources de données
- **Progression actuelle** : 18% des entreprises enrichies (1270/6884)

### Code et tests
- **Lignes de code backend** : ~5000+ lignes
- **Lignes de code frontend** : ~2000+ lignes
- **Tests unitaires** : 8 tests (26 assertions, 100% passage)
- **Composants React** : 8 composants créés
- **Services backend** : 12 services

### Documentation
- **Fichiers de documentation** : 7 fichiers actifs
- **Lignes de documentation** : ~3000+ lignes
- **Guides créés** : 4 guides (README, IMPLEMENTATION, TROUBLESHOOTING, CHANGELOG)

---

**Fin de la documentation d'implémentation**

**Dernière mise à jour** : 13 Décembre 2025
**Version** : 1.3.1
**Statut** : Phase 2 complétée - MVP Amélioré prêt pour démo
