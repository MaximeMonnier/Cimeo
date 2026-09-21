# CLAUDE.md — `js/utils/` : Utilitaires Frontend

> `nafUtils.ts` (fonctions) + `nafData.ts` (données partagées avec le backend).

## Fonctions exportées (`nafUtils.ts`)

```typescript
nafNormalize(code)            // "47.11Z" → "4711Z" (supprime le point)
nafDivision(code)             // "47.11Z" → "47"
nafLabel(code, apeLabel?)     // Label lisible — priorité : apeLabel BDD > mapping statique > fallback
nafShortLabel(code, maxLen?)  // Version tronquée (défaut 25 chars)
familleLabel(slug)            // "commerce_distribution" → "Commerce & Distribution"
                              // ⚠️ retombe sur les familles ÉTEINTES avant de rendre le slug nu :
                              //    "tech_numerique" → "Tech & Numérique" (miroir de NafService)
familleAxisTick(slug)         // libellé tronqué à 22 car. pour un axe de graphique
familleColor(slug)            // "commerce_distribution" → "#a855f7" (hex CSS)

// Constantes exportées
NAF_DIVISIONS   // Record<string, string> — 88 divisions NAF rev.2 INSEE
FAMILLE_LABELS  // Record<slug, libellé> — 25 familles ┐ réexportés depuis nafData.ts,
FAMILLE_COLORS  // Record<slug, hex>      — 25 familles ┤ qui lit resources/naf/familles.json
FAMILLES        // FamilleNaf[] — ordre d'affichage     ┘ (fichier PARTAGÉ avec config/naf.php)
```

---

## ✅ La synchronisation manuelle est éteinte

Les 25 familles vivent dans **`resources/naf/familles.json`**, lu par `config/naf.php` **et** par
`nafData.ts`. Il n'y a plus deux listes à tenir alignées : la dérive est structurellement impossible.

Pour ajouter ou modifier une famille : éditer **le JSON seul**, puis `php artisan config:clear`
(`config:cache` sérialise le résultat, pas le fichier).

⚠️ **Un slug ne se renomme jamais** — il est stocké en base et voyage dans les URLs. Pour changer un
nom affiché : éditer `label` et pousser l'ancien dans `legacy_labels`, que `resolveFamille()`
continuera d'accepter.

⚠️ Les **88 divisions** restent déclarées dans `nafUtils.ts` : elles ne servent qu'à l'affichage
front et aucune valeur métier n'en dépend. Les mettre dans le fichier partagé alourdirait le bundle
sans rien garantir de plus.

---

## ⚠️ Le piège du slug affiché brut — invisible autrement qu'à l'écran

La règle « le libellé se résout au dernier moment » existait déjà, et elle a pourtant été violée à
**8 endroits** avant d'être vue (août 2026) : l'utilisateur lisait `industrie_fabrication` et
`finance_assurance` sur les graphiques du Module Cessions et le tableau de la carte d'accueil.

**Rien ne pouvait le détecter en dehors d'un navigateur** : le type est `string`, donc `tsc` passe ;
le serveur répond juste ; la donnée en base est correcte. C'est le seul défaut de cette famille qui
ne se prouve ni par un typecheck, ni par un test, ni par une requête.

Les quatre formes qu'il prend — les chercher en priorité :

| Forme | Exemple réel |
|---|---|
| Rendu direct dans du JSX | `{row.famille}` dans une cellule de tableau |
| Axe de graphique | `<YAxis dataKey="famille">` sans `tickFormatter` — `dataKey` porte le slug, c'est son rôle |
| Info-bulle recharts | `{label}`, qui vaut la valeur de catégorie, donc le slug |
| Libellé passé à un composant | `label: item.famille` au lieu de `label: familleLabel(item.famille)` |

⚠️ Un import de `familleLabel` **présent mais jamais appelé** est le signe d'une correction commencée
puis abandonnée — c'était le cas de `DepartementMapCessions`. Le fichier peut aussi l'appeler
correctement **ailleurs** dans la page : `ModuleEntreprisesActives/Index.tsx` l'utilisait pour son
dropdown et rendait le slug brut dans la colonne du tableau, trois lignes plus bas.

⚠️ **Un axe passe par `familleAxisTick`, jamais par une closure de troncature maison** — la règle
existait en 3 exemplaires avant d'être extraite.

⚠️⚠️ **`familleAxisTick` ne prend QU'UN paramètre, et ce n'est pas un oubli.** Recharts appelle
`tickFormatter(value, index)` : une signature `(slug, max = 22)` reçoit l'**index du tick** dans
`max`, et l'axe rend « … », « M… », « Autres / Non class… ». Écrit, mesuré, retiré. `tsc` ne peut pas
l'attraper — `(string, number?) => string` reste assignable à `(any, number) => string`. Pour
tronquer autrement, **envelopper à l'appel** : `tickFormatter={(v) => familleAxisTick(v).slice(0, N)}`.
Même piège pour tout formateur recharts (`labelFormatter`, `formatter`) à paramètre optionnel.

---

## Deux formats de codes NAF à connaître

| Source | Format | Exemple |
|--------|--------|---------|
| `companies.naf_code` (SIRENE) | Avec point | `"47.11Z"` |
| `bodacc_scan.code_naf` | Avec point (depuis août 2026) | `"47.11Z"` |

⚠️ Le format est désormais **canonique pointé partout en base**. `nafNormalize()` reste utile pour
comparer une saisie utilisateur, mais les deux formats ne coexistent plus dans les données.

---

## Ce que Claude NE doit PAS faire ici

- Hardcoder des codes NAF, des libellés ou des couleurs de famille dans les composants
- **Comparer ou stocker un libellé de famille** — le backend n'envoie que des slugs, le libellé se
  résout au dernier moment avec `familleLabel()`
- **Afficher `row.famille` / `row.sector` sans passer par `familleLabel()`** — voir le piège ci-dessous
- Réintroduire un classement NAF côté front : `nafFamille()`/`FAMILLE_RULES` ont été **supprimés**
  (jamais importés). La famille vient toujours du backend
- Recopier les familles dans un fichier TS — elles viennent du JSON partagé
- Créer d'autres fichiers utils ici — si besoin d'une nouvelle utilitaire, évaluer si `lib/utils.ts` convient

> Dernière mise à jour : 2026-08-18
