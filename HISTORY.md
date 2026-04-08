# HISTORY.md — Changelog & Dettes Résolues

> Historique des features livrées et des dettes techniques résolues.
> Ce fichier est archival — ne pas modifier sauf pour ajouter de nouvelles entrées.

---

## Features réalisées

### v1.6.2 — Refacto architecture (tickets PATTERNS) — avr 2026
- **P-1 : `Synthese.tsx` migré vers Inertia** — suppression du `useEffect+fetch` sur la carte et les stats. `SyntheseController::index()` injecte `CessionsRepository` et passe `stats`, `carte`, `year` en props. Route `/module-cessions/synthese` restaurée (n'est plus une redirection). Changement d'année via `router.visit()` + `only: ['stats', 'carte', 'year']`.
- **P-2 : `OpportunitiesController` entièrement refactorisé** — 80 lignes de query builder + méthode privée `applyFilters()` déplacées dans `CompanyRepository` (`buildOpportunityQuery`, `getPaginatedOpportunities`, `getOpportunitiesForExport`, `getOpportunitiesStats`). Controller réduit à 3 responsabilités : valider, déléguer, répondre.
- **P-3 : `ApiResponds` unifié** — `BodaccController`, `AdminController`, `AnalyticsController`, `CompanyController::showApi/sync` migrent vers `apiSuccess()`. `GeographicMap.tsx` mis à jour pour lire `json.data`.
- **P-4 : `CompanyLookupController` — violation Service Layer corrigée** — `fetchFromAnnuaire()` n'utilise plus `Http::`. `AnnuaireEntreprisesService::getFirstResultBySiren(string $siren): ?array` ajouté ; le controller délègue au connecteur Saloon existant.

### v1.6.1 — Architecture + mémoire + Wayfinder — avr 2026
- **ADR-003 : BodaccScanner staging table** — `bodacc_sync_queue` + modèle `BodaccSyncQueue` + `scanAndQueue()`. `ScanBodaccCommand` refactorisé en 2 phases : scan BODACC → staging (mémoire constante), puis sync SIRENE via `chunkById(50)`.
- **ADR-004 : Wayfinder supprimé** — `laravel/wayfinder` + `@laravel/vite-plugin-wayfinder` désinstallés. `resources/js/actions/` et `resources/js/routes/` supprimés.
- **Cache `AnalyseSectorielleController`** — cache 10 min sur `page()` avec clé dynamique `md5(serialize($filters))`.
- **Indexes `bodacc_scan`** — migration `2026_04_07_000002` : index `(scan_year, code_naf)`, `enriched_at`, `capital_social`, `nom_dirigeant`.
- **SoftDeletes sur `DifficultyReason` + `ProcedureTimeline`** — migration `2026_04_01` (cascade depuis `Company`).

### v1.6.0 — Intelligence Module Cessions — avr 2026
- **Extension familles NAF** — 5 nouvelles familles (`Tech & Numérique`, `Conseil & Services B2B`, `Commerce & Distribution`, `Industrie & Fabrication`, `Finance & Assurance`) + extension `Transport & Logistique` (50, 51, 53) + bug `Santé & Pharmacie` (préfixe `4773` déplacé avant `47`). Miroir dans `nafUtils.ts`.
- **bodacc:fix-naf** — 4 passes (bodacc_raw, SIRENE 10 périodes, INPI, Annuaire API). 81.6% des codes manquants récupérés.
- **Acheteurs actifs** — endpoint `GET /api/module-cessions/analyse/acquereurs`. Top 20 acquéreurs avec SIREN, nb acquisitions, département principal.
- **Signaux pré-cession** — endpoint `GET /api/module-cessions/analyse/signaux-precession` : % de cessions précédées d'un changement de direction/capital/siège dans les 12 mois.
- **Âge à la cession** — endpoint `GET /api/module-cessions/analyse/age-distribution`. Histogramme par tranches de 5 ans (recharts).
- **Couverture NAF dans Admin** — barres de progression dans `/admin`.
- **VISION2.md** — document de vision : positionnement "Bloomberg du M&A de PME", roadmap 4 phases.

### v1.5.0 — Module Administration + fixes — mar 2026
- **Vue d'ensemble Module Cessions** — Dashboard refondu : KPIs cross-module, aperçu sectoriel compact, signaux récents, scan monitoring. Synthèse Marché fusionnée.
- **Comparaison annuelle enrichie** — Section "Références de marché" (Altares, METI/Bpifrance, BODACC), tooltips, badge "data B2B".
- **Page Administration** (`/admin`) — état services, jobs BODACC, historique scans, erreurs enrichissement, stats DB, crons, infos PHP/Laravel.
- **Renommage BoampService → ProcedureTimelineService** — ce service parse les annonces BODACC locales, pas l'API BOAMP. Commande `enrich:boamp` conservée pour compat cron.
- **Fix `enrich:legifrance`** — analyse `bodacc_announcements.content` en base (aucun appel API). `source_type` passé de `'dila'` à `'bodacc_local'`.

### v1.4.1
- **Popup carte enrichie** — `GeographicMap` : header photo de fond (picsum seed SIREN), score badge coloré, gradient overlay, fallback `onError`. Remplaçable par Google Street View Static API (`GOOGLE_MAPS_API_KEY`).

### v1.3.2 — Audit sécurité & dette technique
- **T-07 Sécurité critique** — CSV injection (`sanitizeCsvField()`), validation SIREN routes (`\d{9}`), rate limiting (`throttle:60,1` sur `/api/*`, `throttle:10,1` sur enrichissements), headers nginx (CSP, Referrer-Policy).
- **T-08 Favoris sécurisé** — cookie réduit à 90j, validation `company_id` (exists) + notes (max:1000).
- **T-09 Robustesse frontend** — `ErrorBoundary.tsx`, `useCsrfToken.ts`, Alert erreur dans `EntrepriseDetails`, feedback toast dans `Entreprises`, modal conditionnel.
- **T-10 Performance backend** — `defaultConfig()` timeouts sur tous les connecteurs Saloon, index BDD (`confidence`, `[created_at, is_target]`), `BODACC_MAX_RECORDS` configurable.
- **T-11 Soft deletes** — `SoftDeletes` sur `Company`, restauration auto dans `upsertFromDto()`, `whereNull(deleted_at)` sur requêtes `DB::table('companies')`, commande `companies:purge {--days=90} {--dry-run}`.

### v1.3.1
- **Module Cessions** — 5 pages (Dashboard, Entreprises, Comparaison, AnalyseSectorielle, CsvImport, Guide) + Synthèse fusionnée dans Dashboard.
- **Migration TypeScript** — toutes les pages en `.tsx`.
- **Enrichissement INPI** — brevets et marques (service + commandes + routes).
- **Architecture composants** — refacto complète (analytics/, company/, dashboard/, etc.).
- **Hooks personnalisés** — `useDebounce`, `usePaginatedFetch`, `useIsMobile`.
- **Sidebar dual-module** — Module Reprise + Module Cession.

---

## Dettes techniques résolues

| Item | Résolu dans | Détail |
|------|------------|--------|
| Validation manquante sur `{siren}` dans les routes | T-07 | `->where('siren', '\d{9}')` ajouté |
| CSV injection dans l'export | T-07 | `sanitizeCsvField()` dans `exportCsv()` |
| Rate limiting absent | T-07 | `throttle:60,1` sur `/api/*` |
| En-têtes sécurité nginx manquants | T-07 | `Referrer-Policy`, `Content-Security-Policy` |
| Cookie favoris expirant 1 an | T-08 | Réduit à 90 jours |
| Notes favoris non validées | T-08 | `max:1000` + `exists:companies,id` |
| Index manquants | T-10 | Migration `2026_03_16_000000_add_missing_indexes.php` |
| Pas de timeout sur les appels Saloon | T-10 | `defaultConfig()` dans tous les connecteurs |
| Limite BODACC hardcodée à 10 000 | T-10 | `BODACC_MAX_RECORDS` env var |
| Pas d'Error Boundary | T-09 | `ErrorBoundary.tsx` créé |
| UI d'erreur absente dans `EntrepriseDetails` | T-09 | Alert + bouton "Réessayer" |
| Pas de feedback si `toggleFavorite` échoue | T-09 | Toast/alert inline |
| Token CSRF dupliqué | T-09 | Hook `useCsrfToken.ts` extrait |
| Modal `FavoriteNoteModal` toujours rendu | T-09 | Conditionné `{noteTarget && <Modal/>}` |
| Soft delete absent sur `Company` | T-11 | `SoftDeletes` + migration + `companies:purge` |
| Réponses d'erreur inconsistantes entre controllers | P-3 | `ApiResponds` unifié |
| `useEffect+fetch` dans `Synthese.tsx` | P-1 | Migré vers `router.visit()` Inertia |
| Query builder dans `OpportunitiesController` | P-2 | Déplacé dans `CompanyRepository` |
| `Http::` direct dans `CompanyLookupController` | P-4 | Délégué à `AnnuaireEntreprisesService` |
