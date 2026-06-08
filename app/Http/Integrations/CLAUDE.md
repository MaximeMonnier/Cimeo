# CLAUDE.md — `app/Http/Integrations/` : Connecteurs Saloon

> Un connecteur par API externe. Chaque dossier = une source de données.
> Les Services appellent les connecteurs — jamais directement depuis les Controllers.

## Structure

```
Integrations/
├── Bodacc/          BodaccConnector, BodaccScanConnector + 2 Requests
├── Insee/           InseeConnector + GetInseeSirene
├── AnnuaireEntreprises/  AnnuaireEntreprisesConnector + Requests/GetCompanyRequest
├── Pappers/         PappersConnector + Requests/GetCompanyRequest
├── Inpi/            InpiConnector + Requests/(GetCompanyRequest, CheckBilansRequest)
├── Ban/             BanConnector + Requests/GetGeocodeRequest
├── Infogreffe/      InfogreffeConnector + Requests/GetComptesAnnuelsRequest
├── Claude/          ClaudeConnector + Requests/ExtractMaEntitiesRequest
├── Dila/            DilaConnector + Requests/(ConsultArticle, ConsultLegiPart,
│                                              SearchLegifrance, SearchJorf)
└── Ntfy/            NtfyConnector + Requests/PublishMessageRequest (notifs push — récap crons)
```

---

## Anatomie d'un connecteur Saloon

```php
// Connector : URL de base, auth, timeouts
class XxxConnector extends Connector {
    public function resolveBaseUrl(): string { return 'https://...'; }
    protected function defaultHeaders(): array { return ['Authorization' => '...']; }
    protected function defaultConfig(): array { return ['timeout' => 30, 'connect_timeout' => 10]; }
    // Note : InpiConnector utilise timeout=15 / connect_timeout=5 (API lente mais pas de longs body)
    // + 'force_ip_resolve' => 'v4' (l'API INPI bloque les connexions IPv6)
}

// Request : un fichier par endpoint
class GetXxxRequest extends Request {
    protected Method $method = Method::GET;
    public function resolveEndpoint(): string { return '/path/{id}'; }
    protected function defaultQuery(): array { return ['param' => $this->value]; }
}
```

**Règle :** `defaultConfig()` avec `timeout`/`connect_timeout` est **obligatoire** sur tout nouveau connecteur.

---

## Mécanismes d'authentification (3 patterns)

### 1. Clé API statique — INSEE, BODACC, BAN, AnnuaireEntreprises, Anthropic
```php
// Dans defaultHeaders() :
'X-INSEE-Api-Key-Integration' => env('INSEE_API_KEY')
// BODACC et AnnuaireEntreprises : pas d'auth (APIs publiques)
// Pappers : clé dans defaultQuery() : ['api_token' => config('services.pappers.api_key')]
// Anthropic (Claude) : 'x-api-key' => config('services.anthropic.key') + 'anthropic-version' => '2023-06-01'
```

⚠️ **`ClaudeConnector` — `HasJsonBody` + `implements HasBody` obligatoires** sur toute Request POST vers l'API Anthropic. Sans ces traits, Saloon ignore silencieusement `defaultBody()` et envoie un body vide → HTTP 400. Ne jamais créer une Request POST Anthropic sans :
```php
class ExtractMaEntitiesRequest extends Request implements HasBody
{
    use HasJsonBody;
    // ...
}
```

### 2. JWT login — INPI
```php
// POST /api/sso/login → token JWT, mis en cache 23h (TTL réel 24h, marge 1h)
// Sur 401 : appeler InpiConnector::invalidateToken() puis réessayer
// Quota : 10 000 appels/jour (API + IHM confondus) — surveiller en production
// defaultConfig() : timeout=15, connect_timeout=5, force_ip_resolve='v4' (IPv6 bloqué par l'API)
// Proxy optionnel : config('services.inpi.proxy') → env INPI_PROXY (ex: socks5://user:pass@host:port)
//   Utile si l'IP du serveur est bloquée par l'INPI (IPs datacenter bloquées après ~230 requêtes)
//   Sans INPI_PROXY défini : comportement inchangé (pas de proxy)
```
Lance `InpiAuthException` (dans `app/Exceptions/`) si le login échoue.

⚠️ **Structure de réponse instable** — l'API INPI a changé sa structure entre versions :
- v3 : `{ content: { personneMorale: … } }`
- v4 (actuelle) : `{ formality: { content: { … } }, nombreRepresentantsActifs: … }`

Ne jamais accéder à `content` directement depuis le payload brut. Toujours passer par `InpiEnrichmentService::extractContent()` qui détecte la version et loggue en cas de structure inconnue.

### 3. OAuth2 client_credentials — DILA/Piste (Legifrance)
```php
// POST oauth.piste.gouv.fr/api/oauth/token → access_token, mis en cache 55 min (TTL réel 1h)
// Sur 401 : appeler DilaConnector::invalidateToken() puis réessayer
// Config requise : services.dila.client_id, services.dila.client_secret
```
⚠️ **DilaConnector** lance `\RuntimeException` sur échec auth — pas de custom exception comme INPI. À uniformiser si DilaConnector est activé en production.

---

## Cache des réponses (Saloon `HasCaching`)

Certains connecteurs cachent les **réponses** (pas seulement les tokens) :

| Connecteur | Cache réponses | TTL |
|-----------|---------------|-----|
| `InseeConnector` | ✅ `HasCaching` | 24h |
| `BodaccConnector` | ✅ `HasCaching` | 24h |
| `PappersConnector` | ❌ | — (payant — ne pas cacher sans vouloir économiser) |
| `InpiConnector` | ❌ | — |
| `DilaConnector` | ❌ | — |
| `BanConnector` | ❌ | — |
| `ClaudeConnector` | ❌ | — (payant — ne pas cacher ; rate limit géré dans `MaNewsExtractor` : 500ms entre batches) |
| `NtfyConnector` | ❌ | — (notification push, pas de réponse à cacher) |

---

## Rate limits par source

| Source | Délai entre appels | Comportement sur 429 |
|--------|-------------------|----------------------|
| SIRENE (INSEE) | 500ms | Pause 60s automatique dans `InseeService` |
| BODACC | 200ms | — |
| Annuaire Entreprises | 300ms | — |
| INPI | 300ms | — |
| Pappers | 1 000ms | — |
| BAN (géocodage) | 300ms | — |
| Infogreffe | 1 000ms | — |
| DILA/Legifrance | 1 000ms | Invalider token si 401 |
| Anthropic (Claude) | 500ms entre batches de 10 | `MaNewsExtractor` remplit le batch avec des résultats neutres si non-OK |
| ntfy | — (1 notif/jour) | `NtfyService` retourne `false` + log si échec (jamais bloquant) |

⚠️ **Les rate limits sont gérés dans les Services** (`usleep()`), pas dans les connecteurs.

---

## Deux connecteurs BODACC

| Connecteur | Usage | Endpoint |
|-----------|-------|---------|
| `BodaccConnector` | Lecture d'annonces par SIREN | `bodacc-datadila.opendatasoft.com/api/` |
| `BodaccScanConnector` | Scan paginé (stratégie de scan différente) | idem, paramètres différents |

Ne pas fusionner ces deux connecteurs — ils ont des stratégies de pagination différentes.

---

## Ce que Claude NE doit PAS faire ici

- Ajouter de la logique métier dans un connecteur ou une Request Saloon
- Oublier `defaultConfig()` avec les timeouts sur un nouveau connecteur
- Utiliser `Http::` facade dans un connecteur (sauf pour le login OAuth2/JWT initial — pattern établi)
- Stocker des credentials en dur — toujours via `config('services.xxx.key')`
- Appeler un connecteur directement depuis un Controller — toujours passer par un Service

> Dernière mise à jour : 2026-06-07 — `Ban/GetGeocodeRequest` : constructeur étendu (rétro-compatible) — `postcode` désormais optionnel + params `type` (ex. `municipality`) et `limit`. Permet à `BanGeocoderService::geocodeCommune()` de géocoder une commune (centroïde, sans code postal) pour `listings:geocode`. `BanConnector` inchangé.
>
> 2026-06-01 — `Ntfy/` ajouté (11e connecteur — notifications push ntfy, sans auth, body string via `HasStringBody`, headers `Title`/`Tags`). `Request` `PublishMessageRequest` (POST `/{topic}`). Consommé par `NtfyService` → `monitor:cron-digest` (récap crons). Pas de cache, no-op si `NTFY_TOPIC` vide.
>
> 2026-05-26 (v2) — `ExtractMaEntitiesRequest` : prompt étendu Phase B — +3 champs (`secteur`, `is_pme`, `pays_acheteur`) dans le JSON de sortie. `max_tokens` 1024→1300 (marge pour 3 champs × ~15 tokens × 10 articles). Articles existants non re-traités (null intentionnel).
>
> 2026-05-26 (v1) — `Claude/ClaudeConnector` ajouté (10e connecteur — Anthropic API, clé statique `x-api-key`, timeout 60s). `ExtractMaEntitiesRequest` : piège `HasJsonBody` + `implements HasBody` documenté (body vide → HTTP 400 sans ces traits). Cache responses : `ClaudeConnector` sans cache (payant). Rate limits : Anthropic 500ms entre batches dans `MaNewsExtractor`.
>
> 2026-04-27 — `InpiConnector` : proxy optionnel `config('services.inpi.proxy')` / `INPI_PROXY` ajouté dans `defaultConfig()` et l'appel `Http::` du login. Sans variable définie : comportement inchangé.
