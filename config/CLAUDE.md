# CLAUDE.md — `config/` : Fichiers de Configuration

> 6 fichiers standards Laravel (ne pas modifier sans raison), 3 fichiers custom, 2 alertes importantes.

---

## Fichiers custom — lire avant de toucher au NAF ou aux APIs

### `formes_juridiques.php` — Catégories juridiques INSEE (nomenclature niveau III)

**254 codes**, dont 84 pour les sociétés commerciales (5xxx). Deux clés :

| Clé | Usage |
|-----|-------|
| `libelles` | Libellé officiel INSEE par code (`'5499' => 'Autre société à responsabilité limitée'`) |
| `courts` | Abréviation d'affichage pour les 15 formes courantes (`'5499' => 'SARL'`, `'5710' => 'SAS'`) |

⚠️ **Ce fichier a été GÉNÉRÉ depuis la source INSEE** (`https://xml.insee.fr/schema/cj-enum.html`),
pas saisi à la main. Pour le régénérer sur un nouveau millésime, ré-extraire depuis cette
source plutôt que de compléter à la main : les libellés officiels sont longs et facilement
approximés de mémoire.

⚠️ Deux codes présents dans le stock SIRENE d'août 2026 sont **absents du XSD INSEE**
(nomenclature plus ancienne) : `5470` et `5770`, soit 20 009 lignes (0,46 % du périmètre).
Ils retombent volontairement sur le fallback plutôt que sur un libellé inventé.

Remplace le mapping partiel `ComparaisonController::FORME_MAP` (4 codes codés en dur dans
un Controller — écart à `PATTERNS.md` §2). Consommé par `sirene:import-unites-legales`,
qui fige le libellé dans `sirene_entreprises.forme_juridique` à l'import.

### `naf.php` — Source de vérité NAF (backend)

4 clés dans ce fichier :

| Clé | Usage | Consommé par |
|-----|-------|-------------|
| `divisions` | Libellés des 88 divisions (2 chiffres) | `NafService::divisionLabel()` |
| `familles` | 25 regroupements M&A **indexés par slug** — `label`, `color`, `naf_filter`, `prefixes` | `NafService::familleSlug()` / `familleLabel()` / `familleColor()` |
| `scores` | Attractivité M&A **par préfixe** (0-30) | `SectorCriterion::evaluate()` (30 pts du scoring) |
| `valorisation` | 3 barèmes sectoriels **par division** — `prix_par_employe`, `multiple_ca`, `qualite_actifs` | `NafService::prixParEmploye()` / `multipleCa()` / `qualiteActifs()`, lus par les 3 stratégies de valorisation |

⚠️ **`valorisation` est indexé par DIVISION, pas par préfixe** — contrairement à `scores`. Ces
barèmes n'ont jamais été calibrés plus finement ; les affiner est une décision métier, pas un
refactor. Ils vivaient en constantes de classe dans les 3 stratégies, hors de toute source NAF
commune, avec une extraction de division **non normalisée**. Filet : `ValuationGoldenTest`.

⚠️ `couleurs` et `famille_naf_filter` **n'existent plus** : c'étaient trois tables parallèles indexées par libellé, que rien n'obligeait à rester alignées. Elles ont fusionné dans `familles`.

⚠️ **La clé est un SLUG, jamais un libellé.** Le slug est ce qui circule en base (`vendeur_potentiels.famille`, `sirene_entreprises.famille`), en SQL, dans les URLs et dans les recherches enregistrées. Le libellé n'est qu'un affichage : `NafService::familleLabel()` côté PHP, `familleLabel()` côté TS. Renommer un libellé ne casse plus rien ; **renommer un slug casse tout** — pour changer un nom, éditer `label` et pousser l'ancien dans `legacy_labels`, que `resolveFamille()` continuera d'accepter.

### Millésime de nomenclature — préparation NAF 2025

Les **préfixes sont indexés par millésime** (`prefixes: {"2008": [...]}`), pas les familles : la
NAF 2025 **renumérote les codes**, elle ne change pas notre découpage métier. Ajouter le millésime
2025 se fera donc en ajoutant une clé au JSON, sans toucher au service ni au front.

| Élément | État |
|---|---|
| `millesime_defaut` | `'2008'` — seul millésime déclaré |
| `NafService::familleSlug($code, $millesime)` | paramètre explicite, défaut = `millesimeDefaut()` |
| `sirene_entreprises.code_naf_25` | **déjà peuplée** (3,4 M valeurs, 100 % pointées), jamais utilisée pour classer |

⚠️ **Un millésime inconnu ne classe RIEN** (tout au catch-all) — volontaire : « tout non classé »
se voit immédiatement, là où un repli silencieux sur 2008 ferait passer une faute de frappe pour un
classement correct.

⚠️ **Dette assumée** : basculer la base au millésime 2025 demandera une commande
`sirene:recompute-familles` (relire `code_naf_25` et **reclasser**). Elle n'existe pas — la
migration de phase 4 ne faisait que *traduire* 19 libellés en slugs, ce qui est un autre problème.
Le point d'entrée est `ImportSireneUnitesLegalesCommand`, qui classe déjà sur `code_naf`.

⚠️ **Le score suit la MÊME règle que les familles** (préfixe le plus long). Il était indexé par
division, ce qui ne pouvait pas suivre un classement à 4 chiffres : « 58 » valait 28 parce que
calibré sur l'édition de LOGICIELS, ce qui notait la presse au même niveau ; une pharmacie héritait
du 18 du commerce de détail. Mapping **creux** : 21 préfixes explicites, tout le reste à 15.

⚠️ **`expands_from` et `familles_historiques`** portent la mémoire des éclatements. Une LIGNE
stockée est ambiguë après un split et doit être recalculée (`naf:recompute-familles`) ; un FILTRE
sur un slug DISPARU, lui, est traduisible — il porte plusieurs familles.

⚠️ **Un slug qui SURVIT ne s'étend PAS** (ADR-008). `commerce_distribution` a perdu la division 45,
`restauration` ne garde que traiteurs et collective : les étendre vers `{lui-même, ses filles}`
servait la famille mère à qui cochait la fille — 8 585 vendeurs affichés pour 548, colonne Secteur
portant « Restauration rapide » sous un filtre qui ne la nommait pas. Un signet antérieur au split
est traduit une fois pour toutes par `saved-searches:expand-familles`, pas réinterprété à chaque
lecture : `expandFamille()` porte la règle des filtres, `descendantsDe()` la filiation complète.

⚠️ **Ne déclarer que le parent DIRECT dans `expands_from`.** L'index de filiation ferme sur
lui-même : `restauration_chr` → `restauration` → `restauration_rapide` remonte jusqu'aux feuilles en
une passe — y compris à travers un maillon vivant, qui n'est pas lui-même un point d'entrée. Lister les grands-parents à la main marcherait aussi — jusqu'au premier oubli,
qui ne lèverait rien et rétrécirait un filtre déjà en circulation.

⚠️ **Le découpage suit la DISTRIBUTION, pas la nomenclature.** Une famille qui dépasse ~15-20 % d'un
périmètre cesse de discriminer — filtrer dessus ne réduit plus rien. « Restauration » pesait **26 %
des cessions** et recouvrait trois métiers M&A aux acquéreurs, multiples et due diligence distincts :
d'où son éclatement en quatre. Remesurer la distribution après tout éclatement est le seul critère
qui tranche ; la division INSEE n'en est pas un.

⚠️ **`hue_group` marque une FILIATION, pas une garantie de teinte.** Les filles d'un split partagent
la couleur du parent **quand la lisibilité le permet** (`chr`, `tech`, `commerce`) ; ailleurs c'est
une étiquette sémantique sans réalité chromatique — `services` réunit un rose, un turquoise et un
fuchsia. La **séparation l'emporte sur la parenté** : « Restauration collective & traiteur » a quitté
l'ambre du groupe `chr` (5 chauds voisins devenaient indistinguables).

⚠️ **Les couleurs se choisissent PAR CALCUL, jamais à l'œil** — six contrôles (bande de clarté,
plancher de chroma, séparation daltonisme, seuil de vision normale, contraste). Août 2026 : 5 des 25
échouaient. `#fbbf24`/`#fcd34d`/`#eab308` étaient hors bande (illisibles sur fond clair), `#78716c`
passait pour du **gris** — le rôle d'« Autres » —, et `#8b5cf6` était à ΔE 5,1 de deux violets
voisins. Corrigées ; les 25 tiennent désormais la bande.

⚠️ **AUCUNE palette de 25 ne peut séparer toutes les paires** — vérifié, pas supposé : même une
palette de référence à 8 teintes n'y parvient pas. C'est la raison structurelle pour laquelle il ne
faut **jamais afficher les 25 séries sur un support dense** (courbe, camembert, cercles) : top 6-8
par volume, le reste agrégé en « Autres ». Chercher une 26ᵉ couleur distinguable est une impasse.

ℹ️ Seul `autres_non_classe` (`#94a3b8`) est volontairement gris : c'est le seul emploi légitime du
gris, et c'est pourquoi aucune vraie famille ne doit s'en approcher.

⚠️ **Un préfixe n'appartient qu'à UNE famille** — c'est le seul invariant du classement depuis que le *préfixe le plus long* l'emporte (`4773` bat `47` sans dépendre de sa position). L'ordre du tableau n'a plus d'effet, et `NafServiceTest` le prouve en l'inversant. Déclarer un préfixe déjà pris fait échouer les tests.

✅ **Plus de synchronisation manuelle** : les familles viennent de `resources/naf/familles.json`, lu aussi par `resources/js/utils/nafData.ts`. Éditer **le JSON seul**, puis `php artisan config:clear`.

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
| `services.inpi.username` | `INPI_USERNAME` | Oui | Capital social, dirigeant, forme juridique, bilans PDF |
| `services.inpi.password` | `INPI_PASSWORD` | Oui | Capital social, dirigeant, forme juridique, bilans PDF |
| `services.inpi.proxy` | `INPI_PROXY` | Non | Proxy optionnel pour contourner le blocage IP INPI sur IPs datacenter (ex: `socks5://user:pass@host:port`) |
| `services.dila.client_id` | `DILA_CLIENT_ID` | Non (non utilisé en prod) | Légifrance OAuth2 |
| `services.dila.client_secret` | `DILA_CLIENT_SECRET` | Non (non utilisé en prod) | Légifrance OAuth2 |
| `services.infogreffe.api_key` | `INFOGREFFE_API_KEY` | Oui | Données judiciaires |
| `services.anthropic.key` | `ANTHROPIC_API_KEY` | Oui (Presse M&A) | Claude Haiku 4.5 — extraction entités M&A depuis articles presse. ~1.50€/mois pour 130 articles/jour |
| `services.ma_news.disable_ssl_verify` | `MA_NEWS_DISABLE_SSL_VERIFY` | Non (défaut `false`) | Désactive la vérification SSL pour les flux RSS (local uniquement — ne jamais activer en prod). Consommé dans `MaNewsWatcherService` via `config('services.ma_news.disable_ssl_verify')`. |
| `services.ntfy.url` | `NTFY_URL` | Non (défaut `https://ntfy.sh`) | URL du serveur ntfy (public ou auto-hébergé) — récap crons |
| `services.ntfy.topic` | `NTFY_TOPIC` | Non (sinon **no-op**) | Topic ntfy destinataire du récap quotidien `monitor:cron-digest`. Vide = aucune notification envoyée |

**APIs sans clé** (publiques, pas de `.env` requis) : SIRENE/INSEE utilise `INSEE_API_KEY` dans `defaultHeaders()` du connecteur directement — non référencée dans `services.php`. API BAN (géocodage) : aucune clé. Google News RSS : aucune clé (flux public).

Pour ajouter une nouvelle API : ajouter son entrée ici, puis y accéder via `config('services.xxx.key')` dans le connecteur Saloon.

⚠️ **`docker-compose.prod.yml` — déclarer chaque variable explicitement**

En prod, les containers reçoivent leurs variables via la section `environment:` de `docker-compose.prod.yml` (pas via un fichier `.env` monté). Toute variable présente dans `.env` du host mais absente de `docker-compose.prod.yml` sera `null` dans `config()` malgré `php artisan optimize`.

Checklist à chaque nouvelle clé API :
1. Ajouter dans `.env` du host (prod)
2. Ajouter dans `docker-compose.prod.yml` → `environment:` des services `app` **et** `scheduler`
3. Rebuilder : `./deploy.sh` (ou `docker compose -f docker-compose.prod.yml up -d --force-recreate app scheduler`)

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

### `database.php` — une connexion `testing` qui n'obéit PAS à `.env`

Standard Laravel, **à une exception près** : la connexion `testing`, dont la clé `database` vaut
`'laravel_testing'` en **littéral**. C'est tout l'intérêt — la variable `DB_DATABASE=laravel` du
conteneur bat `.env`, `.env.testing` et les `<env>` non forcés de `phpunit.xml`, et faisait pointer
les tests destructeurs sur la base de développement.

⚠️ **Ne jamais y remettre `env('DB_DATABASE')`** : ce serait rouvrir la porte de l'incident du
17/08/2026 (37 tables vidées). Mécanisme complet et garde-fou : [`tests/CLAUDE.md`](../tests/CLAUDE.md) §1.

---

## Fichiers standards — ne pas modifier

`app.php`, `auth.php`, `cache.php`, `filesystems.php`, `logging.php`, `mail.php`, `queue.php`, `session.php` — configurations Laravel par défaut. Les personnalisations passent par les variables `.env`.

---

## Ce que Claude NE doit PAS faire ici

- Remettre `env('DB_DATABASE')` dans la connexion `testing` de `database.php` — son nom littéral est ce qui protège la base de dev
- Déclarer dans `naf.php` un préfixe déjà revendiqué par une autre famille (l'ordre, lui, est libre)
- Modifier `naf.php` sans mettre à jour `nafUtils.ts` (et vice-versa)
- Modifier `naf_libelles.php` — données officielles INSEE, lecture seule
- Hardcoder des clés API dans les connecteurs — toujours via `config('services.xxx')`
- Décommenter des features Fortify sans vérifier les pages React et routes associées

---

> Historique des modifications : voir `git log`.
