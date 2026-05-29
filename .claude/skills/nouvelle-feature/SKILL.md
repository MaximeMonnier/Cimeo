---
name: nouvelle-feature
description: >
  Audit de réutilisation OBLIGATOIRE avant d'implémenter une nouvelle fonctionnalité dans Cimeo.
  À utiliser dès que l'utilisateur demande d'ajouter / créer / implémenter une feature, une page,
  un écran, un endpoint, un filtre, un calcul, un composant, un service, un export, etc.
  Force la vérification de l'existant (composants, services, controllers, repositories, DTOs,
  modèles, types, hooks, utils) pour réutiliser ou étendre au lieu de dupliquer, côté front ET back,
  puis impose l'implémentation conforme à PATTERNS.md. Objectif : zéro doublon, zéro code mort.
---

# Pré-vol « nouvelle feature » — Cimeo

But : **ne jamais créer un nouveau composant/service/type/fonction si un équivalent existe déjà.**
On réutilise, on étend, on factorise — on ne duplique pas. On suit `PATTERNS.md` à la lettre.

> RÈGLE D'OR : aucune création de fichier/fonction tant que l'inventaire de l'existant (Phase 2)
> n'est pas fait et que la « carte de réutilisation » (Phase 3) n'est pas validée par l'utilisateur.

## Phase 1 — Cadrer le besoin
1. Reformuler la feature en 2-3 lignes : quel écran, quelle donnée, quel calcul, quel flux.
2. Découper en briques techniques : front (page/composant/type/hook), back (route/controller/service/repo/DTO/modèle/API externe).
3. Lire les CLAUDE.md des zones concernées **avant** de chercher (ils listent l'existant) :
   - Back : `app/CLAUDE.md`, `app/Services/CLAUDE.md`, `app/Http/Controllers/CLAUDE.md`,
     `app/Models/CLAUDE.md`, `app/Http/Integrations/CLAUDE.md`, `routes/CLAUDE.md`.
   - Front : `resources/CLAUDE.md`, `resources/js/types/CLAUDE.md`, `resources/js/utils/CLAUDE.md`,
     `resources/js/layouts/CLAUDE.md`, + le CLAUDE.md du module (ModuleVendeur/ModuleCessions).
   - Transverse : `PATTERNS.md`, `DECISIONS.md`. Pour toute feature impliquant des stats/agrégations : `OPTIMISATION.md`.

## Phase 2 — Inventaire de l'existant (NE RIEN CRÉER ENCORE)
Pour CHAQUE brique, chercher un équivalent réutilisable. Utiliser Grep/Glob, pas la mémoire.

### Back — vérifier avant de créer
| Brique | Où chercher d'abord | Règle anti-doublon |
|--------|---------------------|--------------------|
| Service métier | `app/Services/**` (cf. `app/Services/CLAUDE.md`) | Étendre un service existant plutôt qu'en créer un proche |
| Requête complexe | `app/Repository/*.php` (Company, Analytics, Cessions, Vendeur, Listing, MaNews) | Ajouter une méthode au repo du domaine — JAMAIS de query builder dans un Controller |
| Controller | `app/Http/Controllers/**` | Réutiliser/étendre le controller du domaine ; déléguer au Service/Repo |
| DTO | `app/DTO/**` | Pas de tableau brut entre services — réutiliser le DTO existant |
| Modèle / relation | `app/Models/**` | Vérifier qu'une relation (`opportunityScore`, `valuation`…) ou un champ n'existe pas déjà |
| Critère scoring / méthode valorisation | `app/Services/Scoring/Criteria/**`, `app/Services/Valuation/Strategies/**` | Implémenter l'interface existante, injecter — ne pas réinventer le moteur |
| API externe | `app/Http/Integrations/**` | Un connecteur Saloon par API : ne PAS en recréer un pour une API déjà intégrée |
| Logique NAF | `NafService` (singleton) | Ne JAMAIS dupliquer la logique NAF/familles |
| Clé de cache | `app/Support/CacheKeys.php` | Réutiliser/ajouter une constante, pas une string magique |

### Front — vérifier avant de créer
| Brique | Où chercher d'abord | Règle anti-doublon |
|--------|---------------------|--------------------|
| Composant UI de base | `resources/js/components/ui/**` (Shadcn) | Utiliser tel quel — ne pas réécrire un button/card/table/badge |
| Composant transverse | `resources/js/components/common/**` (StatsCard, StatusBadge, SearchBar, LoadingSpinner…) | Réutiliser avant de créer |
| Composant spécifique | `resources/js/components/{domaine}/**` | Étendre l'existant du domaine |
| Hook | `resources/js/hooks/**` (useDebounce, usePaginatedFetch, useIsMobile, useTheme, useCsrfToken) | Ne pas réécrire un fetch paginé / debounce / csrf maison |
| Type / interface | `resources/js/types/index.ts` (SOURCE DE VÉRITÉ) | Importer depuis `@/types` — JAMAIS de type local dupliqué. Étendre l'interface si besoin |
| Utilitaire | `resources/js/lib/utils.ts` (`cn`, `getLevelBadgeClass`, `LEVEL_COLORS`), `resources/js/utils/nafUtils.ts` | Réutiliser — ne pas re-hardcoder couleurs/classes/familles NAF |
| Layout | `resources/js/layouts/app-sidebar-layout.tsx` | Toute page passe par ce layout |
| Récupération de données | Props Inertia (ADR-001) | `fetch()` interdit sans justification dans DECISIONS.md |

Commandes types :
```bash
# Un composant/hook/type existe-t-il déjà ?
grep -ri "stats\?card\|StatsCard" resources/js/components/ resources/js/types/
# Un service/méthode repo couvre-t-il déjà ce besoin ?
grep -rn "function .*Score\|public function get" app/Services/ app/Repository/
# Une interface est-elle déjà définie ?
grep -n "interface \|type " resources/js/types/index.ts
```

## Phase 3 — Carte de réutilisation + PLAN D'IMPLÉMENTATION (à VALIDER avant d'écrire)
TOUJOURS présenter, puis attendre le feu vert de l'utilisateur avant toute écriture de code.

**3.1 — Carte de réutilisation :**

| Brique du besoin | Existant trouvé | Décision | Justification |
|------------------|-----------------|----------|---------------|
| ex. KPI cards | `common/StatsCard` | ♻️ Réutiliser | couvre le besoin tel quel |
| ex. liste paginée | `usePaginatedFetch` + `CompanyTable` | ➕ Étendre | ajouter une colonne |
| ex. nouveau calcul X | _(rien)_ | 🆕 Créer | aucun service ne le couvre — placé dans `app/Services/…` |

Décisions : ♻️ Réutiliser tel quel · ➕ Étendre l'existant · 🆕 Créer (UNIQUEMENT si aucun équivalent —
justifier). Tout 🆕 doit dire où le fichier ira et quel pattern PATTERNS.md il suit.

**3.2 — Plan d'implémentation (OBLIGATOIRE, toujours proposé) :**
Présenter un plan étape par étape AVANT de coder :
1. Ordre des modifications (back d'abord : modèle/migration → repo → service → controller → route ;
   puis front : type → composant → page → lien sidebar).
2. Pour chaque étape : fichier touché, ce qu'on réutilise/étend/crée, pattern PATTERNS.md appliqué.
3. **Stratégie de performance** de la feature (voir 3.3) — décrite dès le plan, pas après coup.
4. Points de validation où je m'arrête pour ton accord.

**3.3 — Optimisation des requêtes (pensée DÈS le plan, maximisée pour le temps de chargement) :**
Toute brique qui lit des données doit être conçue pour un chargement minimal :
- Lister chaque requête SQL que la feature ajoutera ; viser **le moins de requêtes possible**
  (agrégation en une passe — `PATTERNS.md §6` ; pas de N+1 ; `with([...])` pour l'eager loading).
- Pour chaque requête sur une grosse table (`bodacc_scan`, `companies`, `vendeur_scores`…) :
  prévoir l'index couvrant nécessaire et le `EXPLAIN` de vérification.
- Toute agrégation lourde (> ~1 s même indexée) NE doit PAS s'exécuter en requête HTTP :
  appliquer `OPTIMISATION.md` (cache + réchauffage, ou table de stats précalculées).
- Cible explicite dans le plan : **premier chargement de la page < 300 ms**.
- Si la feature est une page de stats lourde, prévoir d'enchaîner avec le skill `optimiser-page` pour mesurer.

## Phase 4 — Implémentation (après validation du plan)
- Respecter `PATTERNS.md` : Repository (pas de query en Controller), Service Layer, connecteurs Saloon
  (`defaultConfig()` obligatoire), trait `ApiResponds` pour le JSON, props Inertia côté front.
- Réutiliser les conventions de styling : `cn()`, `getLevelBadgeClass()`, icônes `lucide-react`.
- **Appliquer la stratégie de perf définie en 3.3** : index couvrants, agrégation en une passe,
  pas de calcul lourd en requête HTTP. MESURER (profilage SQL) les requêtes ajoutées et confirmer < 300 ms.
- Nouveau type → l'ajouter dans `types/index.ts` (pas en local). Nouvelle clé de cache → `CacheKeys`.

## Phase 5 — Cohérence + mise à jour doc AUTOMATIQUE (clôture de la feature)
- Vérifier qu'on n'a pas laissé de doublon (ancien composant/route/type devenu redondant → supprimer).
- Si un nouveau pattern a émergé → `PATTERNS.md` ; si un choix structurant a été fait → `DECISIONS.md` ;
  si une optimisation notable → Journal d'`OPTIMISATION.md`.
- **TOUJOURS, en fin de feature, enchaîner le skill `update-claude-docs`** pour synchroniser les CLAUDE.md
  impactés avec le code qu'on vient d'écrire. Ne pas attendre que l'utilisateur le demande.
  Objectif : la doc est toujours à jour à la fin → l'utilisateur peut fermer la conversation et en
  reprendre une nouvelle sur des CLAUDE.md fiables, sans perte de contexte.

## Garde-fous
- **Ne crée jamais un fichier neuf sans avoir prouvé (Phase 2) qu'aucun équivalent n'existe.**
- En cas de doute entre étendre et créer : proposer les deux options à l'utilisateur, recommander l'extension.
- Ne contourne pas un pattern « pour aller plus vite » — c'est ce qui crée la dette et les doublons.
- Si la doc CLAUDE.md semble diverger du code réel, le signaler (et proposer `update-claude-docs`).
