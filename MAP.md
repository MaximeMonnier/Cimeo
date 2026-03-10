# MAP.md — Roadmap Module Analyse (Cessions + Opportunités)

> Ce fichier contient la roadmap d'évolution du **Module Cessions / Analyse** vers un hub unifié
> de données M&A — croisant opportunités de reprise, détection de cessions, et transparence des sources.
> Chaque étape est accompagnée d'un **prompt prêt à copier-coller** pour une IA (Claude Code, etc.).
>
> **Stack :** Laravel 12 / PHP 8.3 + MySQL 5.7 + React 19 / TypeScript / Inertia.js + Recharts + Leaflet
> **Référence codebase :** CLAUDE.md (racine) + app/CLAUDE.md + resources/CLAUDE.md

---

## Vision d'ensemble

```
Module Cessions (existant)          Module Reprise (existant)
  ├── Scan BODACC A/B                  ├── Procédures collectives
  ├── Analyse Sectorielle              ├── Scoring M&A (0-100)
  ├── Comparaison annuelle             ├── Valorisations
  └── Import CSV RCS                   └── Fiche entreprise
              │                                   │
              └──────────────┬────────────────────┘
                             ▼
                    [ Module Analyse — Hub Unifié ]
                      ├── Synthèse Marché          ← M-01
                      ├── Croisement Cessions × Reprise  ← M-02
                      ├── Analyse Sectorielle enrichie   ← M-03
                      └── Sources & Méthodologie         ← M-04
```

---

## Priorités

| # | Étape | Effort | Impact | Données requises |
|---|-------|--------|--------|-----------------|
| M-01 | Page Synthèse Marché | M | ⭐⭐⭐ | Existantes |
| M-02 | Croisement SIREN Cessions × Reprise | M | ⭐⭐⭐ | Existantes |
| M-03 | Couche Opportunités dans Analyse Sectorielle | S | ⭐⭐ | Existantes |
| M-04 | Bandeau Sources & Méthodologie | S | ⭐⭐ | Existantes |
| M-05 | Distinction cessions judiciaires vs amiables | M | ⭐⭐ | BODACC (à re-parser) |
| M-06 | Score de probabilité de cession par entreprise | L | ⭐⭐⭐ | Existantes + calcul |
| M-07 | Estimation valeur marché annuelle (€) | M | ⭐⭐ | CompanyValuation |

---

## M-01 — Page "Synthèse Marché"

**Priorité :** Haute | **Effort :** M (4-6h) | **Données :** 100% existantes en base

### Objectif
Créer une nouvelle page dans le Module Cessions qui répond à la question centrale :
**"Combien d'entreprises ont été vendues cette année, dans quels secteurs, et quelle est la valeur estimée du marché ?"**

### Ce qui existe déjà
- `bodacc_scan_2025` / `rcs_changes_2025` → cessions détectées (Module Cessions)
- `companies` + `opportunity_scores` + `company_valuations` → procédures + scores + prix (Module Reprise)
- Croisement possible via `siren` (clé commune aux deux modules)

### Maquette des KPIs attendus
- Cessions de fonds détectées (BODACC A)
- Entreprises en procédure collective (Module Reprise)
- **Intersection : entreprises présentes dans les deux** → estimation des reprises judiciaires
- Valeur de marché estimée (somme des `valuation_median` des entreprises croisées)
- Top 5 secteurs par volume de cessions
- Taux d'activité M&A par région (carte)

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / React 19 / TypeScript / Inertia.js.

CONTEXTE TECHNIQUE (lire CLAUDE.md + app/CLAUDE.md avant de coder) :
- Table `bodacc_scan_2025` : annonces BODACC 2025 avec colonnes `siren`, `type_annonce` (bodacc_a / bodacc_b_modif / bodacc_b_rad), `date_parution`, `famille_naf`
- Table `companies` : entreprises détectées en procédure collective, `is_target=true` si procédure, `siren` comme clé
- Table `opportunity_scores` : score 0-100 par company_id
- Table `company_valuations` : `valuation_min`, `valuation_median`, `valuation_max` par company_id
- Connecteur ModuleCessions existant : `app/Http/Controllers/ModuleCessions/StatsController.php`
- Page existante : `resources/js/pages/ModuleCessions/Dashboard.tsx` (exemple d'architecture)

TÂCHE :
Créer une nouvelle page "Synthèse Marché" dans le Module Cessions :

1. Backend — `app/Http/Controllers/ModuleCessions/SyntheseController.php`
   - Méthode `index()` : retourner via Inertia::render('ModuleCessions/Synthese', [...])
   - Méthode API `GET /api/module-cessions/synthese?year=2025` : retourner JSON avec :
     * `cessions_total` : COUNT BODACC A pour l'année
     * `procedures_total` : COUNT companies où is_target=true ET procedure_date LIKE 'année%'
     * `intersection_count` : COUNT des SIREN présents dans bodacc_scan_2025 (type=bodacc_a) ET dans companies (is_target=true)
     * `valeur_marche_min/median/max` : SUM des valuation_min/median/max des entreprises en intersection
     * `top_secteurs` : top 10 famille_naf par COUNT dans bodacc_a pour l'année
     * `evolution_vs_precedent` : comparaison avec l'année précédente en %

2. Route : ajouter dans `routes/module_cessions.php`

3. Frontend — `resources/js/pages/ModuleCessions/Synthese.tsx`
   - Header "Synthèse Marché [année]" avec sélecteur d'année 2024/2025
   - Row 1 : 4 KPI cards (cessions, procédures, intersection, valeur marché médiane)
   - Row 2 : BarChart recharts top secteurs NAF
   - Row 3 : Carte Leaflet par département (reprendre DepartementMapCessions existant)
   - Row 4 : Bloc "Comment ces chiffres sont calculés" avec explication méthodologique
   - Note de transparence : distinguer "mesuré directement (BODACC)" vs "estimé (croisement SIREN)"

4. Ajouter le lien dans la sidebar : `resources/js/layouts/app-sidebar-layout.tsx`
   Insérer "Synthèse Marché" entre "Scan Cessions" et "Tableau Entreprises"

Conventions : pattern fetch useCallback/useEffect comme dans Dashboard.tsx du module, StatsCard de components/common/, DepartementMapCessions de components/module-cessions/.
```

---

## M-02 — Croisement SIREN : Cessions × Opportunités

**Priorité :** Haute | **Effort :** M (3-4h) | **Données :** 100% existantes en base

### Objectif
Dans le tableau "Entreprises" du Module Cessions, signaler quelles entreprises sont **aussi** dans le Module Reprise avec un score M&A. Permettre de naviguer directement vers la fiche entreprise.

### Ce qui doit changer
- `EntreprisesController.php` (ModuleCessions) : enrichir la requête avec un LEFT JOIN sur `companies` + `opportunity_scores` via SIREN
- `Entreprises.tsx` (ModuleCessions) : afficher un badge "Opportunité ⭐ 82/100" sur les lignes concernées, cliquable vers `/entreprise/{siren}`

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / React 19 / TypeScript / Inertia.js.

CONTEXTE :
- `app/Http/Controllers/ModuleCessions/EntreprisesController.php` : gère le tableau des entreprises du module cessions
- Table `bodacc_scan_2025` (ou `rcs_changes_2025`) : données cessions, avec colonne `siren`
- Table `companies` : colonne `siren`, `is_target`, `health_status`
- Table `opportunity_scores` : `company_id`, `score`, `level`
- Page React : `resources/js/pages/ModuleCessions/Entreprises.tsx`

TÂCHE :
1. Dans `EntreprisesController.php`, pour chaque résultat de la liste :
   - Faire un LEFT JOIN (ou subquery) sur `companies` via SIREN pour récupérer `companies.id`, `health_status`, `is_target`
   - Si is_target=true, faire un LEFT JOIN sur `opportunity_scores` pour récupérer `score` et `level`
   - Ajouter dans le résultat JSON : `opportunity_score: { score, level } | null` et `company_id: number | null`

2. Dans `Entreprises.tsx` (ModuleCessions) :
   - Si `opportunity_score` non null : afficher un badge coloré selon `level` (utiliser getLevelBadgeClass de @/lib/utils)
   - Le badge est cliquable → lien vers `/entreprise/{siren}`
   - Si null : ne rien afficher (pas de bruit visuel)

3. Ajouter un filtre optionnel "Avec opportunité M&A uniquement" (checkbox) dans le panneau de filtres existant

Conventions : utiliser getLevelBadgeClass() de @/lib/utils pour les couleurs, ne pas hardcoder. Les badges score doivent être identiques visuellement à ceux du module Reprise.
```

---

## M-03 — Couche Opportunités dans Analyse Sectorielle

**Priorité :** Moyenne | **Effort :** S (2-3h) | **Données :** 100% existantes

### Objectif
Dans le tableau "Détail par secteur" de la page Analyse Sectorielle, ajouter deux colonnes :
- **Opportunités Reprise** : nombre d'entreprises du Module Reprise dans ce secteur (is_target=true)
- **Score moyen** : score M&A moyen des opportunités de ce secteur

Et un lien "Voir les X opportunités" → filtre sur la page Entreprises du Module Reprise.

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / React 19 / TypeScript / Inertia.js.

CONTEXTE :
- `app/Http/Controllers/ModuleCessions/AnalyseSectorielleController.php` : calcule les données sectorielles
- Endpoint existant : `GET /api/module-cessions/analyse/secteurs?year=2025`
- Table `companies` : `naf_code` (ex: "47.11Z"), `is_target`
- Table `opportunity_scores` : `score`, `level` par company_id
- La famille NAF dans le Module Cessions est une chaîne libre (ex: "Commerce de détail")
  et le naf_code dans companies est un code comme "47.11Z" — il faudra mapper les 2 premiers chiffres

TÂCHE :
1. Dans `AnalyseSectorielleController.php`, enrichir la réponse de `/api/module-cessions/analyse/secteurs` :
   - Ajouter `reprise_count` : COUNT des companies où SUBSTRING(naf_code, 1, 2) correspond au code secteur et is_target=true
   - Ajouter `reprise_avg_score` : AVG(opportunity_scores.score) pour ces entreprises
   - Ajouter `reprise_sector_filter` : les 2 premiers chiffres du code NAF pour construire le lien de filtre

2. Dans `AnalyseSectorielle.tsx`, dans le tableau "Détail par secteur" :
   - Ajouter colonne "Opportunités Reprise" : afficher le count avec un badge vert si > 0
   - Ajouter colonne "Score moyen" : afficher le score moyen formaté "/100"
   - Rendre ces cellules cliquables → lien vers `/opportunites?naf_prefix={code}` (filtre secteur)
   - Mettre à jour l'interface TypeScript `SecteurData` pour inclure `reprise_count`, `reprise_avg_score`, `reprise_sector_filter`

Note : si le mapping famille NAF (texte libre) → code NAF (chiffres) est complexe, commencer par une approximation sur les 2 premiers chiffres et noter une TODO pour affiner.
```

---

## M-04 — Bandeau Sources & Méthodologie

**Priorité :** Moyenne | **Effort :** S (2h) | **Données :** Aucune nouvelle

### Objectif
Ajouter dans le Module Cessions un composant `SourcesMethodologie` réutilisable qui explique :
- D'où viennent chaque type de données
- Ce que chaque signal signifie concrètement pour un investisseur M&A
- Les limites connues de chaque source

Ce composant s'affiche en bas de chaque page du module (pliable par défaut).

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / React 19 / TypeScript / Inertia.js.

TÂCHE :
Créer `resources/js/components/module-cessions/SourcesMethodologie.tsx`

C'est un composant Accordion (utiliser le composant Accordion de @/components/ui/accordion déjà disponible) avec 4 sections dépliables :

Section 1 — "BODACC A : Cessions de fonds" (source officielle DILA, gratuite)
  Contenu : "Une cession de fonds publiée au BODACC A signifie qu'un acte notarié ou judiciaire a été enregistré pour la vente de tout ou partie d'un fonds de commerce. Ces cessions incluent les ventes amiables et les plans de cession judiciaires. Elles ne comprennent pas les cessions de titres (vente de parts sociales), qui ne nécessitent pas de publication au BODACC."

Section 2 — "BODACC B : Modifications & Radiations"
  Contenu : "Un changement de dirigeant (BODACC B modifications) peut signaler une transmission d'entreprise en cours, un départ à la retraite ou une restructuration. C'est un signal indirect, non confirmé. Une radiation (BODACC B radiations) indique la cessation définitive d'activité — à distinguer d'une cession."

Section 3 — "Croisement avec le Module Reprise"
  Contenu : "Certaines entreprises apparaissent dans les deux modules : elles ont fait l'objet d'une procédure collective (détectée via BODACC procédures) ET d'une cession de fonds. Ce croisement, réalisé via le SIREN, identifie les reprises judiciaires probables. L'estimation reste indicative car les délais entre procédure et cession peuvent dépasser l'année civile."

Section 4 — "Ce que nous ne pouvons pas mesurer"
  Contenu : "Les cessions amiables de titres (vente de parts SAS/SARL sans publication BODACC), les transmissions familiales non publiées, et les cessions sous seuil de publication légale ne sont pas visibles dans nos données. Le volume réel de cessions en France est donc supérieur aux chiffres présentés ici."

Le composant :
- Props : `className?: string`
- Affichage : header "Sources & Méthodologie" avec icône Info (lucide-react), accordéon fermé par défaut
- Style : fond muted, texte sm, identique au reste du module
- Ajouter ce composant en bas de Dashboard.tsx, Comparaison.tsx et AnalyseSectorielle.tsx du module
```

---

## M-05 — Distinction Cessions Judiciaires vs Amiables

**Priorité :** Moyenne | **Effort :** M (4-5h) | **Données :** Re-parsing BODACC

### Objectif
Dans les données BODACC A actuellement stockées, distinguer les cessions qui font suite à une procédure collective (plan de cession judiciaire) de celles qui sont purement amiables. Les deux ont des implications M&A très différentes.

### Comment identifier une cession judiciaire
Le texte des annonces BODACC contient des mots-clés : "plan de cession", "jugement arrêtant un plan", "liquidateur", "administrateur judiciaire", "redressement judiciaire", "procédure collective".

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / React 19 / TypeScript / Inertia.js.

CONTEXTE :
- Table `bodacc_scan_2025` : colonnes `type_annonce='bodacc_a'`, `contenu_json` (JSON de l'annonce brute), `siren`
- Le champ `contenu_json` contient le texte complet de l'annonce BODACC, notamment un champ `texte` ou `complementJugement`

TÂCHE :
1. Migration : ajouter colonne `cession_type ENUM('amiable', 'judiciaire', 'unknown') DEFAULT 'unknown'` sur `bodacc_scan_2025`

2. Commande Artisan `php artisan cessions:classify` :
   - Parcourt toutes les lignes `type_annonce='bodacc_a'` en chunk(500)
   - Extrait le texte de l'annonce depuis `contenu_json`
   - Détecte les mots-clés judiciaires : ['plan de cession', 'liquidateur', 'administrateur judiciaire', 'redressement judiciaire', 'procédure collective', 'jugement']
   - Si match → `cession_type='judiciaire'`, sinon → `cession_type='amiable'`
   - Affiche statistiques en fin de traitement

3. Mettre à jour `StatsController.php` : distinguer dans les stats `cessions_amiables` et `cessions_judiciaires`

4. Mettre à jour `Dashboard.tsx` du module : afficher les 2 types séparément dans les KPIs avec une note explicative

Note : ne pas modifier les données originales du JSON, uniquement la colonne `cession_type`.
```

---

## M-06 — Score de Probabilité de Cession

**Priorité :** Basse (Phase 2) | **Effort :** L (6-8h) | **Impact :** Différenciant

### Objectif
Pour chaque entreprise en procédure collective dans le Module Reprise, calculer un **score de probabilité de cession** (0-100) basé sur :
- Type de procédure (redressement judiciaire → plus de chance de cession qu'une liquidation directe)
- Fraîcheur de la procédure (< 6 mois → plan de cession encore possible)
- Secteur (certains secteurs ont historiquement un meilleur taux de reprise)
- Taille (les entreprises de 10-50 salariés sont plus facilement reprises)
- Score M&A déjà élevé (si déjà bien scorée = cible attractive)

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / React 19 / TypeScript / Inertia.js.
Stack backend : Laravel 12, PHP 8.3, pattern Services/Scoring avec CriterionInterface.

CONTEXTE :
- `app/Services/Scoring/OpportunityScorer.php` : scorer principal, 5 critères, 100 points
- `app/Services/Scoring/Criteria/` : dossier des critères (SectorCriterion, HealthCriterion, etc.)
- Table `opportunity_scores` : score, level, confidence, criteria_details (JSON)

TÂCHE :
Créer un second scorer : `app/Services/Scoring/CessionProbabilityScorer.php`

Critères (total 100 points) :
1. Type procédure (30pts) : redressement_judiciaire=28, sauvegarde=25, collective_procedure=20, liquidation_recent=15, liquidation_old=5
2. Fraîcheur (25pts) : < 3 mois=25, 3-6 mois=20, 6-12 mois=15, 1-2 ans=8, > 2 ans=3
3. Secteur (20pts) : secteurs avec taux de reprise historiquement élevés (commerce de détail, restauration, artisanat) = 18-20 ; secteurs à faible taux = 8-10
4. Taille (15pts) : 10-50 salariés=15, 5-10=12, 1-5=8, 50+=6
5. Attractivité M&A (10pts) : utiliser l'opportunityScore existant / 10 (score 80+ = 10pts, score 40- = 2pts)

Implémenter :
- `CessionProbabilityScorer.php` avec méthode `score(Company $company): CessionProbabilityResult`
- `CessionProbabilityResult` DTO : score, probability_label (haute/moyenne/faible), reasoning (array)
- Commande `php artisan scoring:cession-probability` qui calcule et stocke les scores
- Nouvelle table `cession_probability_scores` (migration) : company_id, score, probability_label, criteria_details JSON
- Afficher le score dans la fiche entreprise `EntrepriseDetails.tsx` et dans le Module Cessions (croisement)

Suivre exactement les patterns de `OpportunityScorer.php` et `CriterionInterface`.
```

---

## M-07 — Estimation Valeur du Marché Annuel

**Priorité :** Basse (Phase 2) | **Effort :** M (3-4h) | **Données :** CompanyValuation

### Objectif
Sur la page Synthèse Marché (M-01), ajouter une section "Valeur estimée du marché" :
- Somme des valorisations médianes des entreprises en intersection (cessions × procédures)
- Intervalle de confiance (min/max)
- Disclaimer clair sur les hypothèses

### Prompt IA

```
Tu travailles sur une plateforme M&A Laravel 12 / React 19 / TypeScript / Inertia.js.

CONTEXTE :
- `SyntheseController.php` (créé en M-01) : controller de la synthèse marché
- Table `company_valuations` : `valuation_min`, `valuation_median`, `valuation_max`, `confidence` par company_id
- Seulement ~2 347 entreprises ont une valorisation (51% des scorées) — important pour le disclaimer

TÂCHE :
Dans `SyntheseController.php`, enrichir l'endpoint `/api/module-cessions/synthese` avec :

1. `valeur_marche` : {
     min: SUM(valuation_min) pour les entreprises en intersection (croisement M-01),
     median: SUM(valuation_median),
     max: SUM(valuation_max),
     nb_valorisees: COUNT des entreprises avec valorisation,
     nb_intersection: COUNT total intersection,
     taux_couverture: nb_valorisees / nb_intersection * 100,
     disclaimer: "Basé sur {nb_valorisees} entreprises valorisées sur {nb_intersection} détectées en intersection. Les cessions amiables non publiées ne sont pas incluses."
   }

2. `valeur_par_secteur` : top 5 secteurs avec leur fourchette de valorisation agrégée

Dans `Synthese.tsx` (M-01) :
- Ajouter une section "Valeur estimée du marché" avec les fourchettes min/median/max
- Badge orange "Estimation — {taux_couverture}% couverture" visible en permanence
- Tooltip d'explication sur le badge : "Cette estimation est basée sur les entreprises ayant une valorisation calculée. Le marché réel est supérieur."
- Graphique bar horizontal (recharts) : top 5 secteurs par valeur médiane estimée

Note : ne jamais afficher cette estimation sans le badge de couverture et le disclaimer.
```

---

## Ordre d'exécution recommandé

```
Semaine 1 : M-04 (Sources & Méthodologie)     ← Rapide, impact immédiat crédibilité
            M-03 (Couche Opportunités)          ← Rapide, données existantes

Semaine 2 : M-01 (Synthèse Marché)             ← Page centrale, dépend de rien
            M-02 (Croisement SIREN)             ← Enrichit Entreprises Module Cessions

Semaine 3 : M-05 (Classification judiciaire/amiable)  ← Qualité données

Phase 2   : M-06 (Score Probabilité Cession)   ← Feature différenciante
            M-07 (Valeur Marché)                ← Dépend de M-01
```

---

*Dernière mise à jour : mars 2026 — Roadmap Module Analyse v1.0*
