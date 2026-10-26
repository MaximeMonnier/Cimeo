# sessions

Preuves du relevé unique (méthode allégée choisie le 2026-10-25, #291), revérifiées par la fusion,
2026-10-25. Relevé : un seul agent, mesures de dev de 10:40 à 11:15 UTC, gardé hors dépôt ; fusion :
chaque commande du relevé qui porte un chiffre, un numéro de ligne ou une cause rejouée de 15:19 à
16:10 UTC, heure donnée avec chaque extrait de base ; ce qui a été vérifié, corrigé ou précisé est
listé dans la dernière section. `$DB` = `docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' 2>/dev/null`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; une requête s'écrit
`echo "$S …" | $DB`, avec `$S` = `SET SESSION max_execution_time = 300000; SET SESSION TRANSACTION READ ONLY; SET time_zone = '+00:00';`,
puis `$I` = `SET SESSION information_schema_stats_expiry = 0;` quand elle lit `information_schema`.
Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, le mardi 2026-10-20 à
08:16:43 UTC ; une seule instruction, donc une photo commune de toutes les tables, prise entre
08:08:11 et 08:16:43 UTC, Q7 ; colonnes = valeurs non nulles, et non vides pour un texte,
`mesures-base.sql` l. 4) ; `$V` = `database/audit/complement-divers-prod.txt` (contenu du cache par
forme de clé, commit `0f4e8a4`, 2026-10-25 à 10:36:25 UTC). `$FW` =
`vendor/laravel/framework/src/Illuminate` : Laravel 12.70.1 en dev ; la prod tournait en 12.39.0
quand `$R` a été pris (Q6), version non installée ici, comportement cité supposé identique. Heures en
UTC, sauf « Paris » (UTC+2 jusqu'au 2026-10-25 01:00 UTC, UTC+1 ensuite) ; l'application tourne en
UTC (`config/app.php` l. 68). Chiffre de dev marqué « dev » ; serveur MySQL de dev démarré le
2026-10-24 à 09:17:58 UTC ; tables de dev recréées par la restauration du 2026-08-17
(`bodacc_scan_jobs.md`, Q7), supposée copie de la prod. Aucune adresse IP, aucun agent utilisateur,
aucun `payload` ni jeton ne sort : comptes et dates. Commandes lancées depuis la racine du dépôt.

## Q1 — Schéma

- 6 colonnes (dev, 15:20) : `id varchar(255)` clé primaire, `user_id bigint unsigned`,
  `ip_address varchar(45)` et `user_agent text` nullables, `payload longtext` et `last_activity int`
  obligatoires ; index `user_id` et `last_activity` ; aucune clé étrangère (`foreignId()` sans
  `constrained()`, puce suivante) ; InnoDB, `utf8mb4_unicode_ci` ; aucune colonne auto-incrémentée,
  d'où le compteur `NULL` ; table recréée en dev par la restauration, le 2026-08-17 à 15:08:12.
  `echo "$S $I SELECT table_name, GROUP_CONCAT(CONCAT(column_name, ' ', column_type, IF(is_nullable = 'NO', ' NN', ''), IF(column_default IS NULL, '', CONCAT(' def=', column_default)), IF(extra = '', '', CONCAT(' ', extra))) ORDER BY ordinal_position SEPARATOR ' | ') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name IN ('sessions','cache_locks','jobs','job_batches','failed_jobs','password_reset_tokens','migrations') GROUP BY table_name ORDER BY table_name;" | $DB` ;
  `echo "$S $I SELECT table_name, index_name, IF(non_unique = 0, 'unique', ''), GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name IN (…mêmes sept tables…) GROUP BY table_name, index_name, non_unique ORDER BY table_name, index_name; SELECT COUNT(*) AS cles_etrangeres FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name IN (…) AND referenced_table_name IS NOT NULL; SELECT table_name, engine, table_collation, auto_increment, create_time, update_time FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN (…, 'users') ORDER BY table_name;" | $DB` (15:20)
  ```
  sessions	id varchar(255) NN | user_id bigint unsigned | ip_address varchar(45) | user_agent text | payload longtext NN | last_activity int NN
  sessions	PRIMARY	unique	id
  sessions	sessions_last_activity_index		last_activity
  sessions	sessions_user_id_index		user_id
  cles_etrangeres
  0
  sessions	InnoDB	utf8mb4_unicode_ci	NULL	2026-08-17 15:08:12	NULL
  ```
- Une migration, `0001_01_01_000000_create_users_table` (elle crée aussi `users` et
  `password_reset_tokens`), du premier commit, jamais modifiée. Aucune autre migration ne touche
  l'une des sept tables techniques : les autres sorties sont 10 lignes de 8 migrations d'autres
  tables, des gardes `information_schema` et leurs commentaires.
  `git log --follow --format='%h %ad %s' --date=iso -- database/migrations/0001_01_01_000000_create_users_table.php` ;
  `grep -n -E 'Schema::|\$table->' database/migrations/0001_01_01_000000_create_users_table.php` ;
  `git grep -n -E "sessions|cache_locks|'jobs'|job_batches|failed_jobs|password_reset|'migrations'|information_schema" -- database/migrations`
  ```
  7de3b2a 2025-11-25 10:11:16 +0100 first
  30:        Schema::create('sessions', function (Blueprint $table) {
  31:            $table->string('id')->primary();
  32:            $table->foreignId('user_id')->nullable()->index();
  33:            $table->string('ip_address', 45)->nullable();
  34:            $table->text('user_agent')->nullable();
  35:            $table->longText('payload');
  36:            $table->integer('last_activity')->index();
  database/migrations/2026_05_29_000001_add_covering_siren_indexes_to_bodacc_scan.php:76:        return DB::table('information_schema.statistics')
  … 2026_06_01_000001:59 · 2026_06_01_000002:99 · 2026_06_01_000003:46 · 2026_06_01_000004:18, 47 · 2026_08_14_000001:119 · 2026_08_14_000003:63 · 2026_08_14_000004:43, 79
  ```
- Prod : mêmes six colonnes, dans le même ordre ; types et index non mesurés
  (`complement-divers-laravel` L1c, dernière section des mesures).
  `grep -n '^sessions' $R`
  ```
  32:sessions	{"lignes":292,"taille_mo":0.20,"colonnes":{"id":292,"user_id":0,"ip_address":292,"user_agent":292,"payload":292,"last_activity":292},"dates":{}}
  ```

## Q2 — Modèle

- Aucun modèle Eloquent. Écrivain et lecteur : `DatabaseSessionHandler`, construit par
  `SessionManager::createDatabaseDriver()` avec le conteneur. Il écrit `payload` (session
  sérialisée, en base64), `last_activity` (heure courante), `user_id` (`Guard::id()`, le compte
  connecté à la fin de la requête, sinon `NULL`), `ip_address` et `user_agent` (500 caractères au
  plus, chaîne vide si l'en-tête manque). Chaque colonne écrite existe : aucun écart. `Guard::class`
  est l'alias de `auth.driver`, toujours lié : `user_id` est donc écrit à chaque enregistrement.
  `git grep -n -E "sessions|Session::" -- app/Models` (vide) ;
  `grep -n -E "'last_activity' =>|container->bound\(Guard::class\)|payload\['user_id'\] =|make\(Guard::class\)->id\(\)|'ip_address' =>|'user_agent' =>|substr|function (userAgent|ipAddress|userId|addUserInformation|addRequestInformation|getDefaultPayload)" $FW/Session/DatabaseSessionHandler.php` ;
  `grep -n -A8 'protected function createDatabaseDriver' $FW/Session/SessionManager.php` ;
  `grep -n -E "'auth.driver'|Guard::class" $FW/Foundation/Application.php $FW/Auth/AuthServiceProvider.php`
  ```
  185:            'last_activity' => $this->currentTime(),
  206:        if ($this->container->bound(Guard::class)) {
  207:            $payload['user_id'] = $this->userId();
  220:        return $this->container->make(Guard::class)->id();
  233:                'ip_address' => $this->ipAddress(),
  234:                'user_agent' => $this->userAgent(),
  258:        return mb_substr(mb_convert_encoding((string) $this->container->make('request')->header('User-Agent'), 'UTF-8'), 0, 500);
  94-        return $this->buildSession(new DatabaseSessionHandler(
  95-            $this->getDatabaseConnection(), $table, $lifetime, $this->container
  AuthServiceProvider.php:39:        $this->app->singleton('auth.driver', fn ($app) => $app['auth']->guard());
  Application.php:1641:            'auth.driver' => [\Illuminate\Contracts\Auth\Guard::class],
  ```
- Réglages (`config/session.php`, inchangé depuis le premier commit, comme `queue.php`,
  `cache.php`, `auth.php` et `mail.php`) : pilote `database` par défaut, 120 minutes, loterie de
  purge `[2, 100]`, pas de chiffrement, table `sessions`, cookie `slug(APP_NAME)-session`, `secure`
  lu dans `SESSION_SECURE_COOKIE` (nul sans elle). Dev résolu (15:21) : `database`, 120, cookie
  `cimeo-session`, `secure` nul.
  `grep -n -E "'(driver|lifetime|encrypt|lottery|secure|table)' =>|'cookie' => env" config/session.php` ; `sed -n '130,133p' config/session.php` ;
  `git log --format='%h %ad %s' --date=short -- config/session.php config/queue.php config/cache.php config/auth.php config/mail.php` ;
  `docker compose exec -T app php artisan config:show session`
  ```
  21:    'driver' => env('SESSION_DRIVER', 'database'),
  35:    'lifetime' => (int) env('SESSION_LIFETIME', 120),
  50:    'encrypt' => env('SESSION_ENCRYPT', false),
  89:    'table' => env('SESSION_TABLE', 'sessions'),
  117:    'lottery' => [2, 100],
  172:    'secure' => env('SESSION_SECURE_COOKIE'),
          Str::slug((string) env('APP_NAME', 'laravel')).'-session'
  7de3b2a 2025-11-25 first
  driver database · lifetime 120 · lottery ⇁ 0 2 · lottery ⇁ 1 100 · cookie cimeo-session · secure null · http_only true · same_site lax
  ```
- Prod : aucune variable `SESSION_*`, `QUEUE_*`, `CACHE_*`, `MAIL_*` ni `APP_NAME` dans les deux
  fichiers compose, aujourd'hui ni dans leur historique ; `.env` est exclu de l'image depuis la
  première configuration de prod (`685b7c7`, 2025-12-21), `bootstrap/cache` aussi. Seul `app` a un
  cache de configuration, bâti par `deploy.sh` (étape 7, l. 144) depuis son seul environnement ; ni
  volume ni image ne le portent (`deploy.sh` l. 159-161, lu avec l'outil Read) : `scheduler` et
  `queue` lisent le leur à chaque lancement. D'après le code et l'invariant de `CLAUDE.md`, la prod
  tourne donc avec le pilote `database`, 120 minutes et le cookie `laravel-session`. Supposé
  (règle 9 : question 1 du fichier de travail de la fusion, gardé hors dépôt). Indice en base : les
  clés de cache de prod commencent par `laravel-cache-`, le préfixe par défaut quand ni `APP_NAME` ni
  `CACHE_PREFIX` ne sont déclarés (`config/cache.php` l. 115).
  `grep -n -E 'SESSION_|QUEUE_|CACHE_|MAIL_|APP_NAME' docker-compose.prod.yml docker-compose.yml` (vide) ;
  `git log --format='%h %ad %s' --date=iso -G'SESSION_|QUEUE_|CACHE_|MAIL_|APP_NAME' -- docker-compose.prod.yml docker-compose.yml` (vide) ;
  `grep -n -x -E '\.env|bootstrap/cache/\*' .dockerignore` ; `git show 685b7c7:.dockerignore | grep -n -x -E '\.env|\.env\..*'` ;
  `git show 685b7c7:.dockerignore | grep -n -E 'bootstrap'` ; `grep -n -E "'prefix' =>" config/cache.php` ; `sed -n 2,3p $V`
  ```
  6:.env
  21:bootstrap/cache/*
  5:.env
  6:.env.example
  17:bootstrap/cache/*
  115:    'prefix' => env('CACHE_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-cache-'),
  laravel-cache-#	9024	63096200	8168
  laravel-cache-carte.vendeurs	1	449025	0
  ```

## Q3 — Écrivains

Inventaire : `git grep -n -e 'sessions' -e 'Session::' -e 'session()' -e 'getSession' -- app routes resources/js bootstrap config database ':!database/audit'`
(aucun `DB::table('sessions')` ; seuls `ProfileController.php:23, 58-59` et
`FortifyServiceProvider.php:55` touchent la session, pas la table ; le reste : la migration, des
commentaires de `config/session.php` et l'option `--session-pause` de la commande INPI).

- W1 — **Toute requête du groupe `web`.** `StartSession` démarre la session, puis l'enregistre à
  la fin (`saveSession()` → `write()`) : `write()` cherche la ligne si elle n'est pas connue, puis
  met à jour toutes les colonnes ou insère une ligne (identifiant nouveau : pas de cookie, ou
  cookie inconnu). Passent par `web` les 74 routes de l'application, toutes aussi sous `auth`
  (`/api/*` compris), et les routes de Fortify `login` (GET, POST), `logout`,
  `user/confirm-password`, `user/confirmed-password-status`. N'y passent pas : `/up` (sonde de santé
  de nginx toutes les 30 s, et `deploy.sh` étape 9, l. 202) ni `storage/{path}`, sans intergiciel.
  Un client qui ne garde pas le cookie (robot, sonde) crée donc une ligne par requête ; `GET /` sans
  connexion redirige vers `/login`, soit deux lignes s'il suit la redirection sans cookie (supposé :
  non rejoué, il faudrait écrire en base).
  `grep -n -E 'gc\(|random_int|setLaravelSession|collectGarbage\(\$session\)|saveSession\(\$request\)' $FW/Session/Middleware/StartSession.php` ;
  `grep -n -E 'if \(! \$this->exists\)|if \(\$this->exists\)|performUpdate\(\$sessionId|performInsert\(\$sessionId|payload\[.user_id.\]' $FW/Session/DatabaseSessionHandler.php` ;
  `grep -n -A9 "'web' => array_values" $FW/Foundation/Configuration/Middleware.php` ;
  `docker compose exec -T app php artisan route:list --except-vendor --json | grep -o -E '"middleware":\[[^]]*\]' | sort | uniq -c` ;
  `docker compose exec -T app php artisan route:list --only-vendor` ; `… route:list --path=login -v` ; `… --path=logout -v` ; `… --path=user/confirm -v` ; `… --path=up -v` ; `… --path=storage -v` ;
  `grep -n -A6 'healthcheck' docker-compose.prod.yml` ; `grep -n -E '^  [a-z]+:$|container_name|command:|wget' docker-compose.prod.yml`
  ```
  114:        $request->setLaravelSession(
  118:        $this->collectGarbage($session);
  129:        $this->saveSession($request);
  134:        if (! $this->exists) {
  138:        if ($this->exists) {
  139:            $this->performUpdate($sessionId, $payload);
  141:            $this->performInsert($sessionId, $payload);
  488-                \Illuminate\Session\Middleware\StartSession::class,
       10 "middleware":["web","auth","throttle:10,1"]
        2 "middleware":["web","auth","throttle:20,1"]
        1 "middleware":["web","auth","throttle:30,1"]
       11 "middleware":["web","auth","throttle:60,1"]
       50 "middleware":["web","auth"]
  GET|HEAD login · POST login · POST logout · GET|HEAD storage/{path} · PUT storage/{path} · GET|HEAD up · user/confirm-password (GET, POST) · user/confirmed-password-status   Showing [9] routes
  POST       login login.store › … ⇂ web ⇂ guest:web ⇂ throttle:login
  POST       logout logout › … ⇂ web ⇂ auth:web
  GET|HEAD   user/confirm-password … ⇂ web ⇂ auth:web   (de même pour les deux autres)
  GET|HEAD   up vendor/laravel/framework/src/Illuminate/Foundation/Configuration/ApplicationBuilder.php:219   (aucun intergiciel)
  GET|HEAD  storage/{path} storage.local › …FilesystemServiceProvider.php:98   (aucun intergiciel)
  187:  nginx:
  204:    healthcheck:
  205-      test: ['CMD', 'wget', '-q', '--spider', 'http://…/up']
  206-      interval: 30s
  ```
- W2 — **Connexion** (Fortify, `PrepareAuthenticatedSession` → `regenerate()` sans destruction) :
  nouvel identifiant ; la ligne d'avant, anonyme, reste jusqu'à la purge ; la nouvelle porte
  `user_id`.
- W3 — **Déconnexion** (`POST /logout`, Fortify `destroy()` : `guard->logout()` puis
  `invalidate()`) : la ligne est supprimée (`migrate(true)` → `destroy()`), et la session neuve
  enregistrée en fin de requête est anonyme.
  `grep -n -E 'regenerate|invalidate|logout|regenerateToken' vendor/laravel/fortify/src/Http/Controllers/AuthenticatedSessionController.php vendor/laravel/fortify/src/Actions/PrepareAuthenticatedSession.php` ;
  `grep -n -A8 -E 'public function (invalidate|regenerate|migrate)\(' $FW/Session/Store.php` ;
  `grep -n -E 'if \(\$this->expired\(\$session\)\)|last_activity < Carbon|where\(.id., \$sessionId\)->delete|last_activity., .<=.' $FW/Session/DatabaseSessionHandler.php`
  ```
  AuthenticatedSessionController.php:102:        $this->guard->logout();
  AuthenticatedSessionController.php:105:            $request->session()->invalidate();
  AuthenticatedSessionController.php:106:            $request->session()->regenerateToken();
  PrepareAuthenticatedSession.php:37:            $request->session()->regenerate();
  605:    public function invalidate()   607:        $this->flush();   609:        return $this->migrate(true);
  618:    public function regenerate($destroy = false)   620:        return tap($this->migrate($destroy), function () {
  631:    public function migrate($destroy = false)   633:        if ($destroy) {   634:            $this->handler->destroy($this->getId());
  268:        $this->getQuery()->where('id', $sessionId)->delete();
  ```
- W4 — **Expiration** : une requête qui présente le cookie d'une session inactive depuis plus de
  120 minutes lit une session vide (`read()` rend `''` et marque la ligne existante), et la même
  ligne est réécrite anonyme (`user_id` `NULL`). Aucun « se souvenir de moi » ne reconnecte : la
  page de connexion envoie `remember: false`, sans case pour le changer ; en prod, `remember_token`
  n'est renseigné pour aucun compte.
  `sed -n '90,125p' $FW/Session/DatabaseSessionHandler.php` (lu) ;
  `grep -n -E 'remember|Checkbox|type="checkbox"|post\(' resources/js/pages/auth/login.tsx` ;
  `grep '^users' $R | grep -o -E '"lignes":[0-9]+|"created_at":\[[^]]*\]|"remember_token":[0-9]*'`
  ```
  98:        if ($this->expired($session)) {   99:            $this->exists = true;   101:            return '';
  122:            $session->last_activity < Carbon::now()->subMinutes($this->minutes)->getTimestamp();
  11:    remember: boolean;
  18:        remember: false,
  24:        post('/login');
  "lignes":1
  "remember_token":0
  "created_at":["2026-03-13 11:59:43","2026-03-13 11:59:43"]
  ```
- W5 — **Purge par loterie** : à 2 requêtes sur 100 du groupe `web`, `gc()` supprime les lignes
  inactives depuis 120 minutes ou plus. Aucune purge planifiée : ni tâche dans `bootstrap/app.php`
  ou `routes/console.php`, ni commande de Laravel pour cela (`make:session-table` seulement).
  `grep -n -E 'gc\(|random_int' $FW/Session/Middleware/StartSession.php` (W1) ; `grep -c schedule routes/console.php` ;
  `grep -n -i -E 'session|queue:|auth:clear|prune' bootstrap/app.php` ; `docker compose exec -T app php artisan list --raw | grep -i session`
  ```
  177:            $session->getHandler()->gc($this->getSessionLifetimeInSeconds());
  189:        return random_int(1, $config['lottery'][1]) <= $config['lottery'][0];
  280:        return $this->getQuery()->where('last_activity', '<=', $this->currentTime() - $lifetime)->delete();
  0
  180:        $schedule->command('bodacc:enrich-inpi --limit=5000 --session-size=200 --session-pause=600')
  make:session-table                    Create a migration for the session database table
  ```
- `ProfileController::destroy()` (suppression du compte, puis `invalidate()`) n'a aucune route :
  code mort (`password_reset_tokens`, Q8 (2)).
  `sed -n '45,63p' app/Http/Controllers/Settings/ProfileController.php` (lu) ; `git grep -n -E "ProfileController" -- routes`
  ```
  public function destroy(Request $request): RedirectResponse   …   $user->delete();   $request->session()->invalidate();
  routes/web.php:11:use App\Http\Controllers\Settings\ProfileController;
  routes/web.php:62:    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
  routes/web.php:63:    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
  ```

## Q4 — Lecteurs

- R1 — `DatabaseSessionHandler::read()` (recherche par identifiant) à chaque requête `web` qui
  présente un cookie (Q3, W4). Aucun code de l'application ne lit la table : aucune page, aucune prop
  Inertia, aucune tuile Admin, aucun cache, aucun export. Aucun test ne passe par elle : les tests
  tournent avec `SESSION_DRIVER=array`.
  `git grep -n -E "DB::table\('sessions'\)|FROM sessions|sessions" -- app resources/js tests` ; `grep -n -E 'QUEUE_CONNECTION|SESSION_DRIVER|CACHE_STORE|MAIL_MAILER' phpunit.xml`
  ```
  app/Console/Commands/EnrichBodaccInpiCommand.php:25:                            {--session-pause=600 : Durée de pause entre sessions en secondes (défaut 10 min)}';
  33:        <env name="SESSION_DRIVER" value="array"/>
  ```

## Q5 — Fraîcheur

- Écrite à chaque requête `web` (W1 à W4), purgée par la seule loterie (W5) ; 120 minutes de vie
  (défaut, non déclaré en prod, Q2) ; aucune tâche planifiée, aucun cache. L'âge d'une ligne inactive
  dépend donc du trafic : sans requête, rien n'est purgé. `deploy.sh` ne touche pas la table
  (migrations, caches de Laravel, verrous du scheduler seulement ; lu avec l'outil Read) : une session
  survit à un déploiement tant que la clé de l'application ne change pas (le cookie est chiffré,
  `bootstrap/app.php` l. 25 ; supposé pour le reste, non rejoué).
- Dev : les 3 lignes sont inactives depuis plus de 120 minutes et restent, faute de requête : aucune
  écriture de la table depuis le démarrage du serveur de dev (`update_time` `NULL` à 15:20, Q1).

## Q6 — Historique

- Jusqu'au 2026-03-13 (`ed7b8e0`, « ajoute du login », 10:24:31 UTC), aucune route n'exigeait de
  connexion, les pages de connexion avaient été supprimées (`e6b1c00`, 2025-11-30) et Fortify gardait
  l'inscription, la réinitialisation, la vérification d'e-mail et la double authentification
  actives : les sessions de cette période étaient anonymes, sauf compte créé par un
  `POST /register` sans page (supposé : rien ne le mesure). Depuis `ed7b8e0`, toutes les routes de
  l'application sont sous `auth`. Le seul compte de prod a été créé le 2026-03-13 à 11:59:43, 1 h 35
  après ce commit (heure écrite par l'application en UTC, relue sans conversion : supposé).
  `git log -1 --format='%h %ad %s' --date=iso ed7b8e0` ;
  `git show ed7b8e0 --format= -- config/fortify.php routes/web.php | grep -E '^[-+]' | grep -E "Features::|middleware\('auth'\)|Route::get\('/'"` ;
  `git grep -n -E "'auth'|\"auth\"|auth:|verified" 'ed7b8e0^' -- routes` (vide) ; `git grep -n -E "Features::" 'ed7b8e0^' -- config/fortify.php` ;
  `git log --diff-filter=AD --name-status --format='%h %ad %s' --date=short -- resources/js/pages/auth` ; `grep '^users' $R` (Q3, W4)
  ```
  ed7b8e0 2026-03-13 11:24:31 +0100 ajoute du login
  -        Features::registration(),
  -        Features::resetPasswords(),
  -        Features::emailVerification(),
  -        Features::twoFactorAuthentication([
  +        // Features::registration(),   (de même pour les trois autres)
  -Route::get('/', [DashboardController::class, 'index'])->name('home');
  +Route::middleware('auth')->group(function () {
  ed7b8e0^:config/fortify.php:147: Features::registration(), · :148 resetPasswords() · :149 emailVerification() · :150 twoFactorAuthentication([
  ed7b8e0 2026-03-13 ajoute du login   A	resources/js/pages/auth/login.tsx
  e6b1c00 2025-11-30 cleane code   D …/confirm-password.tsx · D …/forgot-password.tsx · D …/login.tsx · D …/register.tsx · D …/reset-password.tsx · D …/two-factor-challenge.tsx · D …/verify-email.tsx
  ```
- L'écrivain est le framework : Laravel 12.39.0 du premier commit à `7b937de` (2026-10-22 à 21:03:36
  UTC, sur `main` par `7ca7a04` à 21:10:37 UTC), 12.70.1 ensuite ; Fortify 1.32.0 tout du long. La
  prod est supposée passée en 12.70.1 au déploiement qui a redémarré son serveur MySQL vers
  21:16 UTC le même soir (`favorites.md`, « Mesures de production du 2026-10-25 », l. 380-381).
  `git show 7de3b2a:composer.lock | grep -A1 -E '"name": "laravel/(framework|fortify)"' | grep version` ;
  `git show 7b937de:composer.lock | grep -A1 -E '"name": "laravel/(framework|fortify)"' | grep version` ;
  `git log --format='%h %ad %s' --date=short -G'"version": "v12\.[0-9]+\.[0-9]+"' -- composer.lock` ;
  `git log origin/main --format='%h %ad %s' --date=iso | grep -E '^(7b937de|7ca7a04)'` ; `docker compose exec -T app php artisan --version`
  ```
  "version": "v1.32.0",   "version": "v12.39.0",   (7de3b2a : fortify, framework)
  "version": "v1.32.0",   "version": "v12.70.1",   (7b937de)
  7b937de 2026-10-22 fix(deps): corriger les failles de Laravel et de ses dépendances
  7de3b2a 2025-11-25 first
  7ca7a04 2026-10-22 23:10:37 +0200 Merge pull request #301 from MaximeMonnier/preprod
  7b937de 2026-10-22 23:03:36 +0200 fix(deps): corriger les failles de Laravel et de ses dépendances
  Laravel Framework 12.70.1
  ```

## Q7 — Mesures de prod

- Prod, 2026-10-20 : 292 lignes, 0.20 Mo ; `user_id` nul sur les 292 ; `ip_address`, `user_agent`
  (non vide), `payload` et `last_activity` renseignés sur les 292. Aucune date : `last_activity` est
  un entier, que `mesures-base.sql` ne date pas. 1 compte dans `users`. `grep -n '^sessions' $R` (Q1).
- Heure de cette photo : entre 08:08:11 et 08:16:43 UTC (10:08 à 10:16 Paris). `$R` sort d'une seule
  instruction préparée qui lit toutes les tables ; sous InnoDB, une lecture d'une même transaction
  voit une seule photo (documentation de MySQL, supposé, non rejoué) ; la dernière ligne de
  `cron_runs` qu'elle voit date de 08:08:11 (colonne `timestamp`, serveur en UTC : vérifié en dev,
  supposé en prod), le commit de 08:16:43. Supposé : avant 08:12:10 environ, fin attendue du passage
  suivant d'`admin:warm-status` (toutes les 4 min, Q8 (1) de `cache_locks`).
  `grep -E '^cron_runs\s' $R | grep -o -E '"ran_at":\[[^]]*\]'` ; `sed -n '81,82p' database/audit/mesures-base.sql` ;
  `echo "$S $I SELECT column_name, column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'cron_runs' ORDER BY ordinal_position; SELECT @@global.time_zone, @@system_time_zone;" | $DB` (15:36)
  ```
  "ran_at":["2026-06-02 07:28:07","2026-10-20 08:08:11"]
  PREPARE mesures FROM @mesures;
  EXECUTE mesures;
  ran_at	timestamp
  SYSTEM	UTC
  ```
- Dev (15:24:39) : 3 lignes, dont 2 avec `user_id` (2 comptes) ; dernières activités du 2026-10-09
  08:33:51 au 2026-10-13 09:38:41, toutes de plus de 120 minutes (Q5). La ligne anonyme vient d'un
  agent automatisé, les deux connectées de navigateurs ordinaires (classement des agents par motif,
  comptes seulement ; motif de `complement-divers-laravel` L2) ; une seule adresse pour les 3.
  `echo "$S SELECT NOW(), COUNT(*), SUM(user_id IS NOT NULL), COUNT(DISTINCT user_id), FROM_UNIXTIME(MIN(last_activity)), FROM_UNIXTIME(MAX(last_activity)), SUM(last_activity <= UNIX_TIMESTAMP() - 120*60) FROM sessions; SELECT DATE(FROM_UNIXTIME(last_activity)) jour, COUNT(*), SUM(user_id IS NOT NULL) FROM sessions GROUP BY jour ORDER BY jour;" | $DB` ;
  `echo "$S SELECT user_id IS NOT NULL AS connectee, REGEXP_LIKE(user_agent, '<motif de L2>', 'i') AS automate, COUNT(*) FROM sessions GROUP BY connectee, automate ORDER BY connectee, automate; SELECT COUNT(DISTINCT ip_address) AS adresses_distinctes, COUNT(DISTINCT user_agent) AS agents_distincts FROM sessions;" | $DB` (15:24)
  ```
  2026-10-25 15:24:39	3	2	2	2026-10-09 08:33:51	2026-10-13 09:38:41	3
  2026-10-09	1	1
  2026-10-13	2	1
  connectee 0 automate 1 : 1 · connectee 1 automate 0 : 2
  adresses_distinctes 1 · agents_distincts 3
  ```
- Manquent en prod : âge des lignes, concentration par adresse, part des agents automatisés,
  présence d'un `user_id` quand le compte est connecté (dernière section des mesures).

## Q8 — Fiabilité

- (1) **`user_id` nul sur les 292 lignes.** Cause établie par le code, pas par une mesure de prod :
  `user_id` ne vaut que pour une requête faite connectée, et une session connectée ne le garde que
  tant qu'elle vit. Chaque connexion laisse une ligne anonyme (W2) ; chaque déconnexion supprime la
  ligne connectée et en crée une anonyme (W3) ; après 120 minutes d'inactivité, sans « se souvenir de
  moi », la ligne est réécrite anonyme à la visite suivante (W4) ou purgée (W5). Avec un seul compte
  en prod, 0 sur 292 dit seulement qu'aucune session connectée n'était vivante, ni morte et pas
  encore purgée, à l'instant de la photo (le mardi 2026-10-20 entre 10:08 et 10:16 Paris, Q7).
  Vérifié en dev : les deux sessions ouvertes par un compte portent leur `user_id` (Q7). Les pistes
  du ticket se tranchent ainsi : application sans connexion par compte, **infirmé** (Fortify, toutes
  les routes sous `auth` depuis le 2026-03-13, 1 compte) ; intergiciel ou garde, **infirmé** (le
  garde `web` est celui que lit le gestionnaire, Q2) ; robots, durée de vie et purge, **retenus**
  (W1, W4, W5). Rattachement : aucun défaut.
- Indice d'une autre date (supposé) : le 2026-10-25, le cache de prod n'a aucune clé du limiteur
  (`$V` : 15 formes, aucune `limiteur`, 9083 lignes en tout). Or tout `POST /login` passe par
  `throttle:login`, et 24 des 74 routes de l'application (dont 23 des 41 routes `/api`) par une
  limite `throttle:<n>,1` ; chacune écrit une clé `…:timer`, qui reste après son expiration tant que
  la même clé n'est pas relue (le magasin `database` ne purge une clé expirée qu'à sa lecture) et
  que la connexion réussie n'efface pas (Fortify efface la clé de son propre limiteur, pas celle de
  l'intergiciel, hachée). Donc ni connexion ni appel d'une route limitée depuis le dernier vidage du
  cache, supposé être le déploiement du 2026-10-22 vers 21:16 UTC (`deploy.sh` l. 143,
  `optimize:clear`, qui lance `cache:clear`).
  `sed -n '1,17p' $V | cut -f1,2` ; `grep -n -E 'LIKE' database/audit/complement-divers.sql | head -2` ;
  `docker compose exec -T app php artisan route:list --except-vendor --json | grep -o -E '"uri":"[^"]*"[^}]*"middleware":\[[^]]*\]' | sed -E 's/"uri":"([^"]*)".*"middleware":\[(.*)\]/\1 \2/' | grep -E '^api' | sed -E 's/^([^ ]*) .*"(throttle:[^"]*)".*/\2/; s/^api[^ ]* .*/sans-throttle/' | sort | uniq -c` ;
  `grep -n -E ':timer|function (hit|increment|tooManyAttempts|attempts)\(' $FW/Cache/RateLimiter.php` ;
  `grep -n -E 'md5\(|sha1\(|shouldHashKeys =' $FW/Routing/Middleware/ThrottleRequests.php` ;
  `sed -n '28,42p' vendor/laravel/fortify/src/Actions/PrepareAuthenticatedSession.php` (lu) ;
  `grep -n -E 'function (throttleKey|clear|increment)|limiter->(clear|hit|increment)|Str::lower' vendor/laravel/fortify/src/LoginRateLimiter.php` ;
  `sed -n '376,435p' $FW/Cache/DatabaseStore.php` (lu) ; `grep -n -E "'cache'|cache:clear" $FW/Foundation/Console/OptimizeClearCommand.php`
  ```
  forme	lignes   laravel-cache-# 9024 · carte.vendeurs 1 · carte.opportunites 1 · analyse 12 · module 21 · naf 6 · analytics.index 1 · age 6 · analytics.top 2 · dashboard.top 1 · analytics.timeline 3 · dashboard.stats 1 · admin.status 1 · inpi 1 · carte.freshness 2 · total 9083
  37:  SELECT CASE WHEN `key` LIKE '%@%' OR `key` LIKE '%|%' OR `key` LIKE '%:timer' THEN 'limiteur'
       18 sans-throttle
        9 throttle:10,1
        2 throttle:20,1
        1 throttle:30,1
       11 throttle:60,1
  147:    public function hit($key, $decaySeconds = 60)
  165:            $key.':timer', $this->availableAt($decaySeconds), $decaySeconds
  34:    protected static $shouldHashKeys = true;
  134:                    'key' => self::$shouldHashKeys ? md5($limiterName.$limit->key) : $limiterName.':'.$limit->key,
  340:        return self::$shouldHashKeys ? sha1($value) : $value;
  37:            $request->session()->regenerate();   40:        $this->limiter->clear($request);
  81:        $this->limiter->clear($this->throttleKey($request));
  92:        return Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());
  forgetManyIfExpired(array $keys, …) … ->whereIn('key', …) ->where('expiration', '<=', $this->getTime()) ->delete();   flush() { $this->table()->delete(); }
  63:            'cache' => 'cache:clear',
  ```
- (2) **Composition des 292 lignes.** Supposé (calcul, non mesuré) : des sessions de clients sans
  cookie, créées en continu et purgées par la loterie. Les lignes des 120 dernières minutes restent
  toujours ; s'y ajoutent les lignes plus vieilles créées depuis la dernière purge, en moyenne
  (1 − p) / p = 49 requêtes avec p = 2/100. À l'équilibre, lignes ≈ 120 × r + 49, r étant le nombre
  de requêtes créatrices par minute : 292 lignes donnent r ≈ 2 par minute, par exemple une sonde qui
  visite `/` chaque minute et suit la redirection vers `/login` sans garder le cookie (W1). Autre
  lecture possible : un trafic faible et des purges rares, avec alors des lignes vieilles de
  plusieurs jours. `complement-divers-laravel` L2 tranche (âges, lignes par adresse, agents
  automatisés) ; question 3 du fichier de travail.
- (3) **Données personnelles.** Chaque ligne garde l'adresse IP et l'agent du visiteur, robots
  compris, au moins 120 minutes après sa dernière activité, puis jusqu'à la purge suivante, sans
  borne si le trafic s'arrête (W5). Durée réelle à lire dans L2. Rattachement : aucun (comportement
  standard de Laravel).
- (4) **Cookie `Secure`, à vérifier.** `secure` est nul en prod (Q2) ; Symfony pose alors `Secure`
  sur le cookie seulement si la requête est vue en HTTPS (`isSecure()`, par l'en-tête
  `X-Forwarded-Proto`, que Laravel croit, `bootstrap/app.php` l. 23). nginx transmet celui que pose
  le proxy du serveur, hors dépôt. Supposé juste si ce proxy pose `https` ; sinon, le cookie de
  session (et `ma_visitor_id`, `favorites.md` Q2) partirait aussi en clair : défaut de sécurité
  faible. Question 2 du fichier de travail (règle 9).
  `grep -n -E "config\['secure'\]" $FW/Session/Middleware/StartSession.php` ;
  `grep -n -B2 -A4 'setSecureDefault' vendor/symfony/http-foundation/Response.php` ;
  `grep -n -E 'function isSecure|secureDefault' vendor/symfony/http-foundation/Cookie.php` ;
  `grep -n -E 'X_FORWARDED_PROTO|trustProxies|encryptCookies' bootstrap/app.php docker/nginx/nginx.prod.conf`
  ```
  230:                $config['secure'],
  300-        if ($request->isSecure()) {
  301-            foreach ($headers->getCookies() as $cookie) {
  302:                $cookie->setSecureDefault(true);
  29:    private bool $secureDefault = false;
  375:        return $this->secure ?? $this->secureDefault;
  docker/nginx/nginx.prod.conf:89:        fastcgi_param HTTP_X_FORWARDED_PROTO $http_x_forwarded_proto;
  bootstrap/app.php:23:        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
  bootstrap/app.php:25:        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
  ```

## Q9 — Conséquences

- Rien de visible : aucune page ne lit la table (Q4). `user_id` nul n'a aucun effet aujourd'hui :
  aucune fonction « sessions actives », et les favoris et recherches suivent le cookie
  `ma_visitor_id`, pas la session (`favorites.md`, ADR-002).
- Après 120 minutes d'inactivité, l'utilisateur est déconnecté sans retour possible par « se
  souvenir de moi » (W4) : comportement voulu par le code actuel.
- Si le cookie de session ne porte pas `Secure` (Q8 (4)), il peut circuler en clair sur une
  première requête `http://` (supposé).

## Mesures de prod manquantes

Requête proposée `complement-divers-laravel` (fichier de travail de la fusion, gardé hors dépôt) :

- L1 — comptes des sept tables et de `users`, heure, démarrage du serveur : tranche l'heure de la
  photo et ouvre chaque table avant L1b.
- L1b — création, dernière écriture depuis le démarrage du serveur : `update_time` récent si le
  pilote `database` écrit bien la table en prod (Q2, supposé).
- L1c — empreintes des colonnes et des index : schéma de prod égal à celui de la dev (Q1).
- L2, L2b, L2d — âges des lignes (moins de 120 minutes, 2 à 24 h, plus de 24 h), par jour et par
  heure : tranche la composition des 292 lignes (Q8 (2)) et la durée réelle de garde des données
  (Q8 (3)).
- L2c — nombre d'adresses par nombre de sessions, sans aucune adresse : tranche la sonde ou le robot
  sans cookie (Q8 (2)).
- L2, L2e — lignes avec `user_id`, agents automatisés, connectées ou non : tranche Q8 (1) si la
  mesure tourne pendant une session connectée (question 4 du fichier de travail).

## Mesures de production du 2026-10-26

Requête `database/audit/complement-divers-laravel.sql`, sortie
`database/audit/complement-divers-laravel-prod.txt`, lancée le 2026-10-26 à 08:27:34 UTC (09:27
Paris, un lundi), hors du créneau de son en-tête, avec l'accord de l'utilisateur. Règle 8 : seules
les pages écrivent `sessions` ; le site rendait des 502 du 2026-10-22 21:25:45 UTC au 2026-10-26
vers 08:18 UTC (panne, #304), puis de nouveau des pages.

- Schéma (L1c) : 6 colonnes, empreintes des colonnes et des index égales à la dev.
- Volume (L1, L2) : 282 sessions, aucune avec `user_id`, aucune connectée depuis moins de 120 min ;
  première activité le 2026-10-22 19:13:35, dernière le 2026-10-26 08:27:28 UTC ; 262 de plus de
  24 h, 20 de moins de 2 h. Toutes portent un agent d'automate, 280 viennent d'une même adresse et
  2 d'une autre (comptes seulement, aucune adresse ne sort).
- Par jour (L2b, L2d) : 262 du 2026-10-22 (avant la panne), 20 du 2026-10-26, toutes vers 08:00 UTC
  (après la réparation).
- Lecture : les sessions de prod sont celles d'un automate (sonde ou robot) qui visite sans cookie ;
  les 262 du 2026-10-22 n'ont pas été purgées, le nettoyage des sessions ne passant que pendant les
  requêtes, absentes pendant la panne (supposé, Q5). Aucune session d'un compte connecté n'est
  gardée à cette heure : l'utilisateur ne s'était pas connecté depuis la réparation (supposé).

## Réponses de l'utilisateur et vérifications du 2026-10-26

- Cookie de session de prod : `curl -s -o /dev/null -D - https://cimeo.sparken.fr/login`
  (2026-10-26 08:18:51 UTC) → `set-cookie: laravel-session=…; expires=…; Max-Age=7200; path=/; secure; httponly; samesite=lax`.
  Le cookie porte `Secure` et `HttpOnly` : pas de défaut de sécurité (Q8, question 2 tranchée).
- Réglages du serveur (`SESSION_*`, `QUEUE_CONNECTION`, `CACHE_STORE`, `MAIL_MAILER`) : « c'est
  possible » (règle 9) ; le nom du cookie montre qu'`APP_NAME` n'est pas réglé.
- Sonde extérieure : « il y a ce qu'il faut mais pas sûr que cela soit configuré ». Le serveur
  porte un conteneur `uptime-kuma` (`docker ps`, 2026-10-26 08:10 UTC) ; le site a rendu des erreurs
  502 du 2026-10-22 21:25:45 UTC au 2026-10-26 08:18 UTC (14876 refus de connexion dans le journal
  de nginx) sans que l'utilisateur en soit averti : la sonde ne surveille pas le site, ou n'alerte
  pas (supposé). Les 292 sessions anonymes du 2026-10-20 restent sans cause prouvée.

## Q10 — Aucun chantier

Aucun chantier ne s'impose. La table compte 282 lignes pour 0.20 Mo (`sed -n 2p database/audit/complement-divers-laravel-prod.txt` → `L1 282 …` ; `grep -n '^sessions' database/audit/mesures-prod-2026-10-20.txt` → `"lignes":292,"taille_mo":0.20`). Aucun code de l'application ne la lit (`git grep -n -e "table('sessions')" -e "sessions" -- app routes resources/js` → seulement l'option `--session-pause` d'`app/Console/Commands/EnrichBodaccInpiCommand.php:25`). Sa taille se borne d'elle-même par le trafic : à chaque requête web, la loterie tire 2 fois sur 100 (`config/session.php:117` → `'lottery' => [2, 100]` ; `vendor/laravel/framework/src/Illuminate/Session/Middleware/StartSession.php:189`) et efface alors toutes les lignes inactives depuis 120 minutes (`vendor/laravel/framework/src/Illuminate/Session/DatabaseSessionHandler.php:280`). Cette suppression filtre sur `last_activity`, indexée en dev (`information_schema.statistics`, relu le 2026-10-26 → `sessions_last_activity_index 1 last_activity`) comme en prod (empreinte d'index L1c `68e30846319ce4c025328fb9edaee0ef` en prod, la même recalculée en dev). Une purge planifiée ne servirait que pendant une panne, quand aucune ligne ne se crée non plus (#304 : aucune requête n'atteignait l'application). Changer de pilote toucherait `config/session.php:21` et l'environnement de prod, et déconnecterait l'utilisateur, sans gain. Si l'automate des 280 lignes est la sonde du serveur (doute 2), la pointer sur `/up`, qui ne passe pas par le groupe `web` (`database/audit/preuves/sessions.md`, Q3 : `GET|HEAD up … (aucun intergiciel)`), éviterait environ 2 lignes par minute, avec leur adresse et leur agent : réglage du serveur, hors B1.


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **La cause « sessions d'un automate » est étendue aux 292 lignes du 2026-10-20, que les preuves laissent sans cause prouvée.**
   - Fiche : « `user_id` vide parce que les sessions de prod sont celles d'un automate qui visite sans cookie », au présent, sous un volume du 2026-10-20 (292 lignes).
   - Juste : prouvé pour les 282 lignes du 2026-10-26 (L2e). Supposé pour les 292 du 2026-10-20 : même débit d'environ 2 lignes par minute (120 × 2 + 49 ≈ 289, calcul de Q8 (2) des preuves). Que `user_id` soit vide se prouve, lui, par le code pour les deux photos : aucune session connectée n'était vivante, ni morte et pas encore purgée. Texte proposé : « le 2026-10-26, les 282 sessions viennent d'automates qui visitent sans cookie (supposé le 2026-10-20 : même débit) ».
   - Preuve : `sed -n 490p database/audit/preuves/sessions.md` → « Les 292 sessions anonymes du 2026-10-20 restent sans cause prouvée. » ; `sed -n 31p database/audit/complement-divers-laravel-prod.txt` → `L2e 0 1 282`.

2. **« une session connectée perd sa ligne […] après 120 minutes » : la ligne reste jusqu'à une purge.**
   - Fiche : « et qu'une session connectée perd sa ligne à la déconnexion ou après 120 minutes ».
   - Juste : à la déconnexion, la ligne est supprimée. Après 120 minutes d'inactivité, elle reste, `user_id` compris, jusqu'au prochain tirage gagnant de la loterie (une requête web sur 50 en moyenne, aucune pendant une panne), ou jusqu'au retour du même navigateur, qui la réécrit anonyme. Une session connectée le 2026-10-22 au soir serait donc restée en base pendant toute la panne, avec son `user_id`. L2 n'en compte aucune, ni aucune ligne de navigateur : personne n'a visité Cimeo depuis un navigateur ce soir-là entre 19:13 et 21:25 UTC (déduit : L2e ne compte que des automates).
   - Preuve : `sed -n '94,103p;118,124p' vendor/laravel/framework/src/Illuminate/Session/DatabaseSessionHandler.php` → `if ($this->expired($session)) { $this->exists = true; return ''; }` · `$session->last_activity < Carbon::now()->subMinutes($this->minutes)->getTimestamp();`. `sed -n '276,282p'` du même fichier → `return $this->getQuery()->where('last_activity', '<=', $this->currentTime() - $lifetime)->delete();`. `grep -n -E "collectGarbage|configHitsLottery|random_int|->gc\(" vendor/laravel/framework/src/Illuminate/Session/Middleware/StartSession.php` → `176: if ($this->configHitsLottery($config)) {` · `177: $session->getHandler()->gc($this->getSessionLifetimeInSeconds());` · `189: return random_int(1, $config['lottery'][1]) <= $config['lottery'][0];`. `sed -n 21p database/audit/complement-divers-laravel-prod.txt` → `L2 282 0 0 0 2026-10-22 19:13:35 2026-10-26 08:27:28 20 0 262 2 2 0 282`.

3. **Les 262 lignes du 2026-10-22 : « faute de requêtes » se prouve par #304, mais ne suffit pas.**
   - Fiche : « les 262 sessions du 2026-10-22 n'ont pas été purgées faute de requêtes pendant la panne du site (supposé) ».
   - Juste : pendant la panne, aucune requête n'atteignait PHP : nginx visait l'ancienne adresse d'`app`, reprise par le conteneur `queue` (#304, cause établie). La purge, qui ne tourne que dans une requête web, ne pouvait pas passer : ce point n'est plus supposé. Mais les 262 lignes ont aussi survécu aux requêtes qui ont suivi la réparation (vers 08:18 UTC) : au moins 20 jusqu'à la mesure de 08:27:34 UTC, chacune avec 2 chances sur 100 d'effacer d'un coup toutes les lignes de plus de 120 minutes. Probabilité qu'aucune ne tire : 0.98^20 ≈ 0.67 au plus. Texte proposé : « […] pas purgées : aucune requête n'atteignait l'application pendant la panne (#304), puis aucune des 20 requêtes suivantes n'a tiré la loterie (deux chances sur trois) ».
   - Preuve : `gh issue view 304` → « nginx, démarré à 21:17:38, visait toujours l'ancienne (`fastcgi://…:9000`), prise depuis par `laravel-inertia-queue-prod` : 14876 erreurs […] » et « Réparée le 2026-10-26 par `docker restart laravel-inertia-nginx-prod` ». `sed -n 24p database/audit/complement-divers-laravel-prod.txt` → `L2b 2026-10-26 20 0`. Loterie : `StartSession.php:189` (erreur 2). `awk 'BEGIN { printf "%.3f\n", 0.98^20 }'` → `0.668`.

4. **(forme) Le renvoi aux preuves mène à un Q8 resté « à vérifier ».**
   - Fiche : « Cookie de session avec `Secure` et `HttpOnly` (vérifié le 2026-10-26). […] — preuves §Q8, §Mesures de production du 2026-10-26 ».
   - Juste : la vérification du cookie et la sonde sont dans la section « Réponses de l'utilisateur et vérifications du 2026-10-26 », absente du renvoi. Et Q8 (4) dit toujours « Cookie `Secure`, à vérifier », comme Q9 : à mettre à jour par un renvoi à la l. 481.
   - Preuve : `grep -n "^## " database/audit/preuves/sessions.md` → `348:## Q8 — Fiabilité` · `459:## Mesures de production du 2026-10-26` · `479:## Réponses de l'utilisateur et vérifications du 2026-10-26`. `sed -n '410p;439,440p;481,482p' database/audit/preuves/sessions.md` → « (4) **Cookie `Secure`, à vérifier.** » · « Si le cookie de session ne porte pas `Secure` (Q8 (4)), il peut circuler en clair […] (supposé). » · « Cookie de session de prod : `curl -s -o /dev/null -D - https://cimeo.sparken.fr/login` (2026-10-26 08:18:51 UTC) → `set-cookie: laravel-session=…; … secure; httponly; samesite=lax` ».


### Doutes

1. **Les 2 lignes de la seconde adresse sont sans doute les vérifications de l'audit.** Juste après la réparation, #304 et les preuves décrivent un `curl` de `/` (rendu `302`) puis de `/login` (`200`, en-tête du cookie lu à 08:18:51 UTC) : deux requêtes sans cookie, donc deux lignes, d'un agent `curl` que le motif de L2 range parmi les automates. L2c compte justement 2 sessions pour une seconde adresse, et L2 deux agents distincts. Supposé (aucune adresse ne sort) ; si c'est juste, l'automate fait 280 lignes, dont 18 en 9 minutes après la réparation, et la mesure compte ses propres requêtes. Commandes : `sed -n '21p;26,27p' database/audit/complement-divers-laravel-prod.txt` → `L2 … 2 2 0 282` (adresses et agents distincts) · `L2c 280 1` · `L2c 2 1` ; `sed -n 481,482p database/audit/preuves/sessions.md` ; `gh issue view 304` → « (même commande → `302`, puis `200` sur `/login`) » ; `sed -n 64p database/audit/complement-divers-laravel.sql` → motif `…|curl|…|monitor|uptime|…`.

2. **Qui est l'automate des 280 lignes : à demander, pas à mesurer.** Le motif de L2 range parmi les automates tout agent qui contient `uptime` ou `monitor` (`complement-divers-laravel.sql` l. 64). Si les 280 lignes viennent de la sonde `uptime-kuma` du serveur (environ 2 lignes par minute : `/`, puis `/login` après la redirection), la sonde surveillait déjà le site le 2026-10-22, a vu les 502, et seule l'alerte manque. Sinon, elle ne surveille pas le site. La réponse change ce que l'utilisateur doit régler (#304, « Hors périmètre ») : question à lui poser (règle 9), en regardant les moniteurs d'`uptime-kuma`.

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### sessions$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Fiabilité : la cause « automate » ne vaut que pour les 282 lignes du 2026-10-26).
2. Corrigée dans la fiche (Fiabilité : la ligne reste jusqu'à la purge par loterie).
3. Corrigée dans la fiche (Fiabilité : panne et loterie, supposé).
4. Corrigée dans la fiche (Fiabilité : question 2 tranchée, cookie `Secure` vérifié le 2026-10-26, section des réponses).

## Vérifications de la fusion (2026-10-25)

Chaque commande du relevé qui porte un chiffre, un numéro de ligne ou une cause a été rejouée, de
15:19 à 16:10 UTC ; les sorties sont aux questions citées.

1. Q1 — colonnes, index, absence de clé étrangère, interclassement, date de recréation
   (2026-08-17 15:08:12) et `update_time` nul : identiques à 15:20. Migration du premier commit,
   jamais modifiée ; 10 lignes de gardes dans 8 migrations d'autres tables : identiques.
2. Q1, Q7 — `$R` l. 32 (292 lignes, `user_id` 0) et la ligne `users` (1 compte, `remember_token` 0,
   créé le 2026-03-13 11:59:43) : identiques ; `user_id` 0 veut bien dire 292 valeurs nulles
   (`COUNT(<colonne>)` pour un entier, `mesures-base.sql` l. 47-58, lu).
3. Q2, Q3 — lignes du framework (`DatabaseSessionHandler` 98, 122, 134-141, 185, 206-207, 220,
   233-234, 258, 268, 280 ; `StartSession` 114, 118, 129, 177, 189, 230 ; `SessionManager` 94 ;
   `Application` 1641 ; `AuthServiceProvider` 39 ; pile `web` l. 488 ; `Store` 605-639 ; Fortify
   102, 105-106 et 37) : identiques en 12.70.1. Précisé : `user_agent` coupé à 500 caractères,
   chaîne vide sans en-tête (l. 258).
4. Q2 — `config/session.php` (l. 21, 35, 50, 89, 117, 130-133, 172), historique des cinq fichiers de
   configuration, `config:show session` de dev, variables absentes des fichiers compose et de leur
   historique, `.dockerignore` d'aujourd'hui et de `685b7c7` : identiques. `deploy.sh` relu avec
   l'outil Read : l. 132, 143, 144, 159-161, 163, 168, 202 conformes.
5. Q3 — routes de paquets (9), intergiciels de `login`, `logout`, `user/confirm-password`, `/up` et
   `storage/{path}`, sonde de nginx toutes les 30 s (`docker-compose.prod.yml` l. 204-206) :
   identiques. Précisé : les 74 routes de l'application passent toutes par `web` et `auth`.
6. Q8 (1) — **corrigé** : le relevé disait « toute route `/api/*` [passe] par `throttle:60,1` ». 24 des
   74 routes de l'application portent une limite (10, 20, 30 ou 60 appels par minute), dont 23 des 41
   routes `/api` ; 18 routes `/api` n'en ont pas. La conclusion tient : toute route limitée, et tout
   `POST /login`, écrit une clé `…:timer`.
7. Q8 (1) — **précisé**, par le code : la clé `…:timer` de `throttle:login` survit à la connexion
   réussie (Fortify efface la clé de son limiteur, `email|adresse`, pas celle de l'intergiciel,
   hachée md5) ; aucune purge d'ensemble des clés expirées dans le magasin `database`
   (`forgetManyIfExpired()` par clé, `flush()` pour tout) ; `optimize:clear` lance bien `cache:clear`.
8. Q7, Q8 (1) — **précisé** : l'heure de la photo de `$R`, « au plus tard 10:16 Paris » dans le
   relevé, est bornée par le bas : entre 08:08:11 et 08:16:43 UTC (10:08 à 10:16 Paris), une seule
   instruction pour toutes les tables.
9. Q7 — comptes de dev rejoués à 15:24:39 : identiques (3 lignes, 2 avec `user_id`, 2 comptes,
   mêmes dates, 3 lignes de plus de 120 minutes ; 1 agent automatisé, 2 connectées).
10. Q6 — dates de `ed7b8e0` (2026-03-13 10:24:31 UTC), routes sans `auth` avant lui, quatre
    fonctions Fortify actives avant lui, pages de connexion supprimées le 2025-11-30 ; versions
    12.39.0 puis 12.70.1 à `7b937de`, Fortify 1.32.0 inchangé : identiques.
11. Q8 (4) — lignes de `StartSession` (230), Symfony (`Response` 300-302, `Cookie` 29, 375),
    `nginx.prod.conf` l. 89 et `bootstrap/app.php` l. 23 : identiques.
