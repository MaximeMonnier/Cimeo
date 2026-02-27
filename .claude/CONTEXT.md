# Contexte Projet - Plateforme M&A
**Version** : 1.3.1 | **Date** : 13 Décembre 2025 | **Statut** : Production Ready

---

## Présentation

Plateforme d'identification et d'analyse d'entreprises françaises en difficulté (liquidations, redressements judiciaires) à des fins M&A. Cible les PME < 5M€ CA.

**Données sources :** BODACC (procédures collectives), SIRENE/INSEE (identité légale), Annuaire Entreprises, Legifrance, BOAMP, Pappers (payant, 0.10€/appel).

---

## Stack Technique

- **Backend** : Laravel 12 (PHP), Saloon (HTTP client), MySQL
- **Frontend** : React 19 + Inertia.js + TypeScript + Shadcn UI + Tailwind
- **Infra** : Docker + Docker Compose
- **Scheduler** : container `scheduler` avec `php artisan schedule:work`

---

## État Actuel (13 déc 2025)

| Métrique | Valeur |
|----------|--------|
| Entreprises en base | 6 889 |
| Scores M&A calculés | 4 588 (66.6%) |
| Valorisations | 2 347 (51.1% des scores) |
| Opportunités excellentes (80-100) | 430 |
| Opportunités good (60-79) | 1 546 |
| Liquidations | 3 862 |
| Score moyen | 60.4/100 |

### Fonctionnalités implémentées ✅
- Scanner BODACC automatique (cron 11h quotidien)
- Enrichissement Annuaire Entreprises / Legifrance / BOAMP (cron toutes les 4h)
- Système de scoring (attractivité secteur, taille, stade procédure, localisation, âge)
- Système de valorisation : 3 méthodes (multiples effectifs, multiples CA, patrimoniale)
- Dashboard avec KPIs + Analytics (carte France interactive, charts sectoriels/temporels)
- Filtres avancés multi-critères sur page Opportunités (react-select, rc-slider)
- Export CSV avec filtres appliqués
- Guide intégré (onglet Fonctionnement + onglet Référence Technique)

### Reste à faire ⏳
- Watchlist/Favoris (table `companies_watchlist` + bouton par entreprise)
- Enrichissement Pappers pour augmenter le taux de valorisation (552€ budget dispo)
- Tests automatisés (PHPUnit + Jest)
- Export PDF des opportunités
- Alertes email nouvelles opportunités

---

## Architecture Fichiers Clés

```
app/
├── Console/Commands/ScanBodaccCommand.php   # Commande scan BODACC
├── Services/
│   ├── Bodacc/BodaccScanner.php             # Scanner avec pagination
│   ├── Company/CompanyQualifier.php         # Qualification santé
│   ├── Company/CompanySynchronizer.php      # Sync données SIRENE
│   └── Valuation/ValuationCalculator.php    # Valorisation (3 méthodes)
├── Http/Controllers/
│   ├── Company/CompanyController.php        # CRUD + stats
│   └── AnalyticsController.php             # Données analytics
├── Models/
│   ├── Company.php                          # Modèle principal
│   ├── BodaccAnnouncement.php               # Annonces BODACC
│   └── ScanHistory.php                      # Historique scans

resources/js/pages/
├── Dashboard.tsx                            # KPIs + top opportunités
├── Entreprises.jsx                          # Liste filtrée
├── EntrepriseDetails.jsx                    # Fiche détaillée
├── Analytics.tsx                            # Carte + charts
├── Opportunites.jsx                         # Page M&A + filtres
└── Guide.tsx                                # Doc associés + tech (1393 lignes)

resources/js/components/
├── charts/TimelineChart.tsx                 # Évolution temporelle
├── charts/GeographicMap.tsx                 # Carte France (react-leaflet)
├── charts/SectorChart.tsx                   # Top 10 secteurs
└── enrichment/
    ├── DifficultyReasonsCard.tsx
    ├── ProcedureTimelineCard.tsx
    ├── FinancialDataCard.tsx
    ├── OfficersListCard.tsx
    └── ValuationCard.tsx
```

### Tables BDD principales

| Table | Description |
|-------|-------------|
| `companies` | Entreprises (SIREN, nom, santé, score, coords) |
| `bodacc_announcements` | Annonces BODACC brutes |
| `scan_histories` | Historique des scans |
| `company_valuations` | Valorisations calculées |
| `difficulty_reasons` | Raisons de difficulté (Legifrance) |
| `procedure_timeline` | Événements procédure (BOAMP) |
| `financial_data` | Données financières (Pappers) |
| `company_officers` | Dirigeants |

---

## Commandes Artisan Essentielles

```bash
# Lancer l'application
docker-compose up -d

# Scan BODACC (7 jours, quotidien)
docker-compose exec app php artisan bodacc:scan
docker-compose exec app php artisan bodacc:scan --days=14
docker-compose exec app php artisan bodacc:scan --deep   # 30 jours

# Enrichissement
docker-compose exec app php artisan enrich:annuaire
docker-compose exec app php artisan enrich:legifrance
docker-compose exec app php artisan enrich:boamp

# Valorisation
docker-compose exec app php artisan valuation:calculate
docker-compose exec app php artisan valuation:calculate --limit=10

# Scheduler automatique
docker-compose up -d scheduler
docker-compose exec app php artisan schedule:list

# Stats BDD
docker-compose exec app php artisan tinker
>>> Company::count()
>>> Company::where('is_target', true)->count()
>>> ScanHistory::latest()->first()
```

### URLs locales
- Dashboard : http://localhost:8080
- Entreprises : http://localhost:8080/entreprise
- Analytics : http://localhost:8080/analytics
- Opportunités : http://localhost:8080/opportunites

### Routes API
- `GET /api/companies` — liste paginée
- `GET /api/companies/stats` — stats globales
- `GET /api/companies/{siren}` — détails
- `GET /api/companies/{company}/enrichment` — données enrichies
- `POST /companies/search` — recherche par SIREN
- `GET /analytics` — données analytics

---

## Dépannage Courant

### Scan s'arrête à 10-20%
→ Rate limit SIRENE. Utiliser `--days=7` au lieu de `--deep`. Le système gère automatiquement les 429 (pause 60s + retry).

### Docker ne démarre pas
```bash
docker-compose down -v && docker-compose up -d
```

### Score affiché "--/100"
→ Accéder via `company.opportunity_score?.score` (relation, pas colonne directe).

### Migration échoue
→ Attendre que MySQL soit prêt : `docker-compose ps` puis retry.

### Logs
```bash
docker-compose logs -f
# ou
tail -f storage/logs/laravel.log
```

---

## Scoring M&A (formule)

| Critère | Points max |
|---------|-----------|
| Attractivité secteur (NAF) | 30 |
| Taille entreprise (effectifs) | 25 |
| Stade procédure | 20 |
| Localisation | 15 |
| Âge entreprise | 10 |
| Bonus financiers | +18 |

## Valorisation — Méthodes

| Méthode | Données requises | Coefficient santé |
|---------|-----------------|------------------|
| Multiples effectifs | `effectifs` (dispo) | liquidation: 0.20, redressement: 0.50 |
| Multiples CA | CA (Pappers) | idem |
| Patrimoniale | Bilan actif/passif | liquidation: 0.30, saine: 1.0 |

---

## Sources de Données Externes

| Source | Usage | Coût | Statut |
|--------|-------|------|--------|
| BODACC | Procédures collectives | Gratuit | ✅ En prod |
| SIRENE (INSEE) | Identité légale | Gratuit | ✅ En prod |
| Annuaire Entreprises | Adresse, effectifs, NAF | Gratuit | ✅ En prod |
| Legifrance | Raisons de difficulté | Gratuit | ✅ En prod |
| BOAMP | Événements procédure | Gratuit | ✅ En prod |
| Pappers | Financiers + dirigeants | 0.10€/appel (49€/mois Plan Pro) | ⏳ Budget 552€ dispo |

**Pappers Plan Pro (49€/mois)** = 10 000 req/mois = optimal pour enrichir les 6 889 entreprises en 1 mois.
Données disponibles : CA, résultat net, capitaux propres, dettes, trésorerie, effectifs, dirigeants.
