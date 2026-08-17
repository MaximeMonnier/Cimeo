# CLAUDE.md — `js/utils/` : Utilitaires Frontend

> `nafUtils.ts` (fonctions) + `nafData.ts` (données partagées avec le backend).

## Fonctions exportées (`nafUtils.ts`)

```typescript
nafNormalize(code)            // "47.11Z" → "4711Z" (supprime le point)
nafDivision(code)             // "47.11Z" → "47"
nafLabel(code, apeLabel?)     // Label lisible — priorité : apeLabel BDD > mapping statique > fallback
nafShortLabel(code, maxLen?)  // Version tronquée (défaut 25 chars)
familleLabel(slug)            // "commerce_distribution" → "Commerce & Distribution"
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
- Réintroduire un classement NAF côté front : `nafFamille()`/`FAMILLE_RULES` ont été **supprimés**
  (jamais importés). La famille vient toujours du backend
- Recopier les familles dans un fichier TS — elles viennent du JSON partagé
- Créer d'autres fichiers utils ici — si besoin d'une nouvelle utilitaire, évaluer si `lib/utils.ts` convient
