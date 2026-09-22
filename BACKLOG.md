# Backlog

Tickets ouverts uniquement ; un ticket livré en sort, son récit est dans `git log`.

- `deploy.sh` fait `down` avant `build` : site coupé pendant tout le build, tâches du scheduler et de la queue interrompues en plein run — `grep -nE '^docker compose .*(down|build)' deploy.sh`
- Aucun test ne tourne en CI — `grep -nE 'artisan test|phpunit|composer test' .github/workflows/*.yml` (vide)
- Le scheduler local ne tourne pas : service déclaré, conteneur absent — `grep -n 'schedule:work' docker-compose.yml` puis `docker compose ps -a scheduler` (vide)
- `docker/nginx/active_slot.conf` n'est lu par aucune configuration nginx ni par `deploy.sh` — `git grep -n active_slot -- ':!*.md'` (vide)
- `ScanBodaccProceduresJob` n'est lancé nulle part — `git grep -n ScanBodaccProceduresJob -- '*.php'` (seule sa déclaration)
- La garde de `TestCase` ne couvre que les traits destructeurs : un test sans ces traits qui écrit sur la base de dev n'est pas bloqué — `grep -n -A4 'TRAITS_DESTRUCTEURS = ' tests/TestCase.php`
- Dans le conteneur `app`, git refuse le dépôt monté (`dubious ownership` sur `/var/www`) : `composer test` affiche l'erreur à chaque lancement, sans effet sur les tests — `docker compose exec -T app composer test 2>&1 | grep dubious`
- `SCRAPPING.md` impose, dans sa recette d'ajout de source, de mettre à jour des `CLAUDE.md` de sous-dossiers voués au retrait, et aucun ticket du plan d'assainissement ne couvre ce fichier — `grep -n 'CLAUDE.md' SCRAPPING.md`
- Une réponse INSEE hors 2xx crée une ligne `companies` à `siren=''` : `InseeService::fetch()` ne teste pas le statut, `InseeDto` retombe sur une chaîne vide et `upsertFromDto` l'écrit — `grep -n -A3 'connector->send' app/Services/Insee/InseeService.php` puis `SELECT COUNT(*) FROM companies WHERE siren = ''`
- Presse M&A : un lot Claude en échec reçoit des résultats neutres puis passe par `markProcessed`, l'article n'est jamais retraité — `grep -n 'neutralResults(count' app/Services/MaNews/MaNewsExtractor.php`
- Ré-ajouter un SIREN retiré (soft delete) : `CompanyLookupController::add` cherche sans `withTrashed()` puis appelle `Company::create`, qui heurte l'index unique `siren` (lu, non reproduit) — `grep -nF -e "Company::where('siren', \$siren)->first()" -e 'Company::create([' app/Http/Controllers/Company/CompanyLookupController.php`
- `financial_data` : les imports INPI et DataInfogreffe font un `upsert` sur `(company_id, fiscal_year, source)` alors que l'index unique est `(company_id, fiscal_year_end)` : une source écrase l'autre pour un même exercice — `grep -n "'company_id', 'fiscal_year" app/Console/Commands/Import*.php database/migrations/2025_12_07_120000_create_financial_data_table.php`
- `scoring:calculate` n'a aucune passe `--force` alors que `TimelineCriterion` dépend de `now()` : le critère fraîcheur d'un score stocké ne décroît jamais — `grep -n "command('scoring:calculate" bootstrap/app.php; grep -n 'now()' app/Services/Scoring/Criteria/TimelineCriterion.php`
- Variables lues par le code mais non transmises aux conteneurs de prod : `INPI_PROXY`, `DILA_CLIENT_ID`, `DILA_CLIENT_SECRET`, `SCHEDULE_ENABLE_ANNUAIRE_TASKS` — `grep -c -e INPI_PROXY -e DILA_CLIENT -e SCHEDULE_ENABLE docker-compose.prod.yml` (0)
- `deploy.sh` vide le cache (`optimize:clear`) sans rien réchauffer : un cache réchauffé une fois par jour reste froid jusqu'au passage suivant, contrairement aux commentaires de `bootstrap/app.php` — `grep -n optimize:clear deploy.sh; grep -n 'cold path ne réapparaît jamais' bootstrap/app.php`
- Commentaires faux sur les TTL : « ≥ 3× l'intervalle » et « 26 h ≥ 2× » face à des TTL de 26 h pour des crons quotidiens — `git grep -n -e '= 93600;' -e '26 h ≥ 2×' -e 'doit valoir ≥ 3×' -- app ':!*.md'`
- `hsl(var(--x))` appliqué à des tokens `oklch(…)` donne une couleur invalide, ignorée (fond react-select, traits recharts, mode sombre) — `git grep -c 'hsl(var(--' -- resources/js`
- Listes d'années écrites en dur, sans l'année courante (sélecteurs, validations, fenêtres du scoring vendeur) — `git grep -nE '\[\s*(0, )?202[0-9], 202[0-9]' -- app resources/js ':!*.md'`
- `Entreprises.tsx` et `ModuleCessions/Entreprises.tsx` ne relisent que `x[]`, alors qu'après une visite Inertia l'URL porte `x[0]` : filtres multi-valeurs perdus au F5 (lu, non vu à l'écran) — `git grep -n "getAll('" -- resources/js ':!*.md'`
- `getLevelBadgeClass()` ne connaît que l'échelle M&A : les niveaux vendeur d'`Annonces.tsx` s'affichent tous en « medium » — `git grep -n 'getLevelBadgeClass(row.vendeur_level' -- resources/js ':!*.md'`
- `LEFT(code_postal, 2)` regroupe tous les DOM sous « 97 » dans les agrégats Cessions et Vendeur — `git grep -n 'LEFT(code_postal, 2) AS dept' -- app/Repository`
- `bodacc:enrich-sirene` a `--delay=200` par défaut, sous le rythme que l'API SIRENE tolère (les crons passent 2000) — `grep -n '{--delay=' app/Console/Commands/EnrichBodaccSireneCommand.php`
- La plupart des `fetch` n'envoient pas `Accept: application/json` : une erreur serveur revient en page HTML et `res.json()` lève — `git grep -l "'Accept': 'application/json'" -- resources/js ':!*.md'` contre `git grep -l 'fetch(' -- resources/js ':!*.md'`
- `NafSqlParityTest` justifie `DB::connection('mysql')` par « `phpunit.xml` force SQLite », faux : la connexion de test est MySQL — `grep -n 'force SQLite' tests/Feature/NafSqlParityTest.php; grep -n DB_CONNECTION phpunit.xml`
- Code et dépendances morts : `resources/js/ziggy.js` (importé par personne), `app/Console/Kernel.php` (lié nulle part), `routes/inpi.php` (require commenté), SSR activé sans `resources/js/ssr.tsx`, `@headlessui/react` et `input-otp` inutilisés — `git grep -n 'ziggy\.js' -- resources/js vite.config.ts tsconfig.json ':!*.md'` (vide), `grep -n "'enabled'" config/inertia.php`, `git grep -l -e '@headlessui' -e 'input-otp' -- resources/js` (vide)
- `REPRISE.md` a été supprimé au commit de base mais reste cité — `git grep -n 'REPRISE.md' -- README.md VENTE.md`
