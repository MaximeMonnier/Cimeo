# TICKETS — Refonte page "Vue d'ensemble" (Module Cessions)

> Objectif : Transformer `/module-cessions` de page "monitoring scan" en véritable
> **centre de commande cross-module** regroupant tous les KPIs de la plateforme.
>
> Fichiers principaux concernés :
> - `resources/js/layouts/app-sidebar-layout.tsx`
> - `resources/js/pages/ModuleCessions/Dashboard.tsx`
> - `app/Http/Controllers/ModuleCessions/StatsController.php`
> - `routes/module_cessions.php`

---

## TICKET-01 — Renommage "Scan Cessions" → "Vue d'ensemble"

**Type :** Quick fix
**Fichiers :** `app-sidebar-layout.tsx`, `Dashboard.tsx`

### Modifications à faire

**1. `resources/js/layouts/app-sidebar-layout.tsx` ligne 86**

Remplacer :
```typescript
title: 'Scan Cessions',
```
Par :
```typescript
title: "Vue d'ensemble",
```

**2. `resources/js/pages/ModuleCessions/Dashboard.tsx`**

Dans la fonction `ModuleCessionsDashboard`, remplacer le bloc h1 :
```tsx
<h1 className="text-3xl font-bold mb-1">Détection Cessions</h1>
<p className="text-muted-foreground">
    Scan BODACC A (cessions de fonds) et BODACC B (modifications, radiations) — import RCS DataInfogreffe
</p>
```
Par :
```tsx
<h1 className="text-3xl font-bold mb-1">Vue d'ensemble</h1>
<p className="text-muted-foreground">
    Tableau de bord global — Module Reprise M&A · Module Cessions · État de la plateforme
</p>
```

---

## TICKET-02 — Backend : nouvel endpoint `/api/module-cessions/vue-ensemble`

**Type :** Backend — nouveau endpoint API
**Fichiers :** `app/Http/Controllers/ModuleCessions/StatsController.php`, `routes/module_cessions.php`

### Ce que l'endpoint doit retourner

```json
{
  "module_reprise": {
    "total_companies": 6889,
    "is_target": 5000,
    "scored": 4588,
    "valorisees": 2347,
    "score_moyen": 60.4,
    "excellent": 430,
    "good": 1546,
    "medium": 987,
    "low": 1625,
    "last_scan_date": "2026-03-17T11:00:00"
  },
  "module_cessions": {
    "year": 2025,
    "cessions_total": 45204,
    "cessions_judiciaires": 3210,
    "cessions_amiables": 41994,
    "modifications": 116815,
    "radiations": 117554
  },
  "intersection": {
    "count": 1247,
    "pct_cessions": 2.8
  },
  "signaux_recents": {
    "nouvelles_opportunites_7j": 42,
    "nouvelles_cessions_7j": 318,
    "derniere_maj_bodacc": "2026-03-17"
  },
  "scan_status": [
    {
      "type_annonce": "bodacc_a",
      "status": "done",
      "scan_year": 2025,
      "total_records_found": 56688,
      "completed_at": "2026-03-04T01:18:57"
    }
  ]
}
```

### Prompt d'exécution

Dans `app/Http/Controllers/ModuleCessions/StatsController.php`, ajoute une nouvelle méthode publique `vueEnsemble(): JsonResponse`.

Elle doit retourner en JSON les données suivantes (cache 10 minutes, clé `module_cessions_vue_ensemble`) :

**module_reprise** — depuis la table `companies` (modèle `App\Models\Company`) :
- `total_companies` : Company::whereNull('deleted_at')->count()
- `is_target` : count où is_target = true et deleted_at IS NULL
- `scored` : count des companies ayant au moins un enregistrement dans opportunity_scores (join ou whereHas)
- `valorisees` : count des companies ayant au moins un enregistrement dans company_valuations
- `score_moyen` : DB::table('opportunity_scores')->avg('score') arrondi 1 décimale
- `excellent` : count scores >= 75 dans opportunity_scores
- `good` : count scores entre 60 et 74
- `medium` : count scores entre 40 et 59
- `low` : count scores < 40
- `last_scan_date` : ScanHistory::latest()->value('created_at') — null si aucun

**module_cessions** — depuis BodaccScan pour scan_year = 2025 :
- `year` : 2025
- `cessions_total` : count where type_annonce = 'cession_fonds'
- `cessions_judiciaires` : count cession_type = 'judiciaire'
- `cessions_amiables` : count cession_type = 'amiable'
- `modifications` : count type_annonce = 'modification'
- `radiations` : count type_annonce = 'radiation'

**intersection** — SIRENs présents dans les 2 modules :
- `count` : DB::table('bodacc_scans')->where('type_annonce','cession_fonds')->where('scan_year',2025)->whereIn('siren', DB::table('companies')->where('is_target',true)->whereNull('deleted_at')->pluck('siren'))->count()
- `pct_cessions` : count / cessions_total * 100 arrondi 1 décimale (0 si cessions_total = 0)

**signaux_recents** :
- `nouvelles_opportunites_7j` : Company::where('is_target',true)->whereNull('deleted_at')->where('created_at','>=',now()->subDays(7))->count()
- `nouvelles_cessions_7j` : BodaccScan::where('type_annonce','cession_fonds')->where('created_at','>=',now()->subDays(7))->count()
- `derniere_maj_bodacc` : BodaccScan::max('date_publication') en string Y-m-d ou null

**scan_status** — BodaccScanJob::where('scan_year',2025)->orderBy('type_annonce')->get(['type_annonce','status','total_records_found','completed_at','scan_year'])

Ensuite, dans `routes/module_cessions.php`, dans le groupe `prefix('api/module-cessions')`, ajouter :
`Route::get('/vue-ensemble', [StatsController::class, 'vueEnsemble'])->name('module-cessions.vue-ensemble');`

Imports à ajouter en haut du Controller si absents :
- `use App\Models\Company;`
- `use App\Models\BodaccScanJob;`
- `use App\Models\ScanHistory;`

---

## TICKET-03 — Frontend : refonte complète de `Dashboard.tsx`

**Type :** Frontend — refonte majeure
**Fichier :** `resources/js/pages/ModuleCessions/Dashboard.tsx`
**Dépend de :** TICKET-02

### Maquette de la nouvelle page

```
┌──────────────────────────────────────────────────────────────┐
│  Vue d'ensemble                [Mis à jour : 17/03 11:00]   │
│  Tableau de bord global — Module Reprise · Cessions          │
├─────────────────────────┬────────────────────────────────────┤
│  MODULE REPRISE M&A      │  MODULE CESSIONS 2025             │
│  6 889 entreprises       │  279 573 annonces scannées        │
│  4 588 scorées (66%)     │  45 204 cessions de fonds         │
│  430 excellentes          │  116 815 modifications            │
│  score moyen : 60.4/100  │  117 554 radiations               │
│  [Voir les opportunités →]│  [Voir le tableau →]             │
├─────────────────────────┴────────────────────────────────────┤
│  DISTRIBUTION DES SCORES                                     │
│  Excellent ■■■■ 430 (9%)   Good ■■■■■■■■ 1 546 (34%)        │
│  Medium ■■■■■ 987 (22%)    Low ■■■■■■■ 1 625 (35%)          │
├──────────────────────────────────────────────────────────────┤
│  FUNNEL DE QUALIFICATION                                     │
│  ████████████████████ 279 573  Annonces BODACC scannées      │
│  █████                 6 889   Entreprises identifiées       │
│  ████                  4 588   Scorées                       │
│  ███                   1 976   Opportunités (score ≥ 60)     │
│  █                       430   Excellentes (score ≥ 75)      │
├──────────────────────────────────────────────────────────────┤
│  ⚡ INTERSECTION  1 247 cessions recoupent une procédure     │
│  collective M&A (2.8% des cessions de fonds 2025)           │
│  → Ce sont les cibles M&A les plus "chaudes"                │
├─────────────────────────┬────────────────────────────────────┤
│  SIGNAUX 7 DERNIERS JOURS│  ÉTAT DE LA DONNÉE               │
│  +42 nouvelles opport.   │  Dernier scan : 04/03/2026       │
│  +318 nouvelles cessions │  Budget Pappers : ~552€           │
│                          │  SIRENE : 100% couvert            │
│                          │  INPI : 3.1% couvert              │
├─────────────────────────┴────────────────────────────────────┤
│  ÉTAT DES SCANS (compact)                                    │
│  ✓ BODACC A — Cessions      Terminé  56 688 ann.  04/03     │
│  ✓ BODACC B — Modifications Terminé  682 967 ann. 04/03     │
│  ✓ BODACC B — Radiations    Terminé  561 166 ann. 04/03     │
└──────────────────────────────────────────────────────────────┘
```

### Prompt d'exécution

Réécris complètement `resources/js/pages/ModuleCessions/Dashboard.tsx`. Voici les instructions précises :

**1. Types TypeScript à définir en haut du fichier :**
```typescript
interface ModuleRepriseStats {
  total_companies: number;
  is_target: number;
  scored: number;
  valorisees: number;
  score_moyen: number;
  excellent: number;
  good: number;
  medium: number;
  low: number;
  last_scan_date: string | null;
}

interface ModuleCessionsStats {
  year: number;
  cessions_total: number;
  cessions_judiciaires: number;
  cessions_amiables: number;
  modifications: number;
  radiations: number;
}

interface VueEnsembleData {
  module_reprise: ModuleRepriseStats;
  module_cessions: ModuleCessionsStats;
  intersection: { count: number; pct_cessions: number };
  signaux_recents: {
    nouvelles_opportunites_7j: number;
    nouvelles_cessions_7j: number;
    derniere_maj_bodacc: string | null;
  };
  scan_status: Array<{
    type_annonce: string;
    status: 'pending' | 'running' | 'done' | 'failed';
    scan_year: number;
    total_records_found: number | null;
    completed_at: string | null;
  }>;
}
```

**2. Fetch :** Un seul `useEffect` au montage, fetch sur `/api/module-cessions/vue-ensemble`, pas d'auto-refresh. État : `data: VueEnsembleData | null` et `loading: boolean`.

**3. Section 1 — En-tête :**
Titre "Vue d'ensemble", description "Tableau de bord global — Module Reprise M&A · Module Cessions · État de la plateforme", et à droite un badge gris "Mis à jour {new Date().toLocaleString('fr-FR')}" avec une icône Clock.

**4. Section 2 — KPIs cross-module (grid 2 colonnes md:grid-cols-2) :**

Card gauche "Module Reprise M&A" — header bleu avec icône Building2 :
- Grande valeur : total_companies.toLocaleString('fr-FR') + label "entreprises en base"
- Ligne : is_target + "cibles M&A identifiées"
- Ligne : scored + "scorées (" + Math.round(scored/total_companies*100) + "%)"
- Ligne : score_moyen + "/100 score moyen"
- Ligne : excellent + "excellentes (≥75)" en vert
- Lien en bas : "Voir les opportunités →" href="/entreprises"

Card droite "Module Cessions 2025" — header orange avec icône TrendingDown :
- Grande valeur : cessions_total.toLocaleString('fr-FR') + label "annonces scannées"
- Ligne : cessions_total + "cessions de fonds" avec sous-lignes judiciaires/amiables
- Ligne : modifications + "modifications de dirigeants"
- Ligne : radiations + "radiations / dissolutions"
- Lien en bas : "Voir le tableau →" href="/module-cessions/entreprises"

**5. Section 3 — Distribution des scores :**
Card "Distribution des scores M&A". Grille 2x2 avec 4 blocs colorés :
- Excellent (≥75) : bg-green-50 border-green-200, count en vert, % du total scoré
- Good (60-74) : bg-blue-50 border-blue-200, count en bleu, %
- Medium (40-59) : bg-yellow-50 border-yellow-200, count en jaune, %
- Low (<40) : bg-red-50 border-red-200, count en rouge, %
Sous chaque bloc, une barre de progression colorée (width = % du total scoré).

**6. Section 4 — Funnel de qualification :**
Card "Entonnoir de qualification". 5 étapes, chacune est une div avec :
- Label à gauche (texte gris)
- Barre horizontale colorée (width proportionnel au max = bodacc_total de module_cessions)
- Valeur à droite en gras
Étapes dans l'ordre (valeurs depuis data) :
1. "Annonces BODACC scannées" → module_cessions.cessions_total + modifications + radiations (total bodacc)
2. "Entreprises identifiées" → module_reprise.total_companies
3. "Scorées" → module_reprise.scored
4. "Opportunités (score ≥ 60)" → module_reprise.good + module_reprise.excellent
5. "Excellentes (score ≥ 75)" → module_reprise.excellent
Couleurs des barres : bleu → vert progressivement.

**7. Section 5 — Intersection (Card avec fond amber-50 border-amber-200) :**
Icône Handshake amber. Texte :
"X entreprises en cession recoupent une procédure collective" (X = intersection.count en gras).
Sous-texte : "{pct_cessions}% des cessions de fonds 2025 correspondent à une cible M&A identifiée."
Texte italic gris : "Ce sont les opportunités M&A les plus immédiates — entreprise en vente ET en procédure."
Lien : "Voir ces entreprises →" href="/module-cessions/entreprises"

**8. Section 6 — Deux colonnes (grid md:grid-cols-2) :**

Card gauche "Signaux récents (7 derniers jours)" — icône Zap :
- Ligne avec TrendingUp vert : "+{nouvelles_opportunites_7j} nouvelles opportunités M&A"
- Ligne avec FileSearch bleu : "+{nouvelles_cessions_7j} nouvelles cessions détectées"
- Ligne grise : "Dernière publication BODACC : {derniere_maj_bodacc}"

Card droite "État de la donnée" — icône Database :
- Ligne : "Dernier scan BODACC : {last_scan_date formaté}" avec CheckCircle2 vert
- Ligne : "Budget Pappers restant : ~552€" avec icône CreditCard (valeur hardcodée pour l'instant, avec tooltip "Mis à jour manuellement")
- Ligne : "Couverture SIRENE : 100%" avec barre verte
- Ligne : "Couverture INPI : 3.1%" avec barre violette

**9. Section 7 — Scan monitoring compact :**
Card "État des scans BODACC 2025" avec icône FileSearch. Liste simple, une ligne par scan_status :
- Icône CheckCircle2 vert si status='done', XCircle rouge si 'failed', Clock gris sinon
- Label : BODACC_TYPE_LABELS[type_annonce] (définir le mapping)
- Badge statut (même ScanStatusBadge que l'original ou version inline simplifiée)
- "{total_records_found.toLocaleString('fr-FR')} annonces"
- "Terminé le {completed_at formaté}" si completed_at non null

**Imports à utiliser :**
- `Card, CardContent, CardHeader, CardTitle` depuis `@/components/ui/card`
- Icônes lucide-react : `Building2, TrendingDown, Handshake, CheckCircle2, XCircle, Clock, Database, FileSearch, TrendingUp, Zap, CreditCard`
- `AppSidebarLayout` depuis `@/layouts/app-sidebar-layout`
- `useEffect, useState` depuis react

Ne pas importer : recharts, react-select, StatsCard (construire les cards inline pour plus de contrôle visuel).

---

## TICKET-04 — Nettoyage résiduel

**Type :** Nettoyage
**Dépend de :** TICKET-03 validé

### Prompt d'exécution

Dans `resources/js/pages/ModuleCessions/Dashboard.tsx`, après avoir implémenté et validé TICKET-03, supprime les composants locaux qui ne sont plus utilisés :
- `ScanProgressCard`
- `SourceCoverageCards`
- `MonthlyBarChart`
- `YearSelector`
- `ScanStatusBadge` (sauf si réutilisé dans la Section 7)

Supprime également les imports devenus inutiles (ex: `RefreshCw`, `Wifi`, `Server`, `Fingerprint`, `AlertCircle`, `ArrowUpRight` de lucide-react, et l'import de `SourcesMethodologie`).

Vérifie qu'il ne reste aucune variable ou import unused avec `npm run build` ou en lisant les warnings TypeScript.

---

## Ordre d'exécution recommandé

| # | Ticket | Durée est. | Dépendance |
|---|--------|------------|------------|
| 1 | TICKET-01 Renommage | 5 min | — |
| 2 | TICKET-02 Backend API | 30 min | — |
| 3 | TICKET-03 Frontend refonte | 1h30 | TICKET-02 |
| 4 | TICKET-04 Nettoyage | 10 min | TICKET-03 validé |
