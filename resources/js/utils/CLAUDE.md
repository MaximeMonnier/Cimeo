# CLAUDE.md — `js/utils/` : Utilitaires Frontend

> Un seul fichier : `nafUtils.ts` — miroir frontend de `config/naf.php` + `NafService.php`.

## `nafUtils.ts` — Fonctions exportées

```typescript
nafNormalize(code)            // "47.11Z" → "4711Z" (supprime le point)
nafDivision(code)             // "47.11Z" → "47"
nafLabel(code, apeLabel?)     // Label lisible — priorité : apeLabel BDD > mapping statique > fallback
nafShortLabel(code, maxLen?)  // Version tronquée (défaut 25 chars)
familleLabel(slug)            // "commerce_distribution" → "Commerce & Distribution"
familleColor(slug)            // "commerce_distribution" → "#a855f7" (hex CSS)

// Constantes exportées
NAF_DIVISIONS   // Record<string, string> — 88 divisions NAF rev.2 INSEE
FAMILLE_LABELS  // Record<slug, libellé> — 19 familles
FAMILLE_COLORS  // Record<slug, hex>      — 19 familles
```

---

## ⚠️ Synchronisation manuelle requise avec le backend

Ce fichier doit rester identique à `config/naf.php` + `NafService.php` pour les familles et couleurs.

**Quand modifier `config/naf.php` ou `NafService.php` :**
1. Ouvrir `nafUtils.ts` en parallèle
3. Mettre à jour `FAMILLE_LABELS` **et** `FAMILLE_COLORS` (mêmes clés slug)

Les deux sources de vérité ne sont pas synchronisées automatiquement.

---

## Deux formats de codes NAF à connaître

| Source | Format | Exemple |
|--------|--------|---------|
| `companies.naf_code` (SIRENE) | Avec point | `"47.11Z"` |
| `bodacc_scan.code_naf` | Sans point | `"4711Z"` |

`nafNormalize()` gère les deux — toujours passer par cette fonction avant comparaison.

---

## Ce que Claude NE doit PAS faire ici

- Hardcoder des codes NAF, des libellés ou des couleurs de famille dans les composants
- **Comparer ou stocker un libellé de famille** — le backend n'envoie que des slugs, le libellé se
  résout au dernier moment avec `familleLabel()`
- Réintroduire un classement NAF côté front : `nafFamille()`/`FAMILLE_RULES` ont été **supprimés**
  (jamais importés). La famille vient toujours du backend
- Modifier les familles NAF ici sans mettre à jour `config/naf.php` (et inversement)
- Créer d'autres fichiers utils ici — si besoin d'une nouvelle utilitaire, évaluer si `lib/utils.ts` convient
