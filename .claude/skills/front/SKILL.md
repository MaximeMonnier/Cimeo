---
name: front
description: >
  Règles et pré-vol pour tout code frontend de Cimeo (React 19 + TypeScript + Inertia + Tailwind v4
  + Shadcn/UI). À utiliser dès qu'on touche à `resources/js/**` : créer/modifier une page, un
  composant, un tableau, un filtre, un graphique, une carte, un état de chargement, un badge, un
  formatage d'affichage, ou refactorer du front. Impose : (1) audit anti-doublon des composants /
  hooks / utils existants AVANT d'écrire, (2) factorisation quand le même bloc se répète, (3) une
  seule bibliothèque de composants — Shadcn/UI (Radix), jamais Headless UI, (4) les bonnes pratiques
  front du projet (types partagés, props Inertia, dérivé plutôt qu'effet, tokens sémantiques, a11y).
allowed-tools: Read, Grep, Glob, Edit, Write, Bash
---

# Front — Cimeo

Objectif : **une seule façon de faire chaque chose côté front.** On réutilise, on factorise,
on ne réécrit pas. Complète `nouvelle-feature` (qui couvre front + back) en allant plus loin
sur le front seul ; s'applique aussi aux modifs qui ne sont pas des « features ».

Lire avant d'écrire : `resources/CLAUDE.md` (§5 composants, §8 styling, §9 patterns de données,
§12 erreurs communes), `PATTERNS.md §5` (props Inertia), le CLAUDE.md du module concerné.

> RÈGLE D'OR : **aucun nouveau composant, hook, type, formateur ou table de couleurs tant que
> la Phase 1 n'a pas prouvé qu'aucun équivalent n'existe.**

---

## 0. Stack UI canonique — non négociable

| Rôle | Lib imposée | Note |
|------|-------------|------|
| Composants UI de base | **Shadcn/UI** (`components/ui/**`) = Radix + `class-variance-authority` + `cn()` | Seule bibliothèque de composants du projet |
| Icônes | **lucide-react** (`h-4 w-4` inline, `h-5 w-5` en card) | Aucune autre source d'icônes, pas de SVG inline maison |
| Graphiques | **recharts** | |
| Cartes | **react-leaflet** (+ `react-leaflet-cluster`) | Attendre l'hydratation (`mounted`) |
| Select multi / recherche | **react-select** (`Select`, `CreatableSelect`) | Le `ui/select` Radix ne fait pas le multi cherchable |
| Slider de plage | **rc-slider** | |
| Classes | `cn()` de `@/lib/utils` (clsx + tailwind-merge) | Jamais de concaténation de classes à la main |

### ⛔ `@headlessui/react` — ne jamais l'utiliser

`@headlessui/react` est bien dans `package.json` mais **0 import dans tout `resources/`**
(vérifié le 14/08/2026). C'est un reliquat du starter kit Laravel, pas un choix d'architecture :
le projet est sur **Radix/Shadcn**. Mélanger les deux donnerait deux systèmes de focus, de portails
et de styles pour les mêmes composants. Même statut pour `input-otp` (0 usage).

Si un besoin semble exiger une nouvelle lib UI : **s'arrêter et proposer un ADR** dans
`DECISIONS.md` avant d'installer quoi que ce soit.

### Primitives Radix déjà installées mais sans wrapper `ui/`

`avatar`, `dropdown-menu`, `label`, `navigation-menu`, `switch`, `toggle`, `toggle-group`,
`collapsible` sont dans les dépendances **sans composant `ui/` correspondant** (0 usage).
Besoin d'un menu déroulant / d'un switch ? → créer le wrapper Shadcn dans `components/ui/`
(même style que `ui/select.tsx` : `data-slot`, `cn()`, variantes CVA), **pas** un composant maison
dans une page, **pas** une nouvelle dépendance.

---

## 1. Audit anti-doublon (NE RIEN ÉCRIRE ENCORE)

Pour chaque brique d'UI à produire, chercher l'existant avec Grep/Glob — pas de mémoire.

| Brique | Où chercher | Règle |
|--------|-------------|-------|
| Bouton / carte / badge / input / table / tooltip / skeleton / pagination | `components/ui/**` | Utiliser tel quel. Ne jamais réécrire un `<button className="...">` stylé à la main |
| Bloc transverse (stat, statut, recherche, spinner, tri, ville, logo, thème) | `components/common/**` | `StatsCard`, `StatusBadge`, `SearchBar`, `LoadingSpinner`, `SortIcon`, `CitySearchBox`, `CimeoLogo`, `ThemeSelector` |
| Pagination de liste | `components/entreprises/CompanyPagination` | Déjà utilisée par 6+ pages, gère numéros/ellipses/`summary`/`disabled` |
| Bloc métier (score, valorisation, dirigeants, timeline, annonces…) | `components/company/**`, `components/entreprise-details/**`, `components/module-*/**` | Étendre par props plutôt que dupliquer |
| Hook | `hooks/**` : `useDebounce`, `usePaginatedFetch`, `useIsMobile`, `useTheme`, `useCsrfToken` | Pas de debounce/fetch paginé/CSRF maison |
| Type / interface | `types/index.ts` (**source de vérité**) | Importer depuis `@/types`. Un type local n'est acceptable que s'il n'est utilisé que dans ce fichier ET n'est pas une entité métier |
| Formatage (€, date, libellé de niveau, texte INSEE, localisation, âge) | `lib/utils.ts` : `formatEuro`, `formatDateShort`, `getLevelLabel`/`LEVEL_LABELS`, `getLevelBadgeClass`/`LEVEL_COLORS`, `cleanText`, `rowLocation`/`rowCity`/`isDeptLevelLocation`, `deptFromPostalCode`, `getAgeZone` | Ne jamais réécrire un `toLocaleString('fr-FR')` d'euros ni une table de libellés/couleurs en local |
| NAF / familles | `utils/nafUtils.ts` (miroir de `config/naf.php`) | Ne jamais re-hardcoder une liste de familles ou de divisions |
| Coordonnées département | `lib/departmentCoordinates.ts` | |
| Layout | `layouts/app-sidebar-layout.tsx` | Toute page passe par lui |

Commandes types :

```bash
# Le composant existe-t-il déjà (sous un autre nom) ?
grep -ril "pagination\|spinner\|badge" resources/js/components/
# Ce formatage est-il déjà factorisé ?
grep -n "export function\|export const" resources/js/lib/utils.ts resources/js/utils/nafUtils.ts
# Ce type est-il déjà partagé ?
grep -n "^export interface \|^export type " resources/js/types/index.ts
# Ce bloc JSX est-il déjà écrit ailleurs ? (chercher une classe ou un libellé caractéristique)
grep -rn "Aucune entreprise trouvée" resources/js/pages/
```

---

## 2. Quand factoriser — règle de décision

**Seuil : le même bloc apparaît une 3ᵉ fois → on extrait.** (2ᵉ fois si le bloc porte une règle
métier : seuils, couleurs de statut, libellés, calcul d'affichage → extraire **tout de suite**,
une règle dupliquée finit toujours par diverger.)

Où poser l'extraction :

| Nature | Destination |
|--------|-------------|
| Primitive générique sans métier (menu, switch, dialog…) | `components/ui/` — style Shadcn |
| Bloc réutilisable multi-domaines (état vide, en-tête triable, tuile de stat…) | `components/common/` |
| Bloc propre à un domaine | `components/{domaine}/` (`carte/`, `module-vendeur/`, `entreprise-details/`…) |
| Fonction pure d'affichage / de règle | `lib/utils.ts` (avec un commentaire d'intention, cf. `getAgeZone`) |
| Logique d'état réutilisée | `hooks/` |

Comment extraire proprement :
- Props **explicitement typées**, pas de `any`, pas de props booléennes en cascade —
  si un composant a 4 `showX`, préférer une prop de configuration (cf. `dirigeantCol(showZone)`
  dans `Carte.tsx` : décision **ligne par ligne** via callback, pas un booléen global).
- Variantes visuelles → **CVA** (`class-variance-authority`), comme `ui/badge.tsx` / `ui/button.tsx`.
- Toujours accepter `className` et le fusionner avec `cn()` en dernier.
- Après extraction : **supprimer les copies** et vérifier qu'aucun code mort ne reste
  (`grep -rn "AncienNom" resources/js/`).

⚠️ Ne pas sur-factoriser : deux blocs visuellement proches mais aux règles métier différentes
(ex. âge d'un vendeur coloré vs âge d'un repreneur neutre) restent séparés, ou se paramètrent —
ils ne fusionnent pas « parce que ça se ressemble ».

---

## 3. Bonnes pratiques front — à appliquer sur tout code écrit

### 3.1 Données
- **Props Inertia** au chargement (ADR-001). Changement de filtre/page → `router.visit()` avec
  `only: ['prop']`, `preserveState: true`, `preserveScroll: true`. `fetch()` interdit hors
  exceptions listées dans `PATTERNS.md §5` (viewport de carte, polling, enrichissement à la demande).
- Données lourdes/optionnelles → `Inertia::optional()` côté controller + partial reload côté page.
- Toute valeur venant du serveur est **potentiellement absente** : `?.`, `?? null`, et l'UI affiche
  « — » (jamais `0`, `null`, `undefined`, ni `[ND]` — passer par `cleanText`).

### 3.2 État & rendu React
- **Dérivé > effet.** Ne pas synchroniser un state avec un `useEffect` : calculer la valeur pendant
  le rendu (`useMemo`) ou ajuster l'état pendant le rendu. Piège déjà rencontré et documenté :
  un `setTablePage(1)` dans un `useEffect` s'exécute **après** l'effet de chargement → **deux
  requêtes** par changement de filtre (`Carte.tsx`, corrigé le 14/08/2026).
- `useEffect` uniquement pour une vraie synchronisation externe (abonnement, carte Leaflet, timer),
  toujours avec nettoyage.
- Pas de valeur non déterministe **pendant le rendu** (`Date.now()`, `Math.random()`) — le calculer
  dans un handler/effet ou le recevoir en prop (une erreur ESLint préexistante sur `Carte.tsx` vient
  exactement de là : ne pas en ajouter).
- `key` stable et unique (identifiant métier, jamais l'index si la liste bouge).
- Listes longues : mémoïser les colonnes/handlers (`useMemo`/`useCallback`) plutôt que les
  reconstruire à chaque frappe ; le debounce de recherche passe par `useDebounce(query, 300)`.

### 3.3 Typage
- `tsconfig.json` est en **`strict: true` + `noImplicitAny: true`** (vérifié le 14/08/2026 — la
  mention « strict non vérifié » de `CLAUDE.md §9` est obsolète). Donc : zéro `any`, zéro
  `as` de confort, pas de `@ts-ignore`. Un `unknown` bien réduit vaut mieux qu'un `any`.
- Entités métier partagées → `types/index.ts`, importées via `@/types`.
- Props d'une page : `interface Props { … }` + `export default function Page({ … }: Props)`.

### 3.4 Styling
- **Tokens sémantiques d'abord** : `bg-background`, `text-foreground`, `text-muted-foreground`,
  `bg-card`, `border-border`, `bg-muted`, `text-destructive` (définis en OKLch dans
  `resources/css/app.css`, déclinés en dark). Les couleurs brutes (`bg-blue-50`, `text-green-800`)
  ne servent qu'à **encoder une sémantique métier** (niveau de score, `health_status`, source
  d'annonce) — et dans ce cas elles passent par un helper partagé (`getLevelBadgeClass`,
  `getAgeZone`), jamais en dur dans une page.
- **Dark mode** : toute couleur brute posée en dur doit avoir sa variante `dark:` — seules
  5 pages sur 32 en ont aujourd'hui, ne pas aggraver. Vérifier le rendu dans les deux thèmes.
- Espacements/tailles : rester sur l'échelle Tailwind, pas de valeurs arbitraires (`p-[13px]`)
  sans raison.
- `cn()` systématique dès qu'il y a du conditionnel ou une prop `className`.

### 3.5 Tableaux (le cas le plus dupliqué du projet)
- Utiliser `components/ui/table.tsx` (`Table`, `TableHeader`, `TableRow`, `TableHead`, `TableCell`).
  Aujourd'hui **12 fichiers écrivent du `<table>` brut** avec ~12 variantes de classes de `<th>`
  pour le même rendu → toute nouvelle table part de `ui/table`, et une table brute touchée pour
  autre chose est migrée si le diff reste raisonnable.
- Colonne triable → `components/common/SortIcon` + `aria-sort` sur le `<th>` + bouton cliquable
  (pas un `<th onClick>` seul, non focusable au clavier).
- Tri : les valeurs manquantes vont **en fin dans les deux sens** (convention serveur, cf.
  `PATTERNS.md §6 Technique 6`) — l'UI ne re-trie pas côté client ce que le serveur a trié.
- Alignement : texte à gauche, **nombres/montants à droite**, cohérent d'une table à l'autre.
- Tableau large → `overflow-x-auto` sur le conteneur, jamais de scroll horizontal du body.

### 3.6 États de page — les 4 obligatoires
Toute vue qui charge des données prévoit : **chargement**, **vide**, **erreur**, **nominal**.
- Chargement : `components/ui/skeleton` (liste/table) ou `common/LoadingSpinner` (action ponctuelle).
  ⚠️ `LoadingSpinner` existe mais **n'est importé nulle part** : 15 fichiers réinventent
  `<Loader2 className="animate-spin" />`. Utiliser le composant, ou le faire évoluer s'il ne suffit pas.
- Vide : message explicite qui dit **pourquoi** c'est vide (filtre trop restrictif vs aucune donnée)
  — ~50 états vides sont aujourd'hui écrits à la main, préférer un bloc partagé si tu en ajoutes.
- Erreur : message lisible + action de reprise. `ErrorBoundary` existe pour les crashs de rendu.
- Ne jamais laisser un écran blanc pendant un partial reload : désactiver les contrôles
  (prop `disabled`) plutôt que de démonter la vue.

### 3.7 Accessibilité (minimum exigé)
- Tout élément cliquable est un `<button type="button">` ou un `<a>` — jamais un `<div onClick>`.
- `type="button"` explicite sur tout bouton hors soumission (piège déjà corrigé sur `CitySearchBox`).
- `aria-label` sur les boutons icône-seule ; `aria-sort` sur les en-têtes triés ;
  `aria-hidden` sur les icônes décoratives.
- Focus visible conservé (ne pas supprimer les `focus-visible:` des composants `ui/`).
- Contraste : ne pas poser `text-{color}-400` sur fond clair pour du texte utile.

### 3.8 Performance perçue
- Pas de calcul lourd dans le rendu : agrégations et tris se font **côté serveur** (repository),
  pas sur un tableau de 150 000 lignes en JS.
- Ne charger une prop coûteuse que lorsqu'elle est visible (`Inertia::optional()` + partial reload).
- Composants de carte/graphique : import direct (déjà en chunk Vite), mais rendu conditionnel
  au montage client.

---

## 4. Vérification obligatoire avant de rendre la main

```bash
docker compose exec -T node sh -lc 'npm run types'        # tsc --noEmit — zéro erreur
docker compose exec -T node sh -lc 'npx eslint <fichiers>' # zéro NOUVELLE erreur
docker compose exec -T node sh -lc 'npx prettier --check <fichiers>'
docker compose exec -T node sh -lc 'npm run build'         # si le diff touche un import/chunk lourd
```

- Signaler explicitement les erreurs **préexistantes** (ex. `Date.now` dans `Carte.tsx`) pour ne pas
  les confondre avec des régressions ; ne pas les corriger en douce dans un diff non lié.
- Vérifier le rendu **clair ET sombre**, et au moins une largeur mobile si la vue est dense.

---

## 5. Clôture
- Supprimer les doublons rendus inutiles par la factorisation (composant, type, helper, import).
- Nouveau composant/hook/util partagé → l'ajouter à `resources/CLAUDE.md` (§5/§6/§1) ;
  nouveau type → `resources/js/types/CLAUDE.md`.
- Nouveau pattern front durable → `PATTERNS.md` ; choix structurant (nouvelle lib, exception
  à ADR-001) → `DECISIONS.md`.
- Enchaîner `update-claude-docs` si le diff touche plusieurs zones documentées.

---

## Dettes front connues (mesurées le 14/08/2026) — ne pas aggraver, réduire à l'occasion

| Dette | Mesure | Direction |
|-------|--------|-----------|
| Tables brutes | `ui/table` utilisé par **2** fichiers, `<table>` à la main dans **12** | Nouvelle table → `ui/table` ; migrer à l'occasion |
| Spinner | `LoadingSpinner` importé **0 fois**, `animate-spin` inline dans **15** fichiers | Utiliser le composant |
| Formatage | **111** `toLocaleString` inline alors que `formatEuro`/`formatDateShort` existent | Passer par `lib/utils` |
| Dark mode | **5 pages sur 32** ont des variantes `dark:` | Tokens sémantiques + `dark:` sur toute couleur brute |
| Filtres | **3 idiomes** pour le même contrôle : `react-select`, `<select>` natif (**11** fichiers), `ui/select` Shadcn (**1**) | Avant d'écrire un filtre, chercher un composant commun dans `components/common/` (un `FilterSelect` y est en cours de convergence) — ne pas ajouter un 4ᵉ idiome ni recopier un objet de styles react-select |
| Deps mortes | `@headlessui/react`, `input-otp` : 0 usage ; 8 primitives Radix sans wrapper | Ne pas les utiliser ; proposer la désinstallation des deux premières |

## Garde-fous
- **Aucun fichier créé sans avoir prouvé (Phase 1) qu'aucun équivalent n'existe.**
- **Aucune nouvelle dépendance UI** sans ADR validé par l'utilisateur.
- En cas de doute entre étendre et créer : proposer les deux, recommander l'extension.
- Si `resources/CLAUDE.md` diverge du code réel, le signaler au lieu de suivre la doc.
