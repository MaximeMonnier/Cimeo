# TICKETS — Enrichissement & Nouvelles Sources de Données

> Ce fichier liste les tickets d'amélioration du module d'enrichissement de la plateforme M&A.
> Chaque ticket contient un contexte, un objectif, et un **prompt prêt à copier-coller** pour le faire réaliser par une IA (Claude Code, etc.).
> **Stack :** Laravel 12 / PHP 8.3 + Saloon HTTP client + MySQL 5.7 + React 19 / TypeScript / Inertia.js

---

## Priorités

| #    | Ticket                                | Effort | Coût    | Impact                       |
| ---- | ------------------------------------- | ------ | ------- | ---------------------------- |
| T-01 | Géocodage BAN (lat/lng)               | S      | Gratuit | Carte plus précise           |
| T-02 | Vraie API Legifrance DILA             | M      | Gratuit | Meilleurs difficulty_reasons |
| T-03 | Infogreffe — bilans PDF publics       | M      | Gratuit | +30% couverture valorisation |
| T-04 | BODACC historique 2022-2024           | S      | Gratuit | +x2 base entreprises         |
| T-05 | Enrichissement Pappers top 500        | S      | ~50€    | Valorisation 51% → 80%       |
| T-06 | Geocodage en masse + clustering carte | M      | Gratuit | UX carte améliorée           |

---

## T-01 — Géocodage BAN (Base Adresse Nationale)

**Priorité :** Haute | **Effort :** S (1-2h) | **Coût :** Gratuit

### Contexte

Beaucoup d'entreprises en base ont une adresse textuelle (`address`, `postal_code`, `city`) mais pas de coordonnées GPS (`latitude`, `longitude`). La carte (`GeographicMap.tsx`) ne peut donc pas les positionner avec précision.

L'API BAN (`https://api-adresse.data.gouv.fr/search/`) est gratuite, sans clé, très rapide et retourne lat/lng à partir d'une adresse texte.

### Objectif

- Créer un service `BanGeocoderService.php`
- Créer une commande `enrich:geocode`
- Migrer pour ajouter `latitude` et `longitude` sur la table `companies`
- Enregistrer l'enrichissement dans `enrichment_logs`

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / PHP 8.3.

CONTEXTE :
- La table `companies` a les colonnes : address (string), postal_code (string), city (string)
- Il manque les colonnes latitude (decimal 10,7) et longitude (decimal 10,7)
- L'API BAN est disponible sans authentification : GET https://api-adresse.data.gouv.fr/search/?q={adresse}&postcode={cp}&limit=1
- Le projet utilise Saloon comme HTTP client (voir app/Http/Integrations/ pour des exemples)
- Les services d'enrichissement sont dans app/Services/ (ex: AnnuaireEntreprisesService.php pour le pattern)
- Les commandes Artisan sont dans app/Console/Commands/ (ex: EnrichFromAnnuaireCommand.php pour le pattern)
- Chaque enrichissement doit logger dans la table enrichment_logs (voir EnrichmentLog model)

TRAVAIL DEMANDÉ :
1. Créer la migration pour ajouter latitude (decimal 10,7, nullable) et longitude (decimal 10,7, nullable) à la table companies
2. Créer app/Http/Integrations/BanConnector/ avec :
   - BanConnector.php (base URL: https://api-adresse.data.gouv.fr)
   - GetGeocodeRequest.php (GET /search/ avec params q, postcode, limit=1)
3. Créer app/Services/BanGeocoderService.php avec :
   - enrichCompany(Company $company): bool — appelle BAN, met à jour lat/lng, retourne true si succès
   - enrichCompanies(int $limit = 500): array — batch avec 100ms entre requêtes, retourne stats
   - Ignorer les entreprises sans adresse ou déjà géocodées
   - Logger dans enrichment_logs (source='ban', status='success'|'failed', records_processed, duration_ms)
4. Créer app/Console/Commands/EnrichGeocodeCommand.php :
   - Signature : enrich:geocode {--limit=500} {--force}
   - --force : re-géocode même si lat/lng déjà présents
   - Affiche progression avec output()->progressBar()
5. Ajouter latitude et longitude dans Company.php ($fillable + $casts en float)
6. Enregistrer la commande dans app/Console/Kernel.php avec schedule daily

Respecte les conventions du projet : use Saloon pour les connecteurs HTTP, log dans enrichment_logs, même pattern que EnrichFromAnnuaireCommand.php.
```

---

## T-02 — Vraie API Legifrance DILA

**Priorité :** Haute | **Effort :** M (3-4h) | **Coût :** Gratuit (clé sur developer.api.dila.fr)

### Contexte

Le service `LegifranceService.php` actuel est un faux-semblant : il ne fait **pas** d'appel à l'API Legifrance. Il re-mappe simplement les catégories BODACC déjà en base en `difficulty_reasons`. Les raisons de difficulté sont donc très génériques (insolvency, liquidity_crisis) et peu informatives.

L'API officielle DILA (`https://api.piste.gouv.fr/dila/legifrance/lf-engine-app/`) donne accès aux textes de jugements et aux publications BODACC enrichies.

Variables d'environnement à ajouter : `DILA_CLIENT_ID`, `DILA_CLIENT_SECRET` (OAuth2 client credentials).

### Objectif

- Remplacer l'implémentation actuelle de `LegifranceService.php` par un vrai appel API
- Extraire les raisons de difficulté depuis les vrais textes de jugements
- Enrichir les champs `source_excerpt` avec du texte judiciaire réel

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / PHP 8.3.

CONTEXTE :
- Le fichier app/Services/LegifranceService.php existe mais n'appelle pas vraiment l'API Legifrance.
  Il parse les bodacc_announcements déjà en base. C'est un hack temporaire à remplacer.
- La table difficulty_reasons (HasMany sur Company) stocke : reason (enum), confidence (float), source_type, source_excerpt, detected_date
- Les reasons possibles : insolvency, liquidity_crisis, debt_burden, operational_failure, market_loss, fraud, unknown
- L'API DILA Legifrance utilise OAuth2 client credentials :
  Token : POST https://sandbox-oauth.piste.gouv.fr/api/oauth/token (ou prod: oauth.piste.gouv.fr)
  Recherche BODACC : POST https://api.piste.gouv.fr/dila/legifrance/lf-engine-app/search
  Corps : {"recherche": {"champs": [{"typeChamp": "ALL", "valeur": "{siren}"}], "pageNumber": 1, "pageSize": 10, "sort": "PERTINENCE", "typePagination": "DEFAUT"}, "fond": "BODACC"}
- Variables d'env : DILA_CLIENT_ID, DILA_CLIENT_SECRET (à ajouter dans .env.example)
- Le projet utilise Saloon pour les connecteurs HTTP (voir app/Http/Integrations/ pour des exemples)

TRAVAIL DEMANDÉ :
1. Créer app/Http/Integrations/Dila/ avec :
   - DilaConnector.php (base URL: https://api.piste.gouv.fr/dila/legifrance/lf-engine-app, OAuth2 avec token mis en cache Laravel 55min)
   - SearchBodaccRequest.php (POST /search avec le corps JSON ci-dessus, paramètre siren)
2. Réécrire app/Services/LegifranceService.php :
   - enrichCompany(Company $company): bool
     → Appelle l'API avec le SIREN
     → Parse les résultats : extraire texte, détecter les raisons via mots-clés (insolvabilité, cessation de paiements, redressement, liquidation, fraude, etc.)
     → Créer/mettre à jour les difficulty_reasons (updateOrCreate sur company_id + reason)
     → Assigner confidence selon la correspondance (exacte=0.95, partielle=0.75)
     → Logger dans enrichment_logs
   - enrichCompanies(int $limit = 200): array — batch avec 500ms entre requêtes
   - Fallback : si l'API échoue (429, 503), logger l'erreur et retourner false sans exception
3. Ajouter DILA_CLIENT_ID= et DILA_CLIENT_SECRET= dans .env.example avec un commentaire explicatif
4. La commande enrich:legifrance existe déjà (EnrichFromLegifranceCommand.php), ne pas la modifier

Respecte les conventions : Saloon pour HTTP, cache Laravel pour le token OAuth2, même structure que PappersService.php.
```

---

## T-03 — Infogreffe — Bilans PDF publics

**Priorité :** Haute | **Effort :** M (4-6h) | **Coût :** Gratuit (clé API sur data.infogreffe.fr)

### Contexte

La valorisation ne couvre que 51% des entreprises scorées, car les méthodes CA et patrimoniale nécessitent des données financières (actuellement seulement via Pappers à 0.10€/appel). Infogreffe met à disposition une API publique permettant de lister et télécharger les dépôts de comptes annuels (bilans PDF) pour les entreprises au RCS.

L'objectif est de récupérer gratuitement les métadonnées financières (chiffre d'affaires, résultat) disponibles dans ces bilans pour enrichir `financial_data` sans passer par Pappers.

### Objectif

- Intégrer l'API Infogreffe pour lister les dépôts de comptes d'une entreprise
- Extraire les données disponibles (exercice, dates) et les stocker
- Augmenter la couverture de valorisation sans coût supplémentaire

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / PHP 8.3.

CONTEXTE :
- La table financial_data (HasMany sur Company via company_id) stocke : fiscal_year (int), fiscal_year_end (date), revenue, gross_profit, profit, total_assets, equity, employees, source (string)
- La valorisation échoue si financial_data est vide — seule la méthode "multiples effectifs" fonctionne alors
- L'API Infogreffe Open Data : https://data.infogreffe.fr/api/
  → Lister les dépôts d'une entreprise : GET https://data.infogreffe.fr/api/records/1.0/search/?dataset=comptes-annuels&q={siren}&rows=10
  → Réponse JSON avec : annee_cloture, chiffre_affaires, resultat_net, total_bilan (quand disponibles)
  → Certains champs peuvent être null si non publiés
- Variable d'env à ajouter : INFOGREFFE_API_KEY (gratuit sur data.infogreffe.fr, en attente d'approbation possible)
  → Sans clé : utiliser les endpoints open data sans auth (rate limit plus strict ~100/h)
- Le projet utilise Saloon (voir app/Http/Integrations/ pour pattern)
- Voir app/Services/PappersService.php pour le pattern de création de financial_data

TRAVAIL DEMANDÉ :
1. Créer app/Http/Integrations/Infogreffe/ avec :
   - InfogreffeConnector.php (base URL: https://data.infogreffe.fr, API key optionnelle en header si INFOGREFFE_API_KEY défini)
   - GetComptesAnnuelsRequest.php (GET /api/records/1.0/search/ avec params dataset, q={siren}, rows=10)
2. Créer app/Services/InfogreffeService.php avec :
   - enrichCompany(Company $company): bool
     → Récupère les dépôts de comptes pour le SIREN
     → Pour chaque exercice : crée/met à jour financial_data (updateOrCreate sur company_id + fiscal_year)
     → Mapper : annee_cloture → fiscal_year, chiffre_affaires → revenue, resultat_net → profit, total_bilan → total_assets
     → source = 'infogreffe'
     → Ne pas écraser les données Pappers (si source='pappers' existe pour cet exercice, skip)
     → Logger dans enrichment_logs
   - enrichCompanies(int $limit = 500): array — batch avec 1s entre requêtes (rate limit conservatif)
3. Créer app/Console/Commands/EnrichFromInfogreffeCommand.php :
   - Signature : enrich:infogreffe {--limit=500} {--min-score=40} {--force}
   - Cible les entreprises is_target=true sans financial_data ou avec seulement source='infogreffe' ancienne
4. Ajouter INFOGREFFE_API_KEY= dans .env.example avec commentaire
5. Ajouter la route API on-demand dans routes/web.php :
   POST /api/companies/{siren}/enrich/infogreffe → MesDonneesController@enrichInfogreffe
   (même pattern que les routes enrich/annuaire, enrich/pappers existantes)

Respecte les conventions : Saloon, enrichment_logs, pattern PappersService.php pour financial_data.
```

---

## T-04 — BODACC Historique 2022-2024

**Priorité :** Moyenne | **Effort :** S (2-3h) | **Coût :** Gratuit

### Contexte

Le scan BODACC ne remonte qu'à 7-30 jours. La commande `bodacc:scan-year` existe déjà mais n'est pas planifiée et semble peu utilisée. Scanner les années 2022, 2023 et 2024 permettrait de multiplier par 3-4 la base d'entreprises et de récupérer des opportunités "fraîches" passées sous le radar.

### Objectif

- Utiliser et améliorer `BodaccScanYearCommand` pour scanner les années manquantes
- S'assurer que les doublons SIREN sont bien gérés (updateOrCreate)
- Ajouter un mécanisme de reprise en cas d'interruption (checkpoint par mois)

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / PHP 8.3.

CONTEXTE :
- La commande bodacc:scan-year existe dans app/Console/Commands/BodaccScanYearCommand.php
- Le scanner est dans app/Services/Bodacc/BodaccScanner.php
- Les insertions utilisent updateOrCreate sur le champ siren (pas de doublons)
- La table scan_history enregistre les scans effectués (voir ScanHistory model)
- Le BODACC API : GET https://data.bodacc.fr/api/explore/v2.1/catalog/datasets/annonces-commerciales/records?where=dateparution>={date}&limit=100
- On veut scanner 3 années : 2022, 2023, 2024, mois par mois pour éviter les timeouts

TRAVAIL DEMANDÉ :
1. Lire BodaccScanYearCommand.php et BodaccScanner.php pour comprendre l'implémentation actuelle
2. Améliorer BodaccScanYearCommand.php :
   - Ajouter option --month=1..12 pour scanner un mois spécifique (reprise)
   - Ajouter option --from-year=2022 --to-year=2024 pour scanner une plage d'années
   - Ajouter vérification dans scan_history : si le couple (year, month) est déjà scanné avec status='completed', skip (sauf --force)
   - Sauvegarder un checkpoint dans scan_history pour chaque mois traité
   - Afficher progression : "Scanning 2023-03... 847 nouvelles entreprises, 23 mises à jour"
3. S'assurer que BodaccScanner gère correctement les grandes plages de dates (pagination jusqu'à 10k résultats par mois)
4. Créer une commande wrapper bodacc:backfill avec signature :
   - bodacc:backfill {--from=2022} {--to=2024} {--skip-existing}
   - Lance le scan year/month par year/month avec 2s de pause entre chaque mois
   - Affiche un résumé final : total nouvelles entreprises, total mises à jour, durée totale

Ne modifie pas la logique de CompanyQualifier ni de CompanyAggregator — elle s'applique automatiquement.
Respecte les conventions : logging dans scan_history, rate limiting 200ms entre requêtes BODACC.
```

---

## T-05 — Enrichissement Pappers Top 500

**Priorité :** Moyenne | **Effort :** S (1h) | **Coût :** ~50€ (budget disponible ~552€)

### Contexte

Seulement 482 entreprises sont enrichies avec Pappers (financiers complets). La commande `opportunities:enrich` existe déjà et fonctionne. Il faut juste la lancer avec les bons paramètres et s'assurer que le recalcul des scores et valorisations suit.

La couverture de valorisation passerait de 51% à 80%+ après cet enrichissement.

### Objectif

- Documenter et sécuriser le process d'enrichissement Pappers en batch
- Ajouter un mode "dry-run" pour estimer le coût avant de lancer
- Créer un script shell de bout en bout

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / PHP 8.3.

CONTEXTE :
- La commande opportunities:enrich existe dans app/Console/Commands/EnrichTopOpportunities.php
  Signature : opportunities:enrich {--limit=500} {--min-score=60} {--delay=500} {--force} {--skip-closed}
- Chaque appel Pappers coûte ~0.10€. Budget disponible : ~552€ (donc ~5500 appels max)
- Environ 4106 entreprises is_target=true non encore enrichies avec Pappers
- Après enrichissement : lancer scoring:calculate puis valuation:calculate puis scores:recalculate-with-financials

TRAVAIL DEMANDÉ :
1. Ajouter l'option --dry-run à EnrichTopOpportunities.php :
   - Ne fait aucun appel API
   - Affiche : "X entreprises éligibles, coût estimé : Y€ (Z appels Pappers)"
   - Sélectionne selon les mêmes filtres que le mode réel (is_target, score >= min-score, non enrichies)
2. Ajouter l'option --budget=50 (en euros) :
   - Calcule automatiquement le --limit correspondant (budget / 0.10)
   - Affiche "Budget 50€ = 500 appels max" avant de démarrer
3. Ajouter un rapport final après le batch :
   - Entreprises enrichies avec succès / en erreur
   - Coût réel estimé
   - Recommandation : "Lancez maintenant : php artisan scoring:calculate && php artisan valuation:calculate"
4. Ne pas modifier la logique d'enrichissement elle-même (PappersService.php)

Respecte les conventions existantes du projet.
```

---

## T-06 — Géocodage en masse + Clustering carte amélioré

**Priorité :** Moyenne | **Effort :** M (3-4h) | **Coût :** Gratuit

### Contexte

Après implémentation de T-01 (BAN), la plupart des entreprises auront des coordonnées GPS. La carte (`GeographicMap.tsx`) peut alors être améliorée pour afficher des clusters dynamiques avec comptage, et zoomer sur les entreprises individuelles à partir d'un certain niveau de zoom.

### Objectif

- Lancer le géocodage en masse (dépend de T-01)
- Améliorer `GeographicMap.tsx` avec clustering `react-leaflet-cluster`
- Améliorer `AnalyticsController.php` pour retourner lat/lng dans `companiesMap()`

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / PHP 8.3 + React 19 / TypeScript / Inertia.js.

CONTEXTE :
- La carte est dans resources/js/components/analytics/GeographicMap.tsx
- Elle utilise react-leaflet (déjà installé)
- Le contrôleur est app/Http/Controllers/AnalyticsController.php, méthode companiesMap()
- Après T-01, la table companies a les colonnes latitude (decimal 10,7) et longitude (decimal 10,7)
- La carte zoom ≥ 8 doit afficher les entreprises individuelles, zoom < 8 = clusters par département
- Le scoring utilise la relation HasOne opportunity_score (PAS une colonne companies.opportunity_score)

TRAVAIL DEMANDÉ :
1. Modifier AnalyticsController.php → companiesMap() :
   - Ajouter latitude et longitude dans le SELECT (seulement si NOT NULL)
   - Exclure les entreprises sans coordonnées du résultat carte
   - Retourner aussi : score (via join opportunity_scores), health_status, city
   - Garder le cache Cache::remember('analytics.companies_map', 3600, ...)

2. Installer react-leaflet-cluster si non présent :
   npm install react-leaflet-cluster
   (vérifier d'abord dans package.json)

3. Modifier GeographicMap.tsx :
   - Importer MarkerClusterGroup de react-leaflet-cluster
   - Zoom < 8 : afficher clusters colorés selon le score moyen des entreprises dedans
     (couleur : rouge=liquidation, orange=redressement, vert=healthy)
   - Zoom ≥ 8 : afficher markers individuels avec popup contenant : nom, ville, score M&A, health_status, lien vers /entreprise/{siren}
   - Adapter le TypeScript : CompanyMapData { siren, name, city, latitude, longitude, score, health_status }

4. Ajouter dans la popup un badge coloré selon le score :
   - ≥ 75 : badge vert "Excellent"
   - 60-74 : badge bleu "Bon"
   - 40-59 : badge jaune "Moyen"
   - < 40 : badge rouge "Faible"

Respecte les conventions TypeScript du projet. Les props Inertia ne sont pas modifiées — seul le endpoint /api/analytics/map est enrichi.
Ne pas utiliser d'API fetch supplémentaire : les données arrivent via Inertia props ou l'endpoint existant.
```

---

---

# TICKETS — Sécurité & Dette Technique (Audit 16 mar 2026)

> Tickets issus d'un audit complet du code. À traiter avant toute mise en production publique.

---

| #    | Ticket                                                          | Effort | Coût    | Impact            | Statut        |
| ---- | --------------------------------------------------------------- | ------ | ------- | ----------------- | ------------- |
| T-07 | Correctifs sécurité critiques (CSV, SIREN, rate limit, nginx)   | S      | Gratuit | Sécurité prod     | ✅ Implémenté |
| T-08 | Système favoris sécurisé (cookie → session + validation)        | S      | Gratuit | Intégrité données | ✅ Implémenté |
| T-09 | Robustesse frontend (Error Boundary, UI erreurs, CSRF hook)     | M      | Gratuit | UX + fiabilité    | ✅ Implémenté |
| T-10 | Performance backend (timeouts Saloon, index BDD, BODACC config) | S      | Gratuit | Stabilité         | ✅ Implémenté |
| T-11 | Soft delete + audit trail sur Company                           | S      | Gratuit | Traçabilité       | ✅ Implémenté |

---

## T-07 — Correctifs Sécurité Critiques ✅

**Priorité :** Critique | **Effort :** S (2-3h) | **Coût :** Gratuit | **Statut :** Implémenté

### Contexte

L'audit a révélé 4 problèmes de sécurité à corriger avant mise en production :

1. **CSV injection** : l'export CSV dans `OpportunitiesController::exportCsv()` écrit les champs `name`, `ape_label`, `city` etc. directement sans protection — un nom d'entreprise commençant par `=` peut exécuter des formules dans Excel (CSV formula injection)
2. **Validation SIREN absente** sur les routes `/bodacc/{siren}`, `/insee/{siren}`, `/inpi/{siren}` — un paramètre non-SIREN atteint les controllers
3. **Rate limiting absent** sur tous les endpoints `/api/*` — risque de DoS et d'épuisement du quota Pappers payant
4. **En-têtes sécurité nginx manquants** : `Content-Security-Policy`, `Strict-Transport-Security`, `Referrer-Policy` absents du fichier `docker/nginx/nginx.conf`

### Objectif

- Protéger l'export CSV contre la formula injection
- Contraindre les paramètres `{siren}` à 9 chiffres au niveau des routes
- Ajouter du rate limiting sur les routes API
- Ajouter les en-têtes sécurité manquants dans nginx

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / PHP 8.3 + Nginx.

CONTEXTE :
- app/Http/Controllers/OpportunitiesController.php méthode exportCsv() (ligne ~156-229)
  → Utilise fputcsv() avec séparateur ';' pour écrire les données directement
  → Les champs : siren, name, city, postal_code, ape_label, health_status, score, valuation_median peuvent contenir des caractères dangereux
- routes/bodacc.php, routes/insee.php, routes/inpi.php : routes avec paramètre {siren} sans contrainte
- routes/web.php et routes/company.php : endpoints /api/* sans middleware throttle
- docker/nginx/nginx.conf : contient X-Frame-Options et X-Content-Type-Options mais pas CSP, HSTS, Referrer-Policy

TRAVAIL DEMANDÉ :

1. Dans OpportunitiesController.php méthode exportCsv() :
   - Avant fputcsv(), passer chaque champ string dans une fonction sanitizeCsvField(string $value): string
   - Cette fonction doit : si la valeur commence par =, +, -, @, TAB ou CR → préfixer avec une apostrophe '
   - Appliquer sur : name, city, ape_label, et tout champ texte libre
   - Ne pas modifier les champs numériques (siren, score, valuation_median)

2. Dans routes/bodacc.php, routes/insee.php, routes/inpi.php :
   - Ajouter la contrainte ->where('siren', '\d{9}') sur chaque route utilisant {siren}
   - Si le SIREN ne correspond pas, Laravel retourne automatiquement une 404

3. Dans routes/web.php (ou routes/company.php selon où sont les /api/*) :
   - Entourer les routes API sensibles d'un groupe avec middleware 'throttle:60,1'
   - Les routes concernées : /api/companies, /api/opportunites, /api/companies/{siren}/*
   - Pour les endpoints d'enrichissement on-demand : throttle plus strict throttle:10,1

4. Dans docker/nginx/nginx.conf, ajouter dans le bloc server{} après les en-têtes existants :
   add_header Referrer-Policy "strict-origin-when-cross-origin" always;
   add_header Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; font-src 'self' data:;" always;
   # HSTS à activer uniquement si HTTPS en production :
   # add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;

Respecte le code existant, ne modifie que ce qui est nécessaire pour ces 4 correctifs.
```

---

## T-08 — Système de Favoris Sécurisé ✅

**Priorité :** Haute | **Effort :** S (2h) | **Coût :** Gratuit | **Statut :** Implémenté

### Contexte

Le système de favoris actuel dans `OpportunitiesController` identifie les visiteurs via un cookie `ma_visitor_id` (UUID) stocké 1 an. Problèmes :

1. N'importe qui peut forger ce cookie et accéder/modifier les favoris d'un autre utilisateur
2. Le champ `notes` dans `toggleFavorite()` n'est pas validé (pas de max length, pas de sanitisation)
3. Le cookie expire dans 1 an (525 600 minutes hardcodé) — trop long
4. L'endpoint `/api/opportunites/{companyId}/favorite` n'a aucune validation que `companyId` est un entier existant

### Objectif

- Réduire l'expiration du cookie à 90 jours
- Ajouter la validation des `notes` dans `toggleFavorite()`
- Valider que `companyId` est un entier positif existant
- Documenter la limitation (pas d'auth) en commentaire pour rappel futur

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / PHP 8.3.

CONTEXTE :
- app/Http/Controllers/OpportunitiesController.php
- La méthode getVisitorId() crée/lit un cookie 'ma_visitor_id' — durée hardcodée à 60 * 24 * 365
- La méthode toggleFavorite(Request $request, $companyId) :
  → n'a pas de validation sur $companyId (peut être n'importe quoi)
  → lit $request->input('notes') sans validation
- La méthode updateFavoriteNote() valide les notes mais toggleFavorite() ne le fait pas
- Le modèle Favorite a $fillable = ['company_id', 'session_id', 'notes']
- Il n'y a pas d'authentification utilisateur dans cette version (mono-utilisateur)

TRAVAIL DEMANDÉ :

1. Dans getVisitorId() :
   - Remplacer 60 * 24 * 365 par 60 * 24 * 90 (90 jours)
   - Ajouter un commentaire : // TODO: remplacer par auth utilisateur (Phase 3 - voir CLAUDE.md section 9)

2. Dans toggleFavorite(Request $request, $companyId) :
   - Valider $companyId au début : $request->merge(['company_id' => $companyId]); puis validate(['company_id' => 'required|integer|exists:companies,id'])
   - Valider les notes : $request->validate(['notes' => 'nullable|string|max:1000'])
   - Utiliser $request->validated()['company_id'] pour les opérations suivantes

3. Dans la méthode getFavorites() et deleteFavorite() :
   - Même validation : vérifier que $companyId est integer et exists:companies,id

4. Ne pas modifier le mécanisme de cookie lui-même ni la structure des favoris.
   Ne pas ajouter d'authentification (hors scope — prévu en Phase 3).

Respecte les conventions Laravel : utilise $request->validate() directement dans les méthodes.
```

---

## T-09 — Robustesse Frontend (Error Boundary, UI Erreurs, CSRF Hook) ✅

**Priorité :** Haute | **Effort :** M (3-4h) | **Coût :** Gratuit | **Statut :** Implémenté

### Contexte

L'audit frontend a révélé plusieurs failles de robustesse :

1. **Pas d'Error Boundary React** : une exception JS non catchée dans n'importe quelle page plante tout silencieusement
2. **UI d'erreur absente** dans `EntrepriseDetails.tsx` : si le fetch `/api/companies/{id}/enrichment` échoue, l'état `error` est bien set mais jamais rendu
3. **Aucun feedback utilisateur** quand `toggleFavorite` ou `saveNote` échoue (catch → console.error seulement)
4. **Token CSRF dupliqué** dans 5+ fichiers sous forme de querySelector inline
5. **`FavoriteNoteModal` toujours monté** dans `Entreprises.tsx` même quand fermé

### Objectif

- Créer un composant `ErrorBoundary` réutilisable
- Afficher un message d'erreur dans `EntrepriseDetails.tsx` si l'enrichissement échoue
- Ajouter un feedback toast/inline sur les erreurs favoris
- Extraire la récupération du CSRF token en hook `useCsrfToken`
- Conditionner le rendu du modal

### Prompt IA

```
Tu travailles sur une plateforme M&A React 19 / TypeScript / Inertia.js.

CONTEXTE :
- resources/js/pages/EntrepriseDetails.tsx : charge l'enrichissement via useEffect + fetch
  → state error est set dans le catch mais jamais rendu dans le JSX
- resources/js/pages/Entreprises.tsx :
  → toggleFavorite() et saveNote() ont des catch qui font console.error seulement
  → FavoriteNoteModal est toujours rendu (pas conditionné par noteTarget)
  → Le token CSRF est extrait inline : (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content ?? ''
- Même pattern CSRF inline dans Dashboard.tsx, ModuleCessions/Dashboard.tsx, et d'autres pages
- Il n'existe pas encore de ErrorBoundary dans le projet
- L'UI utilise Shadcn/UI + Tailwind — utiliser les composants existants si possible (Alert, etc.)

TRAVAIL DEMANDÉ :

1. Créer resources/js/components/ErrorBoundary.tsx :
   - Composant classe React avec componentDidCatch
   - Prop fallback?: ReactNode (message par défaut : "Une erreur est survenue. Rechargez la page.")
   - Usage : <ErrorBoundary><ComposantEnfant /></ErrorBoundary>

2. Créer resources/js/hooks/useCsrfToken.ts :
   - Hook simple retournant le contenu du meta csrf-token
   - export const useCsrfToken = (): string => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? ''
   - Remplacer les usages inline dans : EntrepriseDetails.tsx, Entreprises.tsx, Dashboard.tsx

3. Dans resources/js/pages/EntrepriseDetails.tsx :
   - Si state error !== null → afficher un Alert (Shadcn) avec le message d'erreur et un bouton "Réessayer"
   - Le bouton Réessayer appelle loadEnrichment()

4. Dans resources/js/pages/Entreprises.tsx :
   - Dans le catch de toggleFavorite() : set un state errorMessage (string | null) affiché dans une Alert dismissible en haut de page pendant 4s
   - Dans le catch de saveNote() : même pattern
   - Conditionner FavoriteNoteModal : {noteTarget && <FavoriteNoteModal ... />}

5. Ne pas modifier la logique métier, seulement la gestion des erreurs et le rendu.
   Respecte le TypeScript strict du projet (pas de any implicites).
```

---

## T-10 — Performance Backend (Timeouts Saloon, Index BDD, Config BODACC) ✅

**Priorité :** Moyenne | **Effort :** S (2h) | **Coût :** Gratuit | **Statut :** Implémenté

### Contexte

3 problèmes de performance/stabilité détectés :

1. **Aucun timeout** sur les connecteurs Saloon (BODACC, SIRENE, Annuaire, etc.) — si l'API externe est lente ou down, la requête PHP peut rester bloquée indéfiniment, consommant un worker
2. **Index manquants** : la colonne `confidence` dans `opportunity_scores` (filtrée dans AnalyticsController) et un index composite `(created_at, is_target)` sur `companies` manquent
3. **Limite BODACC hardcodée** à 10 000 dans `BodaccScanner.php` — si une période génère >10 000 annonces, les excédentes sont silencieusement ignorées

### Objectif

- Ajouter un timeout par défaut dans chaque connecteur Saloon
- Créer une migration pour les index manquants
- Rendre la limite BODACC configurable via `config()`

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / PHP 8.3 + Saloon HTTP client.

CONTEXTE :
- Les connecteurs Saloon sont dans app/Http/Integrations/ (sous-dossiers par API)
  → Chaque connecteur étend SaloonConnector
  → Aucun ne définit de timeout actuellement
- app/Services/Bodacc/BodaccScanner.php :
  → Contient if ($start > 10000) { Log::warning(...); break; } (ou similaire)
  → Cette limite devrait être dans config/bodacc.php ou config/services.php
- database/migrations/ : il existe déjà 2026_03_06_100003_add_performance_indexes.php
  → Vérifier si confidence sur opportunity_scores et (created_at, is_target) sur companies y sont déjà
  → Si non, créer une nouvelle migration

TRAVAIL DEMANDÉ :

1. Dans chaque connecteur Saloon (lister tous les fichiers *Connector.php dans app/Http/Integrations/) :
   - Ajouter la méthode protected function defaultConfig(): array
   - Y inclure : 'timeout' => 15, 'connect_timeout' => 5
   - Si un connecteur a déjà defaultConfig(), ajouter les clés sans supprimer les existantes

2. Dans app/Services/Bodacc/BodaccScanner.php :
   - Remplacer la constante 10000 par config('services.bodacc.max_records_per_scan', 10000)
   - Si config/services.php n'a pas encore de clé 'bodacc', l'ajouter :
     'bodacc' => ['max_records_per_scan' => env('BODACC_MAX_RECORDS', 10000)]
   - Ajouter BODACC_MAX_RECORDS=10000 dans .env.example avec commentaire

3. Vérifier database/migrations/2026_03_06_100003_add_performance_indexes.php :
   - Si l'index sur opportunity_scores.confidence est absent → créer 2026_03_16_add_missing_indexes.php :
     Schema::table('opportunity_scores', fn($t) => $t->index('confidence'));
   - Si l'index composite (created_at, is_target) sur companies est absent → l'ajouter dans la même migration :
     Schema::table('companies', fn($t) => $t->index(['created_at', 'is_target']));
   - Ne créer la migration que si ces index sont réellement absents

Respecte les conventions Laravel. Ne modifie pas la logique de scan, seulement la config et les timeouts.
```

---

## T-11 — Soft Delete + Audit Trail sur Company ✅

**Priorité :** Basse | **Effort :** S (1-2h) | **Coût :** Gratuit | **Statut :** Implémenté

### Contexte

Le modèle `Company` utilise des suppressions définitives (hard delete). Quand une entreprise est supprimée via `/api/companies/{siren}/untrack` :

- Tous les enregistrements liés sont détruits en cascade (OpportunityScore, CompanyValuation, FinancialData, DifficultyReason, etc.)
- Aucune traçabilité n'existe (impossible de savoir qui a supprimé quoi et quand)
- Impossible de restaurer une suppression accidentelle

Pour une plateforme M&A avec des données enrichies coûtant jusqu'à 0.10€/unité, perdre ces données irrémédiablement est un risque réel.

### Objectif

- Activer `SoftDeletes` sur le modèle `Company`
- Adapter les requêtes qui doivent explicitement inclure ou exclure les supprimées
- Ajouter une commande `companies:purge` pour nettoyer les entreprises supprimées depuis >90 jours

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / PHP 8.3 + MySQL 5.7.

CONTEXTE :
- app/Models/Company.php : pas de SoftDeletes actuellement
- La table companies n'a pas de colonne deleted_at
- La suppression se fait via une route dans routes/web.php : DELETE ou POST /api/companies/{siren}/untrack
  → Le controller correspondant (CompanyController ou OpportunitiesController) appelle $company->delete() ou similar
- Les relations HasMany (OpportunityScore, CompanyValuation, FinancialData, etc.) ont potentiellement des onDelete('cascade') en migration
- app/Http/Controllers/Company/CompanyController.php gère l'index/show/search
- Les scans BODACC créent des Company via updateOrCreate — si une Company est soft-deleted, updateOrCreate la restaurerait (à gérer)

TRAVAIL DEMANDÉ :

1. Créer une migration add_soft_deletes_to_companies :
   - Ajouter $table->softDeletes() (colonne deleted_at nullable timestamp)

2. Dans app/Models/Company.php :
   - Ajouter use SoftDeletes;
   - Ajouter deleted_at dans $dates (ou $casts si Laravel 10+)

3. Dans app/Services/Company/CompanySynchronizer.php (ou partout où updateOrCreate est appelé sur Company) :
   - Après updateOrCreate, ajouter : if ($company->trashed()) { $company->restore(); }
   - Cela évite qu'un re-scan BODACC ignore silencieusement une entreprise soft-deleted

4. Vérifier CompanyController.php index() et search() :
   - Avec SoftDeletes, les requêtes Eloquent excluent automatiquement les deleted_at — c'est le comportement voulu
   - Vérifier qu'aucune query n'utilise DB::table('companies') directement (ces requêtes ignorent SoftDeletes)
     → Si trouvé, ajouter ->whereNull('deleted_at') explicitement

5. Créer app/Console/Commands/PurgeDeletedCompaniesCommand.php :
   - Signature : companies:purge {--days=90} {--dry-run}
   - --dry-run : affiche le nombre d'entreprises qui seraient purgées sans les supprimer
   - Supprime définitivement (forceDelete) les Company où deleted_at < now() - days
   - Affiche : "X entreprises définitivement supprimées (soft-deleted depuis plus de {days} jours)"
   - Enregistrer dans Kernel.php : schedule mensuel

6. Ne pas modifier les migrations existantes des tables liées (OpportunityScore, etc.).
   Les cascades en BDD resteront pour les forceDelete() finaux — c'est correct.

Respecte les conventions Laravel SoftDeletes standard.
```

---

## Notes générales pour l'IA qui implémente ces tickets

- **Pattern services :** Toujours s'inspirer de `AnnuaireEntreprisesService.php` pour les services gratuits et `PappersService.php` pour les services avec auth
- **Pattern connecteurs :** Toujours s'inspirer de `AnnuaireEntreprisesConnector/` pour le pattern Saloon
- **Pattern commandes :** Toujours s'inspirer de `EnrichFromAnnuaireCommand.php`
- **Logs :** Toujours créer un `EnrichmentLog` en fin d'enrichissement
- **Idempotence :** Utiliser des colonnes `*_enriched_at` ou vérifier l'existence en base avant d'appeler l'API
- **Rate limiting :** Respecter les délais : BAN=100ms, Legifrance=500ms, Infogreffe=1000ms
- **Pas de colonnes `opportunity_score`** : c'est une relation HasOne, accéder via `$company->opportunityScore->score`
- **MySQL 5.7** : pas de colonnes JSON avec index, pas de fonctions MySQL 8 uniquement
