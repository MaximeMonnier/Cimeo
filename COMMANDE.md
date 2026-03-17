# COMMANDE.md — Référence des commandes Docker

> Toutes les commandes à lancer depuis la racine du projet.
> Préfixe commun : `docker-compose exec app php artisan`

---

## Lancer l'application

```bash
docker-compose up -d          # Démarrer tous les conteneurs
docker-compose down           # Arrêter
docker-compose logs -f        # Logs en temps réel
docker-compose logs -f app    # Logs du conteneur PHP uniquement
```

---

## 1. Scans BODACC (procédures collectives)

| Commande | Description |
|----------|-------------|
| `bodacc:scan` | Scan des 7 derniers jours (défaut) |
| `bodacc:scan --days=14` | Scan des 14 derniers jours |
| `bodacc:scan --deep` | Scan profond 30 jours |
| `bodacc:scan --limit=50` | Limiter à 50 entreprises (test) |

```bash
# Scan standard (7 jours)
docker-compose exec app php artisan bodacc:scan

# Scan étendu
docker-compose exec app php artisan bodacc:scan --days=14
docker-compose exec app php artisan bodacc:scan --deep

# Test rapide (50 entreprises)
docker-compose exec app php artisan bodacc:scan --limit=50
```

### Scan BODACC par année (Module Cessions — cessions de fonds, modifications, radiations)

```bash
# Scanner une année complète
docker-compose exec app php artisan bodacc:scan-year 2025

# Scanner seulement un mois
docker-compose exec app php artisan bodacc:scan-year 2025 --month=3

# Scanner une plage d'années
docker-compose exec app php artisan bodacc:scan-year --from-year=2022 --to-year=2024

# Filtrer par type d'annonce
docker-compose exec app php artisan bodacc:scan-year 2025 --type=bodacc_a       # Cessions de fonds
docker-compose exec app php artisan bodacc:scan-year 2025 --type=bodacc_b_modif # Modifications
docker-compose exec app php artisan bodacc:scan-year 2025 --type=bodacc_b_rad   # Radiations

# Options utiles
docker-compose exec app php artisan bodacc:scan-year 2025 --dry-run             # Simulation (pas d'écriture)
docker-compose exec app php artisan bodacc:scan-year 2025 --resume              # Reprendre depuis checkpoint
docker-compose exec app php artisan bodacc:scan-year 2025 --force               # Forcer un re-scan complet
docker-compose exec app php artisan bodacc:scan-year 2025 --batch-size=50       # Pages de 50 enregistrements
docker-compose exec app php artisan bodacc:scan-year 2025 --debug               # Affiche les URLs d'API
```

---

## 2. Enrichissement des données (GRATUIT)

À lancer dans cet ordre pour enrichir progressivement la base.

### 2.1 Annuaire Entreprises — adresse, effectifs, NAF

```bash
# Enrichir toutes les entreprises non encore enrichies
docker-compose exec app php artisan enrich:annuaire

# Limiter le nombre d'entreprises
docker-compose exec app php artisan enrich:annuaire --limit=500

# Enrichir un SIREN spécifique
docker-compose exec app php artisan enrich:annuaire --siren=123456789

# Forcer le ré-enrichissement (même si déjà fait)
docker-compose exec app php artisan enrich:annuaire --force
docker-compose exec app php artisan enrich:annuaire --force --limit=1000
```

### 2.2 Legifrance — raisons de difficulté

```bash
docker-compose exec app php artisan enrich:legifrance
```

### 2.3 BOAMP — timeline des procédures (dates clés)

```bash
docker-compose exec app php artisan enrich:boamp
```

### 2.4 BODACC + SIRENE combiné

```bash
docker-compose exec app php artisan enrich:bodacc-sirene
```

### 2.5 INPI — brevets et marques

```bash
# Via commande dédiée INPI
docker-compose exec app php artisan enrich:inpi

# Via BODACC + INPI combiné
docker-compose exec app php artisan enrich:bodacc-inpi
```

### 2.6 Géocodage des adresses (API BAN)

```bash
docker-compose exec app php artisan enrich:geocode --limit=500
docker-compose exec app php artisan enrich:geocode              # Tous (sans limite)
```

---

## 3. Enrichissement Pappers (PAYANT ~0.10€/appel)

> **Budget restant estimé : ~552€** — Utiliser avec parcimonie.
> Enrichit les dirigeants et données financières (CA, bilan, profitabilité).

```bash
# Standard : top 500 opportunités avec score >= 60 (recommandé)
docker-compose exec app php artisan opportunities:enrich --limit=500 --min-score=60 --delay=500 --skip-closed

# Simulation avant d'enrichir (0 appel Pappers)
docker-compose exec app php artisan opportunities:enrich --dry-run --limit=500 --min-score=60

# Enrichir les excellents uniquement (score >= 75)
docker-compose exec app php artisan opportunities:enrich --limit=200 --min-score=75 --delay=500 --skip-closed

# Ré-enrichir des entreprises déjà enrichies (--force)
docker-compose exec app php artisan opportunities:enrich --limit=100 --min-score=60 --force --delay=500

# Options disponibles :
#   --limit=N        Nombre d'entreprises à enrichir (défaut: 500)
#   --min-score=N    Score minimum requis (défaut: 60)
#   --delay=N        Délai en ms entre appels API (défaut: 500)
#   --force          Ré-enrichir même les entreprises déjà enrichies
#   --skip-closed    Ignorer les entreprises fermées/inactives
#   --dry-run        Simulation sans appel API
```

---

## 4. Scoring M&A (0-100 points)

```bash
# Calculer les scores manquants (nouveaux uniquement)
docker-compose exec app php artisan scoring:calculate

# Limiter le nombre d'entreprises traitées
docker-compose exec app php artisan scoring:calculate --limit=100

# Forcer le recalcul de tous les scores (même existants)
docker-compose exec app php artisan scoring:calculate --force

# Recalcul depuis un ID spécifique (reprise après interruption)
docker-compose exec app php artisan scoring:calculate --min-id=1500

# Recalcul des scores avec données financières Pappers (après enrichissement Pappers)
docker-compose exec app php artisan scores:recalculate-with-financials
docker-compose exec app php artisan scores:recalculate-with-financials --limit=500
docker-compose exec app php artisan scores:recalculate-with-financials --dry-run  # Simulation
```

---

## 5. Valorisation automatique

```bash
# Calculer les valorisations manquantes (cibles M&A uniquement, recommandé)
docker-compose exec app php artisan valuation:calculate --only-targets

# Valoriser les meilleures opportunités uniquement (score >= 60)
docker-compose exec app php artisan valuation:calculate --only-targets --min-score=60

# Simulation sans sauvegarde
docker-compose exec app php artisan valuation:calculate --only-targets --dry-run

# Forcer le recalcul de toutes les valorisations
docker-compose exec app php artisan valuation:calculate --only-targets --force

# Limiter le nombre d'entreprises
docker-compose exec app php artisan valuation:calculate --only-targets --limit=500

# Options disponibles :
#   --only-targets   Uniquement les cibles M&A (is_target=true)
#   --min-score=N    Score minimum (nécessite --only-targets)
#   --force          Recalculer même si valorisation existante
#   --dry-run        Simulation sans sauvegarde
#   --limit=N        Nombre d'entreprises maximum
```

---

## 6. Pipeline complet — enrichir la base à 100%

Ordre recommandé pour une mise à jour complète de la base :

```bash
# ÉTAPE 1 — Scanner les nouvelles procédures BODACC
docker-compose exec app php artisan bodacc:scan --days=7

# ÉTAPE 2 — Enrichir les données de base (gratuit, toutes les entreprises)
docker-compose exec app php artisan enrich:annuaire
docker-compose exec app php artisan enrich:legifrance
docker-compose exec app php artisan enrich:boamp
docker-compose exec app php artisan enrich:geocode --limit=500

# ÉTAPE 3 — Enrichir INPI (brevets/marques, gratuit)
docker-compose exec app php artisan enrich:inpi

# ÉTAPE 4 — Calculer les scores M&A
docker-compose exec app php artisan scoring:calculate

# ÉTAPE 5 — Enrichissement Pappers (PAYANT — uniquement les meilleures opportunités)
docker-compose exec app php artisan opportunities:enrich --limit=500 --min-score=60 --delay=500 --skip-closed

# ÉTAPE 6 — Recalculer les scores avec les données financières Pappers
docker-compose exec app php artisan scores:recalculate-with-financials

# ÉTAPE 7 — Calculer les valorisations
docker-compose exec app php artisan valuation:calculate --only-targets --min-score=60
```

---

## 7. Maintenance

```bash
# Rapport de couverture des données
docker-compose exec app php artisan data:coverage-report

# Simuler la purge des entreprises supprimées depuis plus de 90 jours
docker-compose exec app php artisan companies:purge --dry-run

# Purger définitivement les entreprises soft-deleted depuis plus de 90 jours
docker-compose exec app php artisan companies:purge --days=90

# Vider le cache (dashboard + analytics)
docker-compose exec app php artisan cache:clear

# Voir les crons configurés
docker-compose exec app php artisan schedule:list

# Tinker (console interactive)
docker-compose exec app php artisan tinker
```

---

## 8. Crons automatiques (planifiés)

Ces commandes se lancent **automatiquement** sans intervention manuelle.

| Heure | Fréquence | Commande | Description |
|-------|-----------|----------|-------------|
| 00h00 | Quotidien | `scoring:calculate` | Recalcul scores M&A (nouveaux uniquement) |
| 01h00 | Quotidien | `valuation:calculate --only-targets` | Calcul valorisations nouvelles cibles |
| 02h00 | 1er du mois | `companies:purge --days=90` | Purge définitive soft-deletes > 90j |
| 03h00 | Quotidien | `enrich:geocode --limit=500` | Géocodage adresses (API BAN) |
| 04h00 | Quotidien | `companies:enrich-inpi --limit=4000` | Capital + dirigeant (INPI/RNE, quota 10k/j) |
| 09h00 | Lundi | `data:coverage-report` | Rapport de couverture des données |
| 11h00 | Quotidien | `bodacc:scan --days=7` | Scan procédures collectives BODACC |
| 12h00 | Quotidien | `enrich:annuaire` | Adresse + effectifs + NAF (Annuaire Entreprises) |
| 13h00 | Quotidien | `enrich:boamp` | Timeline procédures (dates clés) |
| 14h00 | Quotidien | `bodacc:enrich-sirene --year=AAAA` | SIRENE des cessions (Module Cessions) |
| — | Horaire | `cache:prune-stale-tags` | Nettoyage cache |
| — | Toutes les 5 min | Health check | Log interne total/cibles |

> Pour forcer l'exécution manuelle du scheduler :
> ```bash
> docker-compose exec app php artisan schedule:run
> ```

---

## 9. Debug & vérifications rapides

```bash
# Stats globales via Tinker
docker-compose exec app php artisan tinker --execute="
echo 'Total : ' . App\Models\Company::count() . PHP_EOL;
echo 'Cibles : ' . App\Models\Company::where('is_target', true)->count() . PHP_EOL;
echo 'Scores calculés : ' . App\Models\Company::has('opportunityScore')->count() . PHP_EOL;
echo 'Valorisations : ' . App\Models\Company::has('valuation')->count() . PHP_EOL;
echo 'Enrichis Pappers : ' . App\Models\Company::has('financialData')->count() . PHP_EOL;
echo 'Dernier scan : ' . App\Models\ScanHistory::latest()->first()->started_at . PHP_EOL;
"

# Logs Docker en temps réel
docker-compose logs -f app

# Statut des conteneurs
docker-compose ps
```
