# 📊 Guide des Sources de Données - Officers & Financial Data

**Date :** 10 Décembre 2025

---

## 🎯 Objectif

Obtenir pour chaque entreprise :
1. **Dirigeants** (Officers) : Nom, fonction, date de nomination
2. **Données financières** : CA, résultat net, dette, ratios

---

## 💰 DONNÉES FINANCIÈRES

### Option 1 : API Pappers (RECOMMANDÉ) ⭐⭐⭐

**URL :** https://www.pappers.fr/api

#### Avantages
- ✅ **Le plus complet** : Bilans 3-5 dernières années
- ✅ **Fiable** : Données officielles Infogreffe
- ✅ **Simple** : API REST bien documentée
- ✅ **Données structurées** : JSON prêt à l'emploi
- ✅ **Ratios calculés** : Rentabilité, solvabilité, etc.

#### Données disponibles
```json
{
  "finances": [
    {
      "annee": "2023",
      "chiffre_affaires": 450000,
      "resultat_net": 35000,
      "resultat_exploitation": 48000,
      "effectif": 12,
      "capitaux_propres": 120000,
      "dettes": 180000,
      "tresorerie": 25000
    }
  ]
}
```

#### Prix
| Plan | Prix/mois | Requêtes | Coût/entreprise |
|------|-----------|----------|-----------------|
| Gratuit | 0€ | 500 | 0€ (limité) |
| Starter | 19€ | 2 000 | 0.01€ |
| Pro | 49€ | 10 000 | 0.005€ |
| Business | 149€ | 50 000 | 0.003€ |

**Pour 6 889 entreprises :**
- Plan Gratuit : ❌ Impossible (14 mois)
- Plan Starter (19€) : ❌ Trop long (3-4 mois)
- **Plan Pro (49€)** : ✅ **Optimal** (1 mois pour tout enrichir)
- Plan Business (149€) : ⚠️ Overkill sauf si tu prévois beaucoup de mises à jour

#### Implémentation

**Durée :** 4-6 heures

**1. Créer le connector Saloon**

```php
<?php
// app/Http/Integrations/Pappers/PappersConnector.php

namespace App\Http\Integrations\Pappers;

use Saloon\Http\Connector;

class PappersConnector extends Connector
{
    public function resolveBaseUrl(): string
    {
        return 'https://api.pappers.fr/v2';
    }

    protected function defaultHeaders(): array
    {
        return [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
    }

    protected function defaultQuery(): array
    {
        return [
            'api_token' => config('services.pappers.api_key'),
        ];
    }
}
```

**2. Créer les requêtes**

```php
<?php
// app/Http/Integrations/Pappers/Requests/GetCompanyFinancials.php

namespace App\Http\Integrations\Pappers\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

class GetCompanyFinancials extends Request
{
    protected Method $method = Method::GET;

    public function __construct(protected string $siren) {}

    public function resolveEndpoint(): string
    {
        return "/entreprise/{$this->siren}";
    }

    protected function defaultQuery(): array
    {
        return [
            'entreprise_cessee' => true,
            'finances_bilans' => true,
            'finances_exercices' => true,
        ];
    }
}
```

**3. Service d'enrichissement**

```php
<?php
// app/Services/PappersEnrichmentService.php

namespace App\Services;

use App\Models\Company;
use App\Models\FinancialData;
use App\Models\CompanyOfficer;

class PappersEnrichmentService
{
    public function enrichCompany(Company $company): bool
    {
        $connector = new PappersConnector();
        $request = new GetCompanyFinancials($company->siren);

        $response = $connector->send($request);

        if (!$response->successful()) {
            return false;
        }

        $data = $response->json();

        // Enregistrer les données financières
        $this->saveFinancialData($company, $data['finances'] ?? []);

        // Enregistrer les dirigeants
        $this->saveOfficers($company, $data['representants'] ?? []);

        return true;
    }

    protected function saveFinancialData(Company $company, array $finances)
    {
        foreach ($finances as $finance) {
            FinancialData::updateOrCreate(
                [
                    'company_id' => $company->id,
                    'fiscal_year_end' => $finance['date_cloture_exercice'],
                ],
                [
                    'revenue' => $finance['chiffre_affaires'] ?? null,
                    'net_income' => $finance['resultat_net'] ?? null,
                    'ebitda' => $finance['resultat_exploitation'] ?? null,
                    'total_assets' => $finance['total_actif'] ?? null,
                    'total_liabilities' => $finance['total_passif'] ?? null,
                    'equity' => $finance['capitaux_propres'] ?? null,
                    'debt' => $finance['dettes'] ?? null,
                    'cash' => $finance['tresorerie'] ?? null,
                ]
            );
        }
    }

    protected function saveOfficers(Company $company, array $officers)
    {
        foreach ($officers as $officer) {
            CompanyOfficer::updateOrCreate(
                [
                    'company_id' => $company->id,
                    'name' => $officer['nom_complet'],
                ],
                [
                    'role' => $this->mapRole($officer['qualite']),
                    'appointment_date' => $officer['date_prise_de_poste'] ?? null,
                    'birth_date' => $officer['date_de_naissance'] ?? null,
                ]
            );
        }
    }
}
```

**4. Commande Artisan**

```bash
php artisan make:command EnrichFromPappersCommand
```

```php
public function handle(PappersEnrichmentService $service)
{
    $companies = Company::where('is_target', true)
        ->whereDoesntHave('financialData')
        ->limit($this->option('limit') ?? 10000)
        ->get();

    foreach ($companies as $company) {
        $service->enrichCompany($company);

        // Rate limit : 10 req/sec max
        usleep(100000); // 100ms
    }
}
```

**5. Configuration**

```env
# .env
PAPPERS_API_KEY=votre_cle_api
```

```php
// config/services.php
'pappers' => [
    'api_key' => env('PAPPERS_API_KEY'),
],
```

#### Stratégie d'enrichissement optimale

**Ne pas enrichir toutes les 6 889 entreprises !**

Prioriser les cibles intéressantes :

```php
// Stratégie 1 : Top 500 cibles (Plan Gratuit)
Company::where('is_target', true)
    ->where('health_status', 'judicial_recovery') // Redressement = plus de valeur
    ->where('effectifs', '>', 5) // Au moins 5 employés
    ->whereNull('financial_data_id')
    ->orderBy('effectifs', 'desc')
    ->limit(500)
    ->get();

// Coût : 0€ (plan gratuit)
// Durée : 500 × 100ms = 50 secondes + spreader sur 1 mois
```

```php
// Stratégie 2 : Toutes les PME 10+ employés (Plan Pro)
Company::where('is_target', true)
    ->where('effectifs', '>=', 10)
    ->whereNull('financial_data_id')
    ->get();

// Coût : 49€/mois
// Durée : ~2000 entreprises × 100ms = 3-4 minutes
```

---

### Option 2 : Infogreffe Scraping (GRATUIT mais COMPLEXE) ⭐⭐

**URL :** https://www.infogreffe.fr

#### Avantages
- ✅ **Gratuit** : Aucun coût
- ✅ **Officiel** : Données sources greffes
- ✅ **Complet** : Bilans PDF disponibles

#### Inconvénients
- ❌ **Complexe** : Scraping HTML + PDF parsing
- ❌ **Fragile** : Site peut changer
- ❌ **Lent** : Rate limiting strict
- ❌ **PDF non structuré** : Faut parser le PDF

#### Implémentation

**Durée :** 2-3 jours (beaucoup plus long)

**Étapes :**
1. Scraper la page de recherche Infogreffe
2. Extraire les liens vers les documents
3. Télécharger les PDFs bilans
4. Parser les PDFs avec `smalot/pdfparser`
5. Extraire les chiffres avec regex
6. Structurer les données

**Exemple de code :**

```php
use Symfony\Component\BrowserKit\HttpBrowser;
use Symfony\Component\HttpClient\HttpClient;

$browser = new HttpBrowser(HttpClient::create());

// Recherche entreprise
$crawler = $browser->request('GET', "https://www.infogreffe.fr/entreprise-societe/{$siren}");

// Extraire liens documents
$links = $crawler->filter('a.document-link')->each(function($node) {
    return $node->attr('href');
});

// Télécharger PDF
foreach ($links as $link) {
    $pdf = file_get_contents($link);
    // Parser avec smalot/pdfparser
    $parser = new \Smalot\PdfParser\Parser();
    $pdfParsed = $parser->parseContent($pdf);
    $text = $pdfParsed->getText();

    // Extraire avec regex (difficile, formats variables)
    preg_match('/Chiffre d\'affaires\s*:\s*([\d\s]+)/', $text, $ca);
}
```

**Difficulté :** ⭐⭐⭐⭐⭐ (très difficile)

**Ma recommandation :** ❌ Ne pas faire sauf si budget 0€ absolu

---

### Option 3 : API INPI (LIMITÉ) ⭐

**URL :** https://data.inpi.fr

#### Avantages
- ✅ Gratuit
- ✅ API REST

#### Inconvénients
- ❌ **Très limité** : Seulement les dépôts de comptes (dates)
- ❌ Ne fournit PAS les bilans détaillés
- ❌ Juste des métadonnées

**Ce que ça donne :**
```json
{
  "millesime": "2023",
  "date_depot": "2024-01-15",
  "type_comptes": "normal",
  "confidentialite": false
}
```

**Ma recommandation :** ⚠️ Peut servir pour savoir SI un bilan existe, mais pas pour le contenu

---

## 👥 DIRIGEANTS (OFFICERS)

### Option 1 : API Pappers (RECOMMANDÉ) ⭐⭐⭐

**Même API que finances, inclus dans le même appel !**

```json
{
  "representants": [
    {
      "nom_complet": "DUPONT Jean",
      "qualite": "Président",
      "date_prise_de_poste": "2020-01-15",
      "date_de_naissance": "1975-03-20",
      "actif": true
    },
    {
      "nom_complet": "MARTIN Sophie",
      "qualite": "Directrice Générale",
      "date_prise_de_poste": "2021-06-01",
      "actif": true
    }
  ]
}
```

**Avantage :** Même prix que les finances, inclus automatiquement !

---

### Option 2 : Parser les Annonces BODACC (GRATUIT, DÉJÀ EN BASE) ⭐⭐⭐

**Tu as DÉJÀ cette donnée !** Les annonces BODACC contiennent les dirigeants/liquidateurs !

Regarde le service `BodaccDataParser` que tu as déjà :

```php
// app/Services/Bodacc/BodaccDataParser.php

// Extrait déjà l'administration (liquidateurs, mandataires)
protected function extractAdministration(array $jsonData): ?array
{
    // Cherche les rôles : Liquidateur, Mandataire, Administrateur
    // C'est DÉJÀ FAIT dans ton code !
}
```

**Action immédiate :** Créer un script pour extraire les liquidateurs/mandataires des annonces BODACC et les enregistrer dans `company_officers` !

**Avantage :** Gratuit, données déjà en base !
**Inconvénient :** Seulement les mandataires judiciaires, pas les dirigeants "normaux"

**Code à créer :**

```php
// app/Services/BodaccOfficersExtractor.php

public function extractOfficersFromBodacc(Company $company)
{
    $announcements = $company->bodaccAnnouncements;

    foreach ($announcements as $announcement) {
        $parser = new BodaccDataParser();
        $parsed = $parser->parseAnnouncementContent($announcement->content);

        if (isset($parsed['administration'])) {
            foreach ($parsed['administration'] as $admin) {
                CompanyOfficer::updateOrCreate(
                    [
                        'company_id' => $company->id,
                        'name' => $admin['name'],
                    ],
                    [
                        'role' => 'legal', // Mandataire judiciaire
                        'type' => $admin['role'], // Liquidateur, Syndic, etc.
                        'appointment_date' => $announcement->date,
                    ]
                );
            }
        }
    }
}
```

**Durée d'implémentation :** 2-3 heures

---

### Option 3 : Infogreffe Scraping (GRATUIT mais COMPLEXE)

Même problème que pour les finances : scraping HTML complexe.

---

## 💡 MA RECOMMANDATION FINALE

### Budget 0€ (Gratuit uniquement)

1. **Immédiat (2-3h)** : Extraire les dirigeants depuis BODACC
   - Utilise `BodaccDataParser` existant
   - Enregistre dans `company_officers`
   - Tu auras les liquidateurs/mandataires pour ~4 000 entreprises

2. **Court terme (2-3 jours)** : Pappers Plan Gratuit (500 requêtes)
   - Enrichir les 500 meilleures cibles
   - Prioriser : Redressement + 10+ employés
   - Faire 17 requêtes/jour pendant 1 mois

**Résultat :** 500 entreprises avec finances complètes + 4 000 avec dirigeants partiels

---

### Budget 49€/mois (Plan Pro Pappers) ⭐⭐⭐

**MEILLEUR RAPPORT QUALITÉ/PRIX !**

1. **Semaine 1** : Enrichir toutes les PME (10+ employés)
   - ~2 000 entreprises
   - Finances + Dirigeants complets
   - Coût : 49€

2. **Semaine 2** : Enrichir le reste progressivement
   - Encore ~4 000 entreprises
   - Coût : 49€

3. **Mois 2+** : Maintenir à jour
   - Nouvelles entreprises seulement (~100/mois)
   - Peut revenir au plan Starter (19€)

**Résultat :** 6 889 entreprises avec données complètes

**ROI :** Énorme ! 49€ pour différencier ta plateforme complètement

---

### Budget 0€ Absolu (Étudiant/Bootstrap)

**Stratégie hybride :**

1. **Phase 1 (gratuit)** : Dirigeants depuis BODACC
2. **Phase 2 (gratuit)** : Pappers 500 req/mois sur top cibles
3. **Phase 3** : Valorisation basée sur effectifs uniquement (pas besoin de CA)
4. **Phase 4** : Infogreffe scraping si vraiment nécessaire

**Résultat :** 500 avec finances, 4 000 avec dirigeants, valorisation sur 6 889

---

## 🎯 PROCHAINE ACTION

**Que veux-tu faire ?**

**Option A : Extraction BODACC (gratuit, 2-3h)** ⭐⭐⭐
- On crée le script ensemble
- Tu auras les mandataires/liquidateurs
- Gratuit, immédiat

**Option B : Pappers Plan Gratuit (0€, test)** ⭐⭐
- Je t'aide à créer le connector
- Test sur 10 entreprises
- Décision ensuite pour plan payant

**Option C : Pappers Plan Pro (49€, complet)** ⭐⭐⭐
- Setup complet aujourd'hui
- Enrichissement de tout demain
- Résultat en 48h

**Option D : Continuer sans ces données**
- On fait le ValuationCalculator avec effectifs uniquement
- Ça marche très bien aussi
- Pappers plus tard si besoin

Dis-moi ce que tu préfères ! 🚀
