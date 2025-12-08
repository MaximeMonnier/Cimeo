# 📊 API D'ENRICHISSEMENT - DOCUMENTATION

**Date:** 2025-12-07
**Version:** 1.0
**Statut:** ✅ Opérationnel

---

## 🎯 VUE D'ENSEMBLE

L'API d'enrichissement fournit un accès centralisé à toutes les données enrichies d'une entreprise, incluant :

- **Données financières** (bilans, ratios, tendances)
- **Dirigeants et administrateurs** (actifs et historiques)
- **Raisons des difficultés** (détectées automatiquement)
- **Timeline des procédures** (événements juridiques)
- **Documents** (jugements, bilans, avis)
- **Inputs de valorisation** (multiples sectoriels)
- **Statistiques d'enrichissement** (couverture des données)

---

## 🚀 ENDPOINTS

### GET `/api/companies/{company}/enrichment`

Récupère toutes les données enrichies d'une entreprise.

**Paramètres:**
- `{company}` - ID de l'entreprise (integer)

**Réponse:** JSON

```json
{
  "difficulty_reasons": [
    {
      "id": 1,
      "reason": "insolvency",
      "confidence": 0.85,
      "source_type": "judgment",
      "source_excerpt": "L'entreprise se trouve en état de cessation de paiements...",
      "detected_date": "2024-11-15"
    }
  ],
  "procedure_timeline": [
    {
      "id": 1,
      "event_type": "judgment_date",
      "event_date": "2024-11-20",
      "description": "Ouverture de la procédure de liquidation judiciaire",
      "court_name": null,
      "case_number": null
    }
  ],
  "financial_data": [
    {
      "id": 1,
      "fiscal_year": 2023,
      "revenue": 1500000,
      "profit": -250000,
      "ebitda": 50000,
      "debt": 2000000,
      "debt_ratio": 0.75,
      "liquidity_ratio": 0.45,
      "profitability_margin": -16.67,
      "revenue_trend": -15.5,
      "profit_trend": -120.3
    }
  ],
  "officers": [
    {
      "id": 1,
      "full_name": "Jean Dupont",
      "role": "PDG",
      "role_type": "executive",
      "appointment_date": "2020-01-15"
    }
  ],
  "documents": [
    {
      "id": 1,
      "document_type": "judgment",
      "title": "Jugement de liquidation",
      "description": "Liquidation judiciaire prononcée par le TC",
      "document_date": "2024-11-20",
      "url": "https://...",
      "source": "legifrance"
    }
  ],
  "valuation": {
    "id": 1,
    "fiscal_year": 2023,
    "sector_code": "6201Z",
    "sector_name": "Programmation informatique",
    "ev_revenue_multiple": 1.5,
    "ev_ebitda_multiple": 8.5,
    "pe_ratio": 15.0,
    "value_revenue_based": 2250000,
    "value_ebitda_based": 425000,
    "value_net_income_based": null,
    "value_average": 1337500,
    "confidence": 0.65
  },
  "enrichment_stats": {
    "has_difficulty_reasons": true,
    "has_timeline": true,
    "has_financials": true,
    "has_officers": true,
    "has_valuation": true,
    "last_enriched": "2024-12-07T10:30:00.000000Z"
  }
}
```

**Codes de réponse:**
- `200` - Succès
- `404` - Entreprise non trouvée
- `500` - Erreur serveur

---

## 📋 SCHÉMA DES DONNÉES

### Difficulty Reasons

| Champ | Type | Description |
|-------|------|-------------|
| `id` | integer | Identifiant unique |
| `reason` | enum | Type de difficulté (insolvency, liquidity_crisis, market_loss, competition, mismanagement, debt_burden, structural, external_shock, other) |
| `confidence` | decimal(3,2) | Score de confiance (0.0 - 1.0) |
| `source_type` | string | Type de source (judgment, boamp, analysis) |
| `source_excerpt` | text | Citation du document source |
| `detected_date` | date | Date de détection |

### Procedure Timeline

| Champ | Type | Description |
|-------|------|-------------|
| `id` | integer | Identifiant unique |
| `event_type` | enum | Type d'événement (judgment_date, appointment_date, administrator_change, closing_date, continuation_decision, asset_sale, distribution_date, other) |
| `event_date` | date | Date de l'événement |
| `description` | text | Description détaillée |
| `court_name` | string | Nom du tribunal (si applicable) |
| `case_number` | string | Numéro RG (si applicable) |

### Financial Data

| Champ | Type | Description |
|-------|------|-------------|
| `id` | integer | Identifiant unique |
| `fiscal_year` | integer | Année fiscale (extrait de fiscal_year_end) |
| `revenue` | bigint | Chiffre d'affaires en euros |
| `profit` | bigint | Résultat net en euros |
| `ebitda` | bigint | EBITDA en euros |
| `debt` | bigint | Dette totale (total_liabilities) |
| `debt_ratio` | decimal(5,2) | Ratio d'endettement (%) |
| `liquidity_ratio` | decimal(5,2) | Ratio de liquidité |
| `profitability_margin` | decimal(5,2) | Marge de rentabilité (%) |
| `revenue_trend` | decimal(6,2) | Tendance CA année/année (%) |
| `profit_trend` | decimal(6,2) | Tendance résultat année/année (%) |

### Officers

| Champ | Type | Description |
|-------|------|-------------|
| `id` | integer | Identifiant unique |
| `full_name` | string | Nom complet (mappé depuis `name`) |
| `role` | string | Fonction (PDG, Président, etc.) |
| `role_type` | enum | Type de rôle (executive, board, officer, legal) |
| `appointment_date` | date | Date de nomination |

**Note:** Les dirigeants actifs sont filtrés par `removal_date IS NULL`

### Documents

| Champ | Type | Description |
|-------|------|-------------|
| `id` | integer | Identifiant unique |
| `document_type` | enum | Type (financial_statement, judgment, notice, act, other) |
| `title` | string | Titre du document |
| `description` | text | Description |
| `document_date` | date | Date du document |
| `url` | string | URL du document en ligne |
| `source` | string | Source (pappers, infogreffe, legifrance, boamp) |

### Valuation Inputs

| Champ | Type | Description |
|-------|------|-------------|
| `id` | integer | Identifiant unique |
| `fiscal_year` | integer | Année fiscale de référence |
| `sector_code` | string | Code NAF du secteur |
| `sector_name` | string | Nom du secteur |
| `ev_revenue_multiple` | decimal(8,2) | Multiple EV/CA |
| `ev_ebitda_multiple` | decimal(8,2) | Multiple EV/EBITDA |
| `pe_ratio` | decimal(8,2) | Ratio P/E |
| `value_revenue_based` | bigint | Valorisation basée sur CA |
| `value_ebitda_based` | bigint | Valorisation basée sur EBITDA |
| `value_net_income_based` | bigint | Valorisation basée sur résultat net |
| `value_average` | bigint | Valorisation moyenne |
| `confidence` | decimal(3,2) | Confiance dans la valorisation (0.0 - 1.0) |

---

## 🎨 COMPOSANTS FRONTEND

L'API alimente 4 composants React principaux :

### 1. DifficultyReasonsCard

**Fichier:** `resources/js/components/entreprise-details/DifficultyReasonsCard.tsx`

Affiche les raisons des difficultés avec :
- Icônes par type de raison (9 types)
- Badges de confiance en pourcentage
- Source de données
- Citation du document source
- Date de détection

**Types de raisons:**
- `insolvency` - Insolvabilité 💵
- `liquidity_crisis` - Crise de trésorerie 📉
- `market_loss` - Perte de marché 📉
- `competition` - Concurrence accrue 👥
- `mismanagement` - Mauvaise gestion ⚠️
- `debt_burden` - Endettement excessif 💵
- `structural` - Problème structurel 🏭
- `external_shock` - Choc externe ⚡
- `other` - Autre raison ⚠️

### 2. ProcedureTimelineCard

**Fichier:** `resources/js/components/entreprise-details/ProcedureTimelineCard.tsx`

Timeline verticale des événements juridiques avec :
- Ligne de temps visuellement attractive
- Points de timeline colorés
- Badges par type d'événement (8 types)
- Dates formatées en français
- Informations du tribunal et numéro RG

**Types d'événements:**
- `liquidation_judgment` - Liquidation judiciaire (rouge)
- `recovery_judgment` - Redressement judiciaire (bleu)
- `safeguard_judgment` - Sauvegarde (gris)
- `procedure_opening` - Ouverture procédure
- `procedure_closure` - Clôture procédure
- `procedure_conversion` - Conversion procédure
- `plan_adoption` - Adoption plan
- `plan_termination` - Résolution plan

### 3. FinancialDataCard

**Fichier:** `resources/js/components/entreprise-details/FinancialDataCard.tsx`

Données financières structurées avec :
- Grille 2 colonnes pour métriques principales
- Formatage monétaire français (EUR)
- Indicateurs de tendance avec icônes (↗️ ↘️ →)
- Badges colorés (vert pour positif, rouge pour négatif)
- Section historique (jusqu'à 3 années)

**Métriques affichées:**
- Chiffre d'affaires avec tendance
- Résultat net avec tendance
- EBITDA
- Dette
- Taux d'endettement
- Marge de rentabilité

### 4. OfficersListCard

**Fichier:** `resources/js/components/entreprise-details/OfficersListCard.tsx`

Liste des dirigeants et administrateurs avec :
- Icône utilisateur
- Nom complet
- Fonction
- Date de nomination formatée
- Badge de type de rôle (4 couleurs)

**Types de rôles:**
- `executive` - Direction (bleu)
- `board` - Conseil (gris)
- `officer` - Mandataire (blanc)
- `legal` - Juridique (blanc)

---

## 🔧 IMPLÉMENTATION TECHNIQUE

### Backend

**Contrôleur:**
```php
app/Http/Controllers/Company/CompanyEnrichmentController.php
```

**Relations Eloquent utilisées:**
- `Company::difficultyReasons()`
- `Company::procedureTimeline()`
- `Company::financialData()`
- `Company::officers()`
- `Company::documents()`
- `Company::valuationInputs()`
- `Company::enrichmentLogs()`

**Mappings importants:**
```php
// Données financières
'fiscal_year' => date('Y', strtotime($data->fiscal_year_end))
'debt' => $data->total_liabilities
'profitability_margin' => $data->profitability_ratio

// Procédure timeline
'description' => $event->details

// Officers
'full_name' => $officer->name
->whereNull('removal_date')  // Seulement actifs
```

### Frontend

**Page principale:**
```typescript
resources/js/pages/EntrepriseDetails.tsx
```

**Hook de chargement:**
```typescript
useEffect(() => {
  fetch(`/api/companies/${company.id}/enrichment`)
    .then(res => res.json())
    .then(data => setEnrichmentData(data))
}, [company.id])
```

**Rendu conditionnel:**
```typescript
{enrichmentData.difficulty_reasons.length > 0 && (
  <DifficultyReasonsCard reasons={enrichmentData.difficulty_reasons} />
)}
```

---

## 📊 SOURCES D'ENRICHISSEMENT

### Annuaire Entreprises (✅ Actif)

**Commande:** `php artisan enrich:annuaire`

**Données collectées:**
- Informations SIREN/SIRET complètes
- Effectifs et code NAF
- Adresses et dates clés

**Rate limit:** 200 requêtes/minute
**Statut:** En cours - 18% (1270/6884 entreprises)

### Legifrance (🔄 En cours)

**Commande:** `php artisan enrich:legifrance`

**Données collectées:**
- Jugements et décisions
- Raisons des difficultés
- Timeline des procédures

**Rate limit:** 1 requête/seconde

### BOAMP (🔄 En cours)

**Commande:** `php artisan enrich:boamp`

**Données collectées:**
- Avis de procédure collective
- Changements d'administrateurs
- Dates clés

**Rate limit:** 1 requête/seconde

---

## 🎯 STATUT D'IMPLÉMENTATION

### ✅ Complété

- [x] Migrations de base de données (8 tables)
- [x] Relations Eloquent
- [x] API endpoint `/api/companies/{company}/enrichment`
- [x] Contrôleur CompanyEnrichmentController
- [x] 4 composants React frontend
- [x] Intégration dans EntrepriseDetails
- [x] Commandes d'enrichissement Annuaire, Legifrance, BOAMP
- [x] Rate limiting et error handling
- [x] Loading states et conditional rendering

### 🔄 En cours

- Enrichissement de données (18% complété)
- Population des tables enrichies
- Parsing des jugements Legifrance
- Extraction données BOAMP

### 📋 À venir

- Commande Pappers (données financières)
- Commande Infogreffe (bilans)
- Calcul de valorisation
- Dashboard analytics
- Tests automatisés

---

## 💡 EXEMPLES D'UTILISATION

### Tester l'API

```bash
# Via curl
curl http://localhost:8080/api/companies/6912/enrichment | jq

# Vérifier une entreprise spécifique
curl http://localhost:8080/api/companies/{ID}/enrichment
```

### Accéder dans le frontend

```typescript
// Charger les données enrichies
const [enrichmentData, setEnrichmentData] = useState<EnrichmentData | null>(null);

useEffect(() => {
  fetch(`/api/companies/${company.id}/enrichment`)
    .then(res => res.json())
    .then(data => setEnrichmentData(data));
}, [company.id]);

// Afficher conditionnellement
{enrichmentData?.difficulty_reasons.length > 0 && (
  <DifficultyReasonsCard reasons={enrichmentData.difficulty_reasons} />
)}
```

### Vérifier le statut d'enrichissement

```bash
# Progression Annuaire
tail -f /tmp/annuaire_enrichment.log

# Progression Legifrance
tail -f /tmp/legifrance_enrichment.log

# Progression BOAMP
tail -f /tmp/boamp_enrichment.log
```

---

## 🐛 DÉPANNAGE

### Erreur 500 sur l'endpoint

**Cause:** Noms de colonnes incorrects dans le contrôleur
**Solution:** Vérifiez que les mappings correspondent aux migrations

**Colonnes à vérifier:**
- `fiscal_year_end` (pas `fiscal_year`)
- `profitability_ratio` (pas `profitability_margin`)
- `total_liabilities` (pas `debt`)
- `name` (pas `full_name` pour officers)
- `details` (pas `description` pour timeline)

### Données vides malgré enrichissement

**Cause:** Enrichissement en cours ou incomplet
**Solution:** Vérifier les logs d'enrichissement

```bash
# Vérifier progression
docker exec laravel-inertia-app tail -100 /tmp/annuaire_enrichment.log
```

### Composants ne s'affichent pas

**Cause:** Rendu conditionnel basé sur la présence de données
**Solution:** Normal - les composants n'apparaissent que si des données existent

---

## 📚 RÉFÉRENCES

- **Plan d'enrichissement:** `.claude/DATA_ENRICHMENT_PLAN.md`
- **Migrations:** `database/migrations/2025_12_07_*`
- **Contrôleur:** `app/Http/Controllers/Company/CompanyEnrichmentController.php`
- **Composants:** `resources/js/components/entreprise-details/`
- **Routes:** `routes/company.php` (ligne 11)

---

**Dernière mise à jour:** 2025-12-07
**Version API:** 1.0
**Auteur:** Claude Code
