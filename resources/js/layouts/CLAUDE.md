# CLAUDE.md — `js/layouts/` : Layout Principal

> Un seul fichier : `app-sidebar-layout.tsx` (871 lignes).
> Toutes les pages l'utilisent. Lire ce fichier avant de toucher à la navigation.

## Usage dans une page

```typescript
import AppLayout from '@/layouts/app-sidebar-layout'

export default function MaPage() {
    return (
        <AppLayout title="Titre affiché dans l'onglet">
            {/* contenu */}
        </AppLayout>
    )
}
```

---

## Architecture de la sidebar

```
┌──────┬────────────────────────┐
│ Rail │  Nav panel (collapse)  │
│ 4rem │  160-400px (resize)    │
│      │                        │
│  🔵  │  ● Reprise             │
│  🔵  │    - Vue d'ensemble    │
│  🔵  │    - Reprise           │
│  🔵  │    - ...               │
└──────┴────────────────────────┘
```

- **Rail gauche (4rem fixe)** : bulles de modules, logo, avatar utilisateur
- **Panel nav (redimensionnable)** : items du module actif, min 160px / max 400px / défaut 240px
- **État persisté** dans `localStorage` : module actif, largeur sidebar, ouvert/fermé

---

## Les 5 modules (`MODULES` array)

Ordre dans le rail (août 2026) — du haut vers le bas :

| Position | Id | Label | État | Items |
|----------|----|-------|------|-------|
| 1 | `entreprises-actives` | Entreprises | ✅ Actif | Toutes les entreprises (→ `route('entreprises-actives.index')`, **sans** `exact`) |
| 2 | `vendeur` | Vendeur | ✅ Actif | Vue d'ensemble, Vendeurs potentiels, Acheteurs actifs, Analyse, Guide Vendeur |
| 3 | `opportunites` | Reprise | ✅ Actif | Vue d'ensemble (→ `route('dashboard')`, `exact:true`), Reprise, Analytics, Mes Données, Guide |
| 4 | `analyse` | Cessions | ✅ Actif | Vue d'ensemble, Tableau Entreprises, Comparaison, Analyse sectorielle, Import CSV RCS, Guide Cessions |
| 5 | `acheteur` | Acheteur | 🔜 `soon: true` | Mes Recherches, Favoris, Alertes |

**Logique de l'ordre** — du plus large au plus tardif :
1. **Entreprises actives** : le marché dans son ensemble, sans qualification. Le point de départ d'une recherche.
2. **Vendeur** : la meilleure opportunité — entreprise saine, signaux de cession détectés avant la concurrence.
3. **Reprise** : procédures collectives — encore actionnable, mais tardif.
4. **Cessions** : analyse de marché rétrospective — non actionnable directement.

**Module par défaut** : `'vendeur'` — utilisé quand aucune URL ne correspond et qu'aucun `localStorage` n'est présent (nouveaux utilisateurs).

⚠️ **`exact: true` est réservé aux items SANS page enfant.** « Toutes les entreprises » l'a perdu
en août 2026, quand la route a gagné sa fiche `/entreprises-actives/{siren}` : avec `exact`,
`isItemActive()` renvoyait false sur la fiche — l'entrée perdait sa surbrillance **et** la détection
de module ne trouvait plus rien, la sidebar retombant sur le module mémorisé en `localStorage`.
Même convention que « Vendeurs potentiels », qui a lui aussi une fiche par SIREN. Le réflexe à
avoir en ajoutant une route enfant : vérifier l'`exact` de son parent.

⚠️ Le module `analyse` a l'`id: 'analyse'` mais s'affiche avec `label: 'Cessions'` et `groupLabel: 'Module Cessions'` depuis avr 2026. Ne pas renommer l'`id` sans mettre à jour le `localStorage` associé.

⚠️ Le module `opportunites` a l'`id: 'opportunites'` mais s'affiche avec `label: 'Reprise'` et `groupLabel: 'Module Reprise'` depuis mai 2026. Ne pas renommer l'`id` sans mettre à jour le `localStorage` associé.

**Impression / Export PDF** — la sidebar (`AppSidebarPanel`) et le header top (`<header>`) portent la classe `print:hidden`. Ils sont automatiquement masqués lors de `window.print()`. Le contenu principal occupe toute la largeur (flex layout). Ne pas supprimer ces classes.

**Module `vendeur`** — 7 items (mai 2026) : Vue d'ensemble, Vendeurs potentiels, Acheteurs actifs, Analyse, Annonces officielles, Veille Presse, Guide Vendeur. Routes nommées : `module-vendeur.dashboard`, `.vendeurs`, `.acquereurs`, `.analyse`, `.annonces`, `.presse-ma`, `.guide`. Fichier routes : `routes/module_vendeur.php`.

Les items `soon: true` sont désactivés (pointer-events-none, opacité réduite, badge "Bientôt").

**Carte d'accueil (`/`)** — depuis le 2026-06-02, `/` rend la **page Carte** (cross-module, `name: home`) ; le Dashboard du Module Reprise est sur `/tableau-de-bord` (`route('dashboard')`). Conséquences sur ce layout :
- Module Reprise : l'item « Vue d'ensemble » pointe désormais vers `route('dashboard')` (au lieu de `route('home')`) avec `exact: true`.
- La Carte d'accueil n'est **pas** un item de menu de module — elle est atteinte via les liens du logo CIMEO (titres passés de "Dashboard" à "Carte d'accueil", `route('home')`) et via une **icône carte** (lucide `Map`) ajoutée dans le header (top bar) → `route('home')`.

**État `carteActive`** (2026-06-03) — `AppSidebarLayout` calcule `carteActive = (url.split('?')[0] || '/') === '/'` (state initialisé à la valeur courante + resynchronisé dans le `useEffect([url, isMobile])`). Ce flag traite la carte comme un « cinquième espace » distinct des 4 modules, sans bulle dédiée dans le rail. Effets quand `carteActive` est vrai :
- **Menu fermé par défaut** : `sidebarOpen` est initialisé à `false` sur `/` (court-circuite la lecture `localStorage`), et le `useEffect` force `setSidebarOpen(false)` à chaque arrivée sur la carte (`onHome || isMobile`).
- **Aucune bulle module surlignée** : dans `AppSidebarPanel`, `isActive = activeModule === m.id && !carteActive` — sur la carte, aucune bulle n'apparaît active même si un module reste sélectionné en mémoire.
- **Icône carte du header surlignée** : le lien `route('home')` (icône `Map`) prend le style actif (`bg-primary text-primary-foreground shadow-sm`) au lieu du style discret par défaut.
- **Titre/icône du module masqués** : le bloc `currentModuleConfig.icon` + `currentModuleLabel` du header n'est rendu que `{!carteActive && ...}`.
- `handleModuleChange` repasse `carteActive` à `false` (clic sur une bulle module = on quitte l'espace carte) et rouvre le menu.

---

## Ajouter une page dans la nav

```typescript
// Dans le tableau correspondant (opportunitesItems ou analyseItems ou vendeurItems) :
{
    title: 'Ma Nouvelle Page',
    url: route('ma-route.nommee'),   // ← utiliser Ziggy route(), pas de string hardcodée
    icon: MonIcone,                  // ← icône lucide-react
    exact: true,                     // ← optionnel : correspondance exacte d'URL (pas de startsWith)
    separator: true,                 // ← optionnel : affiche un <hr> AVANT cet item (séparateur visuel)
}
```

**`separator?: boolean`** — quand `true`, un `<div className="my-1.5 border-t border-border/60" />` est rendu juste avant l'item dans la liste nav. Utile pour regrouper visuellement des sections dans un même module (ex : séparer "données" et "veille" dans le Module Vendeur). Ne crée pas de groupe cliquable — juste un trait horizontal.

⚠️ Ajouter la route nommée dans `routes/` PHP **avant** de l'utiliser ici.

---

## Ajouter un nouveau module (Phase 3+)

1. Créer le tableau d'items : `const monModuleItems: MenuItem[] = [...]`
2. Ajouter une entrée dans `MODULES` avec `id`, `label`, `icon`, `groupLabel`, `items`
3. Si le module n'est pas prêt : tous les items avec `soon: true` et `url: '#'`
4. La bulle apparaît automatiquement dans le rail gauche

---

## Détection du module actif

Automatique par correspondance d'URL au chargement :
```typescript
// isItemActive() utilise pathname matching
// item.exact=true → égalité stricte
// item.exact=false (défaut) → startsWith (pour les sous-pages)
// '/' → toujours exact
```

Le module actif est stocké dans `localStorage('activeModule')` et restauré au rechargement.

---

> Historique des modifications : voir `git log`.
