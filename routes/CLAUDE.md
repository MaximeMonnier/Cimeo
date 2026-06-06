# CLAUDE.md — `routes/` : Fichiers de Routes

> 8 fichiers. Tous chargés via `bootstrap/app.php`. Toutes les routes web sont sous `middleware('auth')`.

## Fichiers et responsabilités

| Fichier | Contenu |
|---------|---------|
| `web.php` | Carte d'accueil (`/` → `CarteController@index`, name `home`, rend `Carte`), Dashboard (`/tableau-de-bord` → `DashboardController@index`, name `dashboard`), Analytics, Opportunités, MesDonnées, Admin, Settings |
| `company.php` | `/entreprise`, `/api/companies`, `/api/lookup` |
| `module_cessions.php` | Pages Inertia + API JSON du Module Cessions |
| `module_vendeur.php` | Pages Inertia du Module Vendeur (dashboard, vendeurs, acquereurs, **analyse**, **annonces**, **presse-ma**, guide) + fiches détail vendeur/acheteur + 2 endpoints JSON lecture (`GET /api/module-vendeur/search` throttle:60,1, `GET /api/module-vendeur/companies-map` throttle:60,1) + 6 endpoints API enrichissement (Annuaire+INPI pour vendeurs et acquereurs + Infogreffe vendeurs throttle:20,1 + recalcul score vendeur throttle:10,1) — routes nommées `module-vendeur.*` |
| `bodacc.php` | `/bodacc/{siren}` — proxy debug BODACC |
| `insee.php` | `/insee/{siren}` — proxy debug SIRENE |
| `inpi.php` | `/inpi/{siren}` — proxy debug INPI |
| `console.php` | Commandes Closure Artisan — ⚠️ les crons réels sont définis dans `bootstrap/app.php` (`->withSchedule(...)`), pas ici |

---

## Rate limiting en place

```php
throttle:60,1   // 60 req/min — API de lecture (companies, analytics, opportunités)
throttle:20,1   // 20 req/min — enrichissement Annuaire (gratuit, rapide — Module Vendeur)
throttle:10,1   // 10 req/min — endpoints d'enrichissement à la demande (Pappers, INPI, etc.)
```
⚠️ Les proxies debug (`/bodacc`, `/insee`, `/inpi`) n'ont **pas** de throttle — ne pas les exposer en production sans protection.

---

## Convention de nommage

```
pages Inertia  →  nom sans préfixe api  :  'entreprise.show', 'opportunites', 'analytics'
endpoints JSON →  préfixe 'api.'        :  'api.companies.index', 'api.opportunites.list'
```

---

## Validation SIREN sur les routes dynamiques

Les routes avec `{siren}` imposent une contrainte regex :
```php
->where('siren', '\d{9}')
```
Ne pas créer de route `{siren}` sans cette contrainte.

---

## Ajouter un cron

Dans **`bootstrap/app.php`** (`->withSchedule(...)`) — c'est là que vivent les crons réels de ce projet, **pas** dans `routes/console.php` :
```php
->withSchedule(function (Schedule $schedule) {
    $schedule->command('ma:commande')->dailyAt('15:00');
})
```
Ne jamais modifier `app/Console/Kernel.php` pour les crons (inexistant en Laravel 12).

---

## Ce que Claude NE doit PAS faire ici

- Ajouter de la logique dans un fichier de routes — tout déléguer au Controller
- Créer une route `{siren}` sans `->where('siren', '\d{9}')`
- Ajouter un endpoint d'enrichissement INPI sans `throttle:10,1` ou Annuaire sans `throttle:20,1`
- Oublier de nommer les routes (`->name(...)`) — utilisé dans les redirections et tests

> Dernière mise à jour : 2026-06-02 — `web.php` : nouvelle Carte d'accueil — `/` → `CarteController@index` (name `home`, rend la page `Carte`) ; le Dashboard déménage sur `/tableau-de-bord` → `DashboardController@index` (name `dashboard`, code contrôleur inchangé). Correction : section « Ajouter un cron » + ligne `console.php` — les crons réels sont dans `bootstrap/app.php` (`->withSchedule(...)`), **pas** dans `routes/console.php`.
>
> 2026-05-25 — `module_vendeur.php` : +2 routes POST API enrichissement dans le groupe `api/module-vendeur`. `POST /vendeurs/{siren}/enrich/infogreffe` (throttle:20,1, `module-vendeur.vendeur.enrich.infogreffe`) et `POST /vendeurs/{siren}/recalculate-score` (throttle:10,1, `module-vendeur.vendeur.recalculate-score`). Total endpoints enrichissement : 4→6.
>
> 2026-05-22 (v2) — `module_vendeur.php` : +2 routes Inertia `GET /module-vendeur/annonces` (`module-vendeur.annonces`) et `GET /module-vendeur/presse-ma` (`module-vendeur.presse-ma`) — sans throttle (pages Inertia, pas d'API).
>
> 2026-05-22 — `module_vendeur.php` : +1 route JSON `GET /api/module-vendeur/companies-map` (throttle:60,1, `module-vendeur.companies-map`) — markers individuels carte vendeurs potentiels (zoom ≥ 8).
>
> 2026-05-21 (v2) — `module_vendeur.php` : +1 route Inertia `GET /module-vendeur/analyse` (`module-vendeur.analyse`) — page analytics scoring vendeur.
>
> 2026-05-21 — `module_vendeur.php` : +1 route JSON `GET /api/module-vendeur/search` (throttle:60,1, `module-vendeur.search`) — widget de recherche live du Dashboard Vendeur.
>
> 2026-04-20 (v2) — `module_vendeur.php` : +3 routes API POST enrichissement (throttle:20,1 pour Annuaire vendeurs/acquereurs, throttle:10,1 pour INPI acquereurs). Total API enrichissement : 4 routes. `throttle:20,1` ajouté au tableau de rate limiting.
>
> 2026-04-20 — `module_vendeur.php` : +2 routes Inertia GET (`/module-vendeur/vendeurs/{siren}` → `module-vendeur.vendeur-detail`, `/module-vendeur/acquereurs/{siren}` → `module-vendeur.acquereur-detail`) + 1 route API POST enrichissement INPI (`/api/module-vendeur/vendeurs/{siren}/enrich/inpi`, throttle:10,1).
>
> 2026-04-19 — Ajout `module_vendeur.php` (Module Vendeur activé — 4 routes Inertia : dashboard, vendeurs, acquereurs, guide).
