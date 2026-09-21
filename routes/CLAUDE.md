# CLAUDE.md — `routes/` : Fichiers de Routes

> 9 fichiers. Tous chargés via `bootstrap/app.php`. Toutes les routes web sont sous `middleware('auth')`.

## Fichiers et responsabilités

| Fichier | Contenu |
|---------|---------|
| `web.php` | Carte d'accueil (`/` → `CarteController@index`, name `home`, rend `Carte`), **export CSV du tableau** (`GET /export.csv` → `CarteController@exportCsv`, name `home.export`, `throttle:10,1` — jusqu'à 80 requêtes SQL par appel, là où `/` sert des caches chauds), **recherches enregistrées** (`POST`/`PATCH`/`DELETE /recherches-sauvegardees[/{savedSearch}]`, names `saved-searches.*`), Dashboard (`/tableau-de-bord` → `DashboardController@index`, name `dashboard`), Analytics, Opportunités, MesDonnées, Admin, Settings |
| `company.php` | `/entreprise`, `/api/companies`, `/api/lookup` |
| `module_cessions.php` | Pages Inertia + API JSON du Module Cessions |
| `module_vendeur.php` | Pages Inertia du Module Vendeur (dashboard, vendeurs, acquereurs, **analyse**, **annonces**, **presse-ma**, guide) + fiches détail vendeur/acheteur + 2 endpoints JSON lecture (`GET /api/module-vendeur/search` throttle:60,1, `GET /api/module-vendeur/companies-map` throttle:60,1) + 6 endpoints API enrichissement (Annuaire+INPI pour vendeurs et acquereurs + Infogreffe vendeurs throttle:20,1 + recalcul score vendeur throttle:10,1) — routes nommées `module-vendeur.*` |
| `bodacc.php` | `/bodacc/{siren}` — proxy debug BODACC |
| `insee.php` | `/insee/{siren}` — proxy debug SIRENE |
| `inpi.php` | `/inpi/{siren}` — proxy debug INPI |
| `module_entreprises_actives.php` | Pages Inertia du Module « Entreprises actives » — `GET /entreprises-actives` (name `entreprises-actives.index`) et la fiche `GET /entreprises-actives/{siren}` (name `entreprises-actives.show`, contrainte `\d{9}`) |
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
écritures Inertia → nom sans préfixe api :  'saved-searches.store', 'saved-searches.destroy'
```

⚠️ **Une écriture n'est pas forcément un endpoint JSON.** `saved-searches.*` sont des
`POST`/`PATCH`/`DELETE` qui répondent par un `back()` : la page est re-rendue avec ses props à
jour, il n'y a pas de JSON. Elles ne prennent donc **pas** le préfixe `api.` et n'utilisent pas
`ApiResponds`. C'est le pattern à suivre pour toute écriture pilotée depuis une page Inertia
(`router.post` / `useForm`) — `fetch()` est interdit hors des exceptions de `PATTERNS.md §5`,
et Inertia porte le CSRF, ce qui supprime la gestion du 419 côté composant.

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

---

> Historique des modifications : voir `git log`.
