# CLAUDE.md — `js/types/` : Types TypeScript Partagés

> `index.ts` est la source de vérité unique pour les types partagés entre pages et composants.
> `vite-env.d.ts` ne contient que les déclarations Vite — ne pas modifier.

## Ce que contient `index.ts`

```typescript
// Augmentation Inertia — prop auth globale (depuis HandleInertiaRequests middleware)
declare module '@inertiajs/core' {
    interface PageProps { auth: { user: { name, email } | null } }
}

// Réponses API (format du trait ApiResponds PHP)
interface ApiResponse<T> { success: boolean; message: string; code?: string | null }

// Types fondamentaux
type ScoreLevel   = 'excellent' | 'good' | 'medium' | 'low'
type HealthStatus = 'liquidation' | 'judicial_recovery' | 'collective_procedure'
                  | 'in_difficulty' | 'healthy' | 'unknown'

// Entités principales
interface Company          // Hub — toutes les relations optionnelles
interface OpportunityScore // score, level, confidence, criteria_details, recommendation
interface Valuation        // valuation_min/median/max + confidence
interface BodaccAnnouncement
interface PaginatedResponse<T>
interface OpportunityStats // Compteurs par niveau (total, by_level, avg_score…)

// Analytics — partagés entre Analytics.tsx, GeographicMap.tsx, TimelineChart.tsx
interface AnalyticsStats       // KPIs page Analytics (total_companies, avg_score, par niveau…)
interface GeographicDataPoint  // { department, count, excellent, good, avg_score }
interface TimelineDataPoint    // { month, count }

// Dashboard — partagés entre Dashboard.tsx et ses composants
interface DashboardStats       // KPIs globaux (total_companies, total_targets, liquidations, recent_scans…)
interface DashboardOpportunity // Entrée du top 10 (id, siren, name, effectifs, is_favorite, opportunity_score?)
```

---

## Règles d'import

```typescript
// ✅ Toujours importer depuis @/types
import type { Company, HealthStatus, ScoreLevel } from '@/types'

// ❌ Ne jamais redéfinir localement ce qui existe déjà dans index.ts
```

**Exception** : les types spécifiques aux pages Module Cessions restent locaux à leur fichier
(structures distinctes, non réutilisées ailleurs — voir `js/pages/ModuleCessions/CLAUDE.md`).

---

## Ajouter un nouveau type partagé

1. L'ajouter dans `index.ts` s'il est utilisé dans **2+ pages ou composants**
2. Le garder local sinon (dans le fichier de la page ou du composant)
3. Toujours typer les relations optionnelles avec `?` (Company peut ne pas avoir de score)

```typescript
// Exemple — nouvelle entité
export interface MonNouveauType {
    id: number
    siren: string
    created_at: string
    optional_relation?: RelationType   // ← toujours optionnel si HasOne/HasMany
}
```

---

## Correspondance avec le backend

| TypeScript | PHP / BDD |
|-----------|----------|
| `HealthStatus` | `companies.health_status` (enum string) |
| `ScoreLevel` | `opportunity_scores.level` (enum string) |
| `Company.opportunity_score?` | relation `HasOne OpportunityScore` |
| `ApiResponse<T>` | trait `ApiResponds::apiSuccess()` / `apiError()` |
| `GeographicDataPoint` | `AnalyticsRepository::getGeographicData()` — prop `geographicData` d'`Analytics.tsx` |
| `TimelineDataPoint` | `AnalyticsRepository::getTimelineData()` — prop `timelineData` d'`Analytics.tsx` |
| `DashboardStats` | `DashboardController` — prop `stats` de `Dashboard.tsx` |
| `DashboardOpportunity` | `CompanyRepository::getTopOpportunities()` — prop `topOpportunities` de `Dashboard.tsx` |

---

## Ce que Claude NE doit PAS faire ici

- Créer un fichier `types/cessions.ts` séparé — tout dans `index.ts` ou local au composant
- Modifier `vite-env.d.ts` — généré automatiquement par Vite
- Définir `HealthStatus` ou `ScoreLevel` ailleurs — importer depuis `@/types`
- Redéfinir inline `Array<{ department: string; count: number; ... }>` dans `GeographicMap.tsx` ou `TimelineChart.tsx` — utiliser les types partagés

> Dernière mise à jour : 2026-04-17 — Ajout des types partagés Analytics (`AnalyticsStats`, `GeographicDataPoint`, `TimelineDataPoint`) et Dashboard (`DashboardStats`, `DashboardOpportunity`) suite à la revue des pages Module Opportunités.
