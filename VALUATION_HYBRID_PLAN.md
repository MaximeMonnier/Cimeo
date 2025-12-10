# 🎯 Plan de Valorisation Hybride - Implémentation

## Phase 1 : Scoring d'Opportunité M&A (Gratuit, 1-2 jours)

### Architecture

```
app/Services/Scoring/
├── OpportunityScorer.php         # Orchestrateur
├── Criteria/
│   ├── SectorCriterion.php       # Score secteur
│   ├── SizeCriterion.php         # Score taille
│   ├── HealthCriterion.php       # Score santé
│   ├── TimelineCriterion.php     # Score timeline
│   └── DifficultysCriterion.php  # Score difficultés
└── DTOs/
    └── OpportunityScore.php      # Résultat

database/migrations/
└── create_opportunity_scores_table.php
```

### Algorithme de Scoring (0-100)

```php
Score Final = Σ (Critère × Poids)

Critères :
1. Secteur (30 points max)
   - Tech/SaaS : 30
   - Services B2B : 25
   - Commerce : 20
   - Industrie : 20
   - Restauration : 10

2. Taille (20 points max)
   - 10-50 employés : 20 (sweet spot)
   - 5-10 employés : 15
   - 50-100 employés : 15
   - 1-5 employés : 10
   - 100+ employés : 10 (trop gros)

3. Statut santé (25 points max)
   - Redressement : 25 (sauvable)
   - Sauvegarde : 20
   - Procédure collective : 15
   - Liquidation : 10 (actifs seulement)

4. Timeline (15 points max)
   - Procédure < 6 mois : 15 (frais)
   - 6-12 mois : 12
   - 12-24 mois : 8
   - 24+ mois : 5

5. Raisons difficulté (10 points max)
   - 0-1 raison : 10
   - 2 raisons : 7
   - 3 raisons : 5
   - 4+ raisons : 2
```

### Code

**1. OpportunityScorer.php**

```php
<?php

namespace App\Services\Scoring;

use App\Models\Company;
use App\Services\Scoring\DTOs\OpportunityScore;

class OpportunityScorer
{
    protected array $criteria;

    public function __construct()
    {
        $this->criteria = [
            new Criteria\SectorCriterion(),
            new Criteria\SizeCriterion(),
            new Criteria\HealthCriterion(),
            new Criteria\TimelineCriterion(),
            new Criteria\DifficultyCriterion(),
        ];
    }

    public function score(Company $company): OpportunityScore
    {
        $totalScore = 0;
        $details = [];
        $maxScore = 0;

        foreach ($this->criteria as $criterion) {
            $result = $criterion->evaluate($company);
            $totalScore += $result['score'];
            $maxScore += $result['max'];
            $details[$criterion->getName()] = $result;
        }

        // Normaliser sur 100
        $finalScore = round(($totalScore / $maxScore) * 100);

        return new OpportunityScore(
            score: $finalScore,
            level: $this->getLevel($finalScore),
            confidence: $this->calculateConfidence($company),
            criteria: $details,
            recommendation: $this->getRecommendation($finalScore, $company)
        );
    }

    protected function getLevel(int $score): string
    {
        return match(true) {
            $score >= 75 => 'excellent',
            $score >= 60 => 'good',
            $score >= 40 => 'medium',
            default => 'low'
        };
    }

    protected function calculateConfidence(Company $company): string
    {
        $indicators = 0;

        if ($company->effectifs > 0) $indicators++;
        if ($company->procedureTimeline()->count() > 0) $indicators++;
        if ($company->difficultyReasons()->count() > 0) $indicators++;
        if ($company->naf_code) $indicators++;

        return match(true) {
            $indicators >= 3 => 'high',
            $indicators >= 2 => 'medium',
            default => 'low'
        };
    }

    protected function getRecommendation(int $score, Company $company): string
    {
        if ($score >= 75) {
            return "Opportunité excellente. Entreprise dans un secteur porteur avec une procédure récente. Potentiel de redressement élevé.";
        }

        if ($score >= 60) {
            return "Opportunité intéressante. À étudier plus en détail avec analyse financière approfondie.";
        }

        if ($score >= 40) {
            return "Opportunité moyenne. Présente des risques mais peut convenir à un repreneur expérimenté.";
        }

        return "Opportunité faible. Nombreux facteurs de risque. Recommandé uniquement pour reprise d'actifs.";
    }
}
```

**2. SectorCriterion.php**

```php
<?php

namespace App\Services\Scoring\Criteria;

use App\Models\Company;

class SectorCriterion implements CriterionInterface
{
    protected const SECTOR_SCORES = [
        '62' => 30, // Programmation informatique (Tech)
        '63' => 30, // Services d'information
        '70' => 25, // Conseil de gestion
        '71' => 25, // Architecture, ingénierie
        '46' => 20, // Commerce de gros
        '47' => 20, // Commerce de détail
        '56' => 10, // Restauration
    ];

    public function getName(): string
    {
        return 'Attractivité du secteur';
    }

    public function evaluate(Company $company): array
    {
        $nafSection = substr($company->naf_code ?? '', 0, 2);
        $score = self::SECTOR_SCORES[$nafSection] ?? 15; // Score par défaut

        return [
            'score' => $score,
            'max' => 30,
            'details' => "Secteur NAF {$nafSection}",
        ];
    }
}
```

**3. HealthCriterion.php**

```php
<?php

namespace App\Services\Scoring\Criteria;

use App\Models\Company;

class HealthCriterion implements CriterionInterface
{
    protected const HEALTH_SCORES = [
        'judicial_recovery' => 25, // Redressement = sauvable
        'collective_procedure' => 20,
        'safeguard' => 20,
        'liquidation' => 10, // Actifs uniquement
        'in_difficulty' => 15,
        'healthy' => 25,
    ];

    public function getName(): string
    {
        return 'Statut de santé';
    }

    public function evaluate(Company $company): array
    {
        $score = self::HEALTH_SCORES[$company->health_status] ?? 10;

        return [
            'score' => $score,
            'max' => 25,
            'details' => ucfirst(str_replace('_', ' ', $company->health_status)),
        ];
    }
}
```

**4. TimelineCriterion.php**

```php
<?php

namespace App\Services\Scoring\Criteria;

use App\Models\Company;
use Carbon\Carbon;

class TimelineCriterion implements CriterionInterface
{
    public function getName(): string
    {
        return 'Fraîcheur de la procédure';
    }

    public function evaluate(Company $company): array
    {
        $latestEvent = $company->procedureTimeline()
            ->orderBy('event_date', 'desc')
            ->first();

        if (!$latestEvent) {
            return [
                'score' => 5,
                'max' => 15,
                'details' => 'Aucune timeline disponible',
            ];
        }

        $monthsSince = Carbon::parse($latestEvent->event_date)
            ->diffInMonths(now());

        $score = match(true) {
            $monthsSince < 6 => 15,
            $monthsSince < 12 => 12,
            $monthsSince < 24 => 8,
            default => 5
        };

        return [
            'score' => $score,
            'max' => 15,
            'details' => "Dernier événement il y a {$monthsSince} mois",
        ];
    }
}
```

**5. Migration**

```php
Schema::create('opportunity_scores', function (Blueprint $table) {
    $table->id();
    $table->foreignId('company_id')->constrained()->onDelete('cascade');
    $table->integer('score'); // 0-100
    $table->string('level'); // excellent, good, medium, low
    $table->string('confidence'); // high, medium, low
    $table->json('criteria_details');
    $table->text('recommendation');
    $table->timestamp('calculated_at');
    $table->timestamps();

    $table->unique('company_id');
});
```

**6. Commande Artisan**

```php
<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\Scoring\OpportunityScorer;
use Illuminate\Console\Command;

class CalculateOpportunityScoresCommand extends Command
{
    protected $signature = 'scoring:calculate
                            {--limit= : Limiter le nombre d\'entreprises}
                            {--force : Recalculer même si déjà calculé}';

    protected $description = 'Calcule les scores d\'opportunité M&A';

    public function handle(OpportunityScorer $scorer): int
    {
        $query = Company::where('is_target', true);

        if (!$this->option('force')) {
            $query->whereDoesntHave('opportunityScore');
        }

        if ($limit = $this->option('limit')) {
            $query->limit((int) $limit);
        }

        $companies = $query->get();
        $bar = $this->output->createProgressBar($companies->count());

        foreach ($companies as $company) {
            $score = $scorer->score($company);

            $company->opportunityScore()->updateOrCreate(
                ['company_id' => $company->id],
                [
                    'score' => $score->score,
                    'level' => $score->level,
                    'confidence' => $score->confidence,
                    'criteria_details' => $score->criteria,
                    'recommendation' => $score->recommendation,
                    'calculated_at' => now(),
                ]
            );

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info('✅ Scoring terminé');

        return self::SUCCESS;
    }
}
```

**7. Composant React**

```tsx
// resources/js/components/OpportunityScoreCard.tsx

export function OpportunityScoreCard({ score }) {
  const getColor = (level) => {
    switch(level) {
      case 'excellent': return 'text-green-600';
      case 'good': return 'text-blue-600';
      case 'medium': return 'text-orange-600';
      default: return 'text-red-600';
    }
  };

  const getLabel = (level) => {
    switch(level) {
      case 'excellent': return 'Opportunité Excellente';
      case 'good': return 'Bonne Opportunité';
      case 'medium': return 'Opportunité Moyenne';
      default: return 'Opportunité Faible';
    }
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle>🎯 Score d'Opportunité M&A</CardTitle>
      </CardHeader>
      <CardContent>
        <div className="text-center mb-4">
          <div className={`text-5xl font-bold ${getColor(score.level)}`}>
            {score.score}/100
          </div>
          <div className="text-lg mt-2">
            {getLabel(score.level)}
          </div>
          <Badge className="mt-2" variant={score.confidence === 'high' ? 'default' : 'secondary'}>
            Confiance : {score.confidence}
          </Badge>
        </div>

        <div className="space-y-2">
          <p className="text-sm font-semibold">Critères évalués :</p>
          {Object.entries(score.criteria_details).map(([name, data]) => (
            <div key={name} className="flex justify-between text-sm">
              <span>{data.name}</span>
              <span className="font-mono">{data.score}/{data.max}</span>
            </div>
          ))}
        </div>

        <div className="mt-4 p-3 bg-muted rounded-lg">
          <p className="text-sm">{score.recommendation}</p>
        </div>
      </CardContent>
    </Card>
  );
}
```

### Utilisation

```bash
# Calculer pour toutes les cibles
php artisan scoring:calculate

# Tester sur 10
php artisan scoring:calculate --limit=10

# Recalculer tout
php artisan scoring:calculate --force
```

### Résultat

```
Entreprise : SARL DUPONT
Score M&A : 72/100 (Bonne Opportunité)
Confiance : Élevée

Critères :
✅ Secteur : 25/30 (Services B2B)
✅ Taille : 20/20 (12 employés - Sweet spot)
✅ Santé : 25/25 (Redressement judiciaire)
✅ Timeline : 15/15 (Procédure < 6 mois)
⚠️ Difficultés : 7/10 (2 raisons identifiées)

Recommandation :
"Opportunité intéressante. À étudier plus en détail avec analyse
financière approfondie. Secteur porteur, taille idéale pour reprise."
```

---

## Phase 2 : Enrichissement Ciblé Pappers (Semaine 2)

### Stratégie : Top 500 avec Plan Gratuit

```php
// Enrichir SEULEMENT les meilleures opportunités
Company::whereHas('opportunityScore', function($q) {
        $q->where('score', '>=', 60); // Score > 60
    })
    ->where('effectifs', '>', 5)
    ->limit(500)
    ->get();

// Coût : 0€ (plan gratuit)
// Valorisation précise sur les meilleures cibles
```

---

## Phase 3 : Valorisation Précise (Quand données disponibles)

### Méthode Patrimoniale (Liquidation)

```php
if ($company->financialData) {
    $actif = $company->financialData->total_assets;
    $passif = $company->financialData->total_liabilities;
    $valeur = max(0, ($actif - $passif) * 0.7); // 70% de l'actif net
}
```

### Méthode Multiples (Redressement)

```php
if ($company->financialData && $company->health_status === 'judicial_recovery') {
    $ca = $company->financialData->revenue;
    $multiple = 0.3; // Multiple secteur
    $valeur = $ca * $multiple * 0.6; // 60% (décote redressement)
}
```

---

## Résumé Timeline

| Semaine | Action | Coût | Résultat |
|---------|--------|------|----------|
| **1** | Scoring 6889 entreprises | 0€ | Score 0-100 pour tous |
| **2** | Pappers top 500 | 0€ | Valorisation précise top 500 |
| **3** | Analytics + Filtres | 0€ | Plateforme complète |
| **4+** | Pappers Pro si besoin | 49€ | Valorisation toutes |

---

## Affichage Hybride Final

```
🏢 SARL DUPONT (Redressement judiciaire)

🎯 Score M&A : 72/100
   Bonne Opportunité - Confiance élevée

💰 Valorisation :
   ⚠️ Fourchette indicative : 200k€ - 400k€
   📊 Basée sur 12 employés × secteur services

   ℹ️ Pour une valorisation précise :
   → Données financières nécessaires (Bilans 2022-2023)
   → Disponible avec enrichissement Pappers

📊 Détails du scoring :
   ✅ Secteur attractif (Services B2B)
   ✅ Taille idéale (12 employés)
   ✅ Procédure récente (< 6 mois)
   ⚠️ 2 raisons de difficulté identifiées

💡 Recommandation :
   "Opportunité intéressante à approfondir. Secteur porteur,
   taille idéale pour reprise. Analyse financière recommandée."
```
