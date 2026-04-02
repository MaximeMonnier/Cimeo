# CLAUDE.md — `config/` : Fichiers de Configuration

> 6 fichiers standards Laravel (ne pas modifier sans raison), 3 fichiers custom, 2 alertes importantes.

---

## Fichiers custom — lire avant de toucher au NAF ou aux APIs

### `naf.php` — Source de vérité NAF (backend)

4 clés dans ce fichier :

| Clé | Usage | Consommé par |
|-----|-------|-------------|
| `divisions` | Labels 88 divisions 2 chiffres | `NafService::divisionLabel()` |
| `familles` | 14 regroupements M&A → prefixes NAF | `NafService::nafFamille()`, `AnalyseSectorielleController` |
| `couleurs` | Couleurs hex par famille | `NafService::familleColor()`, graphiques frontend |
| `scores` | Attractivité M&A par division (0-30) | `SectorCriterion::evaluate()` (30 pts du scoring) |
| `famille_naf_filter` | Famille → préfixe pour lien `/opportunites` | Frontend |

⚠️ **Ordre des familles = ordre de matching** — `'Santé & Pharmacie'` doit rester avant `'Commerce non alimentaire'` car le préfixe `4773` doit matcher avant le catch-all `47`. Ne jamais réordonner sans vérifier les préfixes.

⚠️ **Synchronisation manuelle requise** avec `resources/js/utils/nafUtils.ts` (miroir frontend). Toute modification de `familles` ou `couleurs` doit être répercutée dans `nafUtils.ts`.

### `naf_libelles.php` — Libellés sous-classes NAF (~700 entrées)

```php
// Clé : code 5 chars sans point — "4711Z"
// Valeur : libellé officiel INSEE
'4711Z' => 'Hypermarchés'
```

Utilisé par `NafService::getLibelle()` en priorité sur `naf.divisions`.
**Ne jamais modifier** — source officielle INSEE (rev.2 2008). Si un libellé manque, l'ajouter en fin de section.

### `services.php` — Clés API et config des services externes

| Clé config | Variable `.env` | Obligatoire ? | Service |
|-----------|----------------|--------------|---------|
| `services.bodacc.key` | `BODACC_API_KEY` | Non (API publique) | BODACC |
| `services.bodacc.max_records_per_scan` | `BODACC_MAX_RECORDS` | Non (défaut 10 000) | Scan BODACC |
| `services.pappers.api_key` | `PAPPERS_API_KEY` | Oui (payant) | Financiers + dirigeants |
| `services.inpi.username` | `INPI_USERNAME` | Oui | Brevets, marques |
| `services.inpi.password` | `INPI_PASSWORD` | Oui | Brevets, marques |
| `services.dila.client_id` | `DILA_CLIENT_ID` | Non (non utilisé en prod) | Légifrance OAuth2 |
| `services.dila.client_secret` | `DILA_CLIENT_SECRET` | Non (non utilisé en prod) | Légifrance OAuth2 |
| `services.infogreffe.api_key` | `INFOGREFFE_API_KEY` | Oui | Données judiciaires |

**APIs sans clé** (publiques, pas de `.env` requis) : SIRENE/INSEE utilise `INSEE_API_KEY` dans `defaultHeaders()` du connecteur directement — non référencée dans `services.php`. API BAN (géocodage) : aucune clé.

Pour ajouter une nouvelle API : ajouter son entrée ici, puis y accéder via `config('services.xxx.key')` dans le connecteur Saloon.

---

## Alertes sur les fichiers packages

### ⚠️ `fortify.php` — Authentification partiellement désactivée

```php
'features' => [
    // Features::registration(),           ← inscription publique désactivée
    // Features::resetPasswords(),         ← reset mot de passe désactivé
    // Features::emailVerification(),      ← vérification email désactivée
    // Features::twoFactorAuthentication() ← 2FA désactivé
],
```

Seul le **login** est actif. Les routes d'inscription et de reset n'existent pas.
Avant de décommenter une feature, vérifier qu'il existe une page React correspondante dans `resources/js/pages/auth/` et une route dans `routes/web.php`.

### ⚠️ `inertia.php` — SSR activé mais non configuré

```php
'ssr' => [
    'enabled' => true,          // ← activé
    // 'bundle' => base_path('bootstrap/ssr/ssr.mjs'),  // ← bundle commenté
],
```

Le SSR est déclaré actif mais le bundle n'est pas compilé. En pratique, l'app fonctionne en mode SPA classique (rendu côté client uniquement). Ne pas activer le SSR sans d'abord exécuter `npm run build` avec le plugin SSR configuré dans `vite.config.ts`.

### `saloon.php` — Config minimale

Sender par défaut : `GuzzleSender` (Guzzle HTTP). Chemin des intégrations : `app/Http/Integrations/`.
Aucune modification nécessaire sauf changement d'infrastructure HTTP.

---

## Fichiers standards — ne pas modifier

`app.php`, `auth.php`, `cache.php`, `database.php`, `filesystems.php`, `logging.php`, `mail.php`, `queue.php`, `session.php` — configurations Laravel par défaut. Les personnalisations passent par les variables `.env`.

---

## Ce que Claude NE doit PAS faire ici

- Réordonner les familles dans `naf.php` sans vérifier les préfixes (ordre = priorité de matching)
- Modifier `naf.php` sans mettre à jour `nafUtils.ts` (et vice-versa)
- Modifier `naf_libelles.php` — données officielles INSEE, lecture seule
- Hardcoder des clés API dans les connecteurs — toujours via `config('services.xxx')`
- Décommenter des features Fortify sans vérifier les pages React et routes associées
