# 🚀 Guide Rapide - Plateforme M&A

## Démarrage rapide

### 1. Lancer l'application
```bash
docker-compose up -d
```

### 2. Lancer le scheduler automatique (scans quotidiens)
```bash
docker-compose up -d scheduler
```

### 3. Scanner BODACC (première fois)
```bash
# Option A : Scan 7 jours (recommandé, rapide ~30-60min)
docker-compose exec app php artisan bodacc:scan --days=7

# Option B : Scan progressif
docker-compose exec app php artisan bodacc:scan --days=7    # Jour 1
docker-compose exec app php artisan bodacc:scan --days=14   # Jour 2
docker-compose exec app php artisan bodacc:scan --days=30   # Jour 3

# Option C : Scan complet 30 jours (long ~3-4h)
docker-compose exec app php -d max_execution_time=0 artisan bodacc:scan --deep
```

### 4. Accéder à l'interface
- Dashboard : http://localhost:8080
- Liste entreprises : http://localhost:8080/entreprise

---

## Commandes utiles

### Scans BODACC (dans Docker)
```bash
# Scan 7 jours (quotidien)
docker-compose exec app php artisan bodacc:scan

# Scan 14 jours
docker-compose exec app php artisan bodacc:scan --days=14

# Scan profond (30 jours)
docker-compose exec app php artisan bodacc:scan --deep

# Scan avec limite (pour tests)
docker-compose exec app php artisan bodacc:scan --limit=100
```

### Base de données
```bash
# Migrations
php artisan migrate

# Reset complet
php artisan migrate:fresh

# Voir données
php artisan tinker
>>> Company::count()
>>> ScanHistory::latest()->first()
```

### Docker
```bash
# Démarrer
docker-compose up -d

# Arrêter
docker-compose down

# Logs
docker-compose logs -f

# Reset complet
docker-compose down -v
```

---

## Scheduler automatique (scans quotidiens à 6h)

### Docker (RECOMMANDÉ) ⭐

Le scheduler tourne dans un container dédié avec `schedule:work`.

```bash
# Lancer le scheduler
docker-compose up -d scheduler

# Vérifier qu'il tourne
docker-compose ps | grep scheduler

# Voir les logs en temps réel
docker-compose logs -f scheduler

# Redémarrer
docker-compose restart scheduler
```

**Configuration** : Déjà fait dans `docker-compose.yml` et `bootstrap/app.php`

**Quand ?** : Chaque jour à 6h00 (Europe/Paris)

**Type** : Scan 7 jours automatique

### Vérifier la configuration
```bash
docker-compose exec app php artisan schedule:list
```

Devrait afficher :
```
0 6 * * * bodacc:scan .... Next Due: Tomorrow at 06:00
```

---

## Structure clé

```
app/
├── Console/Commands/ScanBodaccCommand.php   ← Commande scan
├── Services/
│   ├── Bodacc/BodaccScanner.php             ← Scanner BODACC
│   └── Company/CompanyQualifier.php         ← Qualification
└── Models/
    ├── Company.php                          ← Entreprises
    ├── BodaccAnnouncement.php               ← Annonces
    └── ScanHistory.php                      ← Historique scans

resources/js/pages/
├── Dashboard.tsx                            ← Dashboard KPIs
├── Entreprises.jsx                          ← Liste entreprises
└── EntrepriseDetails.jsx                   ← Détails entreprise
```

---

## APIs utilisées

### SIRENE (INSEE)
- URL : https://api.insee.fr/entreprises/sirene/V3.11
- Clé API : Dans `.env` → `INSEE_API_KEY`

### BODACC (OpenDataSoft)
- URL : https://public.opendatasoft.com/api
- Gratuit, pas de clé requise

---

## Données en base

### Voir statistiques rapides
```bash
php artisan tinker
```

```php
// Total entreprises
Company::count()

// Cibles (liquidation + redressement)
Company::where('is_target', true)->count()

// Liquidations
Company::where('health_status', 'liquidation')->count()

// Redressements
Company::where('health_status', 'judicial_recovery')->count()

// Dernier scan
ScanHistory::latest()->first()

// Historique scans
ScanHistory::orderBy('created_at', 'desc')->get()
```

---

## Résolution problèmes courants

### Docker ne démarre pas
```bash
# Arrêter tout
docker-compose down -v

# Vérifier port 3306 libre
sudo lsof -i :3306

# Redémarrer
docker-compose up -d
```

### Migration échoue
```bash
# Vérifier que MySQL est démarré
docker-compose ps

# Attendre 10s puis retry
php artisan migrate
```

### Hot reload Vite ne fonctionne pas
```bash
# Vérifier que Vite tourne
npm run dev

# Vérifier dans browser console si WS connecté
# Devrait voir : [vite] connected.
```

### Scan BODACC échoue
```bash
# Voir les logs
tail -f storage/logs/laravel.log

# Vérifier connexion API
curl "https://public.opendatasoft.com/api/records/1.0/search/?dataset=annonces-commerciales&rows=1"
```

---

## Documentation complète

### Fichiers de documentation

- **README.md** (ce fichier) : Guide de démarrage rapide
- **IMPLEMENTATION.md** : Documentation technique complète
  - Architecture détaillée
  - Schéma base de données
  - Flux de données complet
  - Historique du projet
  - Sessions de développement
- **TROUBLESHOOTING.md** : Guide de dépannage
  - 9 problèmes courants et solutions
  - Commandes de diagnostic
- **CHANGELOG.md** : Historique des versions
  - Toutes les modifications du projet
  - Format Keep a Changelog
- **DATA_ENRICHMENT_PLAN.md** : Plan d'enrichissement
  - 6 sources de données
  - Statut d'implémentation (60% complété)
- **projet.md** : Cahier des charges
  - Fonctionnalités futures
  - User stories

---

## Performance attendue

### Scan 7 jours (quotidien)
- Durée : **30-60 minutes**
- SIREN détectés : ~3000-5000
- Entreprises synchronisées : ~2500-4500
- Cibles : ~2000-3500

### Scan 30 jours (initial profond)
- Durée : **3-4 heures** (avec délais rate limit)
- SIREN détectés : ~15000-20000
- Entreprises synchronisées : ~12000-18000
- Cibles : ~10000-15000

**Note** : Les délais sont dus au respect du rate limit API SIRENE (500ms entre chaque requête).

### Protections intégrées
- ✅ Délai 500ms entre appels API SIRENE
- ✅ Détection automatique rate limit (429)
- ✅ Pause automatique 60s + retry
- ✅ Sauvegarde progression tous les 100 entreprises
- ✅ Pas de doublons (updateOrCreate)

---

## Routes principales

### Web
- `/` - Dashboard avec KPIs
- `/entreprise` - Liste entreprises
- `/entreprise/{siren}` - Détails entreprise

### API
- `GET /api/companies` - Liste paginée
- `GET /api/companies/stats` - Statistiques globales
- `GET /api/companies/{siren}` - Détails entreprise
- `POST /companies/search` - Recherche par SIREN

---

## Contact / Support

**Logs** : `storage/logs/laravel.log`
**Debug** : `php artisan tinker`
**Scheduler** : `php artisan schedule:list`
