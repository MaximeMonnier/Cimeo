# users

Preuves fusionnées des relevés A et B (#291, étape 3 de `database/audit/METHODE.md`), 2026-10-25.
Sources : relevé A (requêtes de dev du 2026-10-25 de 10:41 à 11:11 UTC, citations revérifiées vers
13:45 UTC) et relevé B (10:44 à 11:14 UTC, relecture achevée à 13:49 UTC), gardés hors dépôt ;
fusion : chaque écart tranché par une commande lancée de 15:15 à 16:05 UTC, puis de 18:40 à 18:55
UTC après une coupure, heure donnée avec chaque
extrait (« A », « B » : citation du relevé, commande et sortie reprises telles quelles). `$DB` =
`{ echo 'SET SESSION max_execution_time = 300000; SET SESSION TRANSACTION READ ONLY; SET time_zone = "+00:00"; SET SESSION information_schema_stats_expiry = 0;'; cat; } | docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; une requête s'écrit
`echo "…" | $DB`. Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`,
2026-10-20 à 08:16 UTC), seule mesure de prod qui lise la table. Heures en UTC, sauf « Paris » ;
l'application tourne en UTC (`config/app.php:68`). Un chiffre de dev est marqué « dev » ; la dev a
été restaurée depuis la prod le 2026-08-17 vers 15:00 UTC (`bodacc_scan_jobs.md`, Q7). Données
personnelles : comptes et dates seulement ; aucune adresse, aucun nom, aucun hachage, aucun jeton ne
sort ici, et le mot de passe du seeder n'est pas recopié. Commandes lancées depuis la racine du
dépôt.

## Q1 — Schéma

- 11 colonnes : `name`, `email`, `password` obligatoires ; `email_verified_at`, `two_factor_secret`
  (`text`), `two_factor_recovery_codes` (`text`), `two_factor_confirmed_at`, `remember_token`
  (`varchar(100)`), `created_at`, `updated_at` nullables ; aucune valeur par défaut. Index : clé
  primaire `id`, unique `users_email_unique`. Aucune clé étrangère, ni vers ni depuis la table :
  `sessions.user_id` est un `foreignId` sans contrainte. Compteur 19, table recréée par la
  restauration de dev le 2026-08-17 à 15:12:00 (dev).
  Requête de mesure regroupée (TS1 à TS3), lancée sur dev (fusion, 15:47) ;
  `echo "SELECT constraint_name, table_name, referenced_table_name FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() AND referenced_table_name = 'users';" | $DB` (A, extrait de sa requête) ;
  `sed -n 32p database/migrations/0001_01_01_000000_create_users_table.php` (A et B)
  ```
  TS1	users	id bigint unsigned NN | name varchar(255) NN | email varchar(255) NN | email_verified_at timestamp | password varchar(255) NN | two_factor_secret text | two_factor_recovery_codes text | two_factor_confirmed_at timestamp | remember_token varchar(100) | created_at timestamp | updated_at timestamp
  TS2	users	PRIMARY	0	id · TS2	users	users_email_unique	0	email
  TS3	users	2	16384	16384	0	19	2026-08-17 15:12:00
  (aucune contrainte)
  $table->foreignId('user_id')->nullable()->index();
  ```
- Deux migrations, toutes deux du premier commit `7de3b2a` (2025-11-25), lot 1 en dev, jamais
  modifiées : création (avec `password_reset_tokens` et `sessions`) et ajout des trois colonnes de
  double authentification.
  `git log --follow --format='%h %ad %s' --date=short -- database/migrations/0001_01_01_000000_create_users_table.php` ;
  `git log --follow --format='%h %ad %s' --date=short -- database/migrations/2025_08_26_100418_add_two_factor_columns_to_users_table.php` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration LIKE '%users%' OR migration LIKE '%cache%' OR migration LIKE '%cron_runs%' ORDER BY id;" | $DB` (B)
  ```
  7de3b2a 2025-11-25 first
  7de3b2a 2025-11-25 first
  0001_01_01_000000_create_users_table	1
  2025_08_26_100418_add_two_factor_columns_to_users_table	1
  ```
- Prod : mêmes 11 colonnes, dans le même ordre ; index et compteur non mesurés (TS1 à TS3).
  `grep -n '^users' $R | cut -c1-260` (B)
  ```
  36:users	{"lignes":1,"taille_mo":0.03,"colonnes":{"id":1,"name":1,"email":1,"email_verified_at":0,"password":1,"two_factor_secret":0,"two_factor_recovery_codes":0,"two_factor_confirmed_at":0,"remember_token":0,"created_at":1,"updated_at":1},…
  ```

## Q2 — Modèle

- `app/Models/User.php` : `Authenticatable`, traits `HasFactory`, `Notifiable`,
  `TwoFactorAuthenticatable` ; `$fillable` = `name`, `email`, `password` ; `$hidden` = `password`,
  `two_factor_secret`, `two_factor_recovery_codes`, `remember_token` ; casts `email_verified_at` et
  `two_factor_confirmed_at` en `datetime`, `password` en `hashed`. N'implémente pas `MustVerifyEmail`
  (import commenté) ; aucune relation (ni favoris ni recherches : ADR-002 de `DECISIONS.md`), ni
  scope, ni soft delete. Aucun écart avec le schéma.
  `grep -n -E 'MustVerifyEmail|class User|use HasFactory|fillable|hidden|=>' app/Models/User.php` (B)
  ```
  5:// use Illuminate\Contracts\Auth\MustVerifyEmail;
  11:class User extends Authenticatable · 14:    use HasFactory, Notifiable, TwoFactorAuthenticatable;
  21:    protected $fillable = [   (22-24 : 'name', 'email', 'password') · 32:    protected $hidden = [   (33-36 : 'password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token')
  47:            'email_verified_at' => 'datetime', · 48:            'password' => 'hashed', · 49:            'two_factor_confirmed_at' => 'datetime',
  ```

## Q3 — Écrivains

Inventaire : `git grep -n -E "User::|App\\\\Models\\\\User|->user\(\)->(update|save|delete|fill|forceFill)|forceFill\(|DB::table\('users'\)|'users'" -- app routes bootstrap config database/seeders database/factories | grep -v -E '^\S+:[0-9]+:\s*(//|\*)' | cut -c1-180`
(A : `CreateNewUser.php:33`, `ResetUserPassword.php:24`, `PasswordController.php:32`,
`ProfileController.php:32, 38`, `ProfileUpdateRequest.php:28`, `config/auth.php`,
`config/fortify.php:31`, `DatabaseSeeder.php:16`).

- Inscription, réinitialisation du mot de passe, vérification de l'adresse et double
  authentification sont coupées depuis `ed7b8e0` (2026-03-13) et leurs routes n'existent pas : ne
  restent de Fortify que la connexion, la déconnexion et la confirmation du mot de passe.
  `configureActions()` est vide : `CreateNewUser` et `ResetUserPassword` sont injoignables, et les
  colonnes de double authentification n'ont aucun écrivain.
  `sed -n 146,152p config/fortify.php` (B) ; `sed -n 36,40p app/Providers/FortifyServiceProvider.php` ;
  `docker compose exec -T app php artisan route:list --path=log` ; `… --path=user` ; `… --path=password` ; `… --path=register` ; `… --path=two-factor` ; `… --path=verif` (fusion, 15:42-15:43)
  ```
  // Inscription désactivée — comptes créés manuellement via artisan
  // Features::registration(),   // Features::resetPasswords(),   // Features::emailVerification(),   // Features::twoFactorAuthentication([…]),
  private function configureActions(): void { // }
  GET|HEAD login · POST login · POST logout   (Showing [3] routes)
  GET|HEAD user/confirm-password · POST user/confirm-password · GET|HEAD user/confirmed-password-status   (Showing [3] routes)
  PUT password (Settings\PasswordController@update) · les trois routes user/confirm…   (Showing [4] routes)
  ERROR  Your application doesn't have any routes matching the given criteria.   (register, two-factor, verif)
  ```
- W1 — `PATCH /profile` (`ProfileController::update`, formulaire de `/profile`, groupe `auth`) :
  `name`, `email` ; un changement d'adresse remet `email_verified_at` à vide ; `updated_at`.
  W2 — `PUT /password` (`PasswordController::update`, même page) : `password`, haché par le cast,
  mot de passe actuel exigé ; `updated_at`.
  `sed -n 62,64p routes/web.php` ; `sed -n '30,38p' app/Http/Controllers/Settings/ProfileController.php` ; `sed -n 25,35p app/Http/Controllers/Settings/PasswordController.php` (B)
  ```
  Route::get('/profile', …edit) · Route::patch('/profile', …update) · Route::put('/password', [PasswordController::class, 'update'])
  $request->user()->fill($request->validated()); if ($request->user()->isDirty('email')) { $request->user()->email_verified_at = null; } $request->user()->save();
  'current_password' => ['required', 'current_password'], … $request->user()->update([ 'password' => $validated['password'], ]);
  ```
- W3 — garde de session, à la connexion (`POST /login`) : `remember_token` n'est écrit qu'avec « se
  souvenir de moi », et le formulaire envoie toujours `remember: false`, sans case pour le changer ;
  à la déconnexion, le jeton n'est renouvelé que s'il existe : jamais écrit. Le garde peut aussi
  réécrire `password` si le coût du hachage change (`rehash_on_login`, vrai par défaut, le projet
  n'ayant pas de `config/hashing.php`) ; supposé non déclenché : hachages de dev en bcrypt de coût
  12, le coût par défaut.
  `grep -n -E 'remember|post\(|checkbox|Checkbox' resources/js/pages/auth/login.tsx` (B) ;
  `grep -n -A6 'public function logout()' vendor/laravel/framework/src/Illuminate/Auth/SessionGuard.php | grep -n -E 'RememberToken|cycleRememberToken|logout'` ;
  `git grep -n -E "rehash_on_login|'rounds' =>" -- config` ; `grep -n -E "rehash_on_login|'rounds' =>" vendor/laravel/framework/config/hashing.php` (fusion, 15:44)
  ```
  11:    remember: boolean;   18:        remember: false,   24:        post('/login');
  672-        if (! is_null($this->user) && ! empty($user->getRememberToken())) {
  (aucune sortie)
  32:        'rounds' => env('BCRYPT_ROUNDS', 12),   66:    'rehash_on_login' => true,
  ```
- W4 — `DatabaseSeeder` (`db:seed`) : `firstOrCreate` d'un compte de test sur une adresse d'exemple,
  avec un nom, un mot de passe littéral écrit en clair dans le dépôt
  (`database/seeders/DatabaseSeeder.php:20`, valeur non recopiée) et `email_verified_at = now()`. Les
  seeders tournent sans protection d'affectation (`Model::unguarded`) : `email_verified_at`, hors de
  `$fillable`, est bien écrit. Seules mentions d'un `db:seed` dans le dépôt : la fiche de test au
  navigateur (`.claude/skills/tester-navigateur/SKILL.md:21`, en dev) et le commentaire de
  `DevDataSeeder` ; `deploy.sh` ne le lance pas (étapes 5 à 7 : `migrate`, `storage:link`,
  `optimize:clear` et caches ; lecture par l'outil Read). W5 — `UserFactory` (tests, base de test).
  `grep -n -E "'(password|email|name|email_verified_at)' =>|firstOrCreate|factory" database/seeders/DatabaseSeeder.php | sed -E "s/=> '[^']*'/=> '…'/g"` ;
  `grep -c -E "'email' => '[^']*@(example\.(com|org|net)|test|localhost)[^']*'" database/seeders/DatabaseSeeder.php` ;
  `grep -n -B2 -A4 'unguarded' vendor/laravel/framework/src/Illuminate/Database/Console/Seeds/SeedCommand.php | head -12` ;
  `git grep -n -E 'db:seed|--seed' -- . ':!database/audit' ':!vendor' | cut -c1-140` (fusion, 15:42-15:45)
  ```
  16:        User::firstOrCreate( · 17:            ['email' => '…'], · 19:                'name' => '…', · 20:                'password' => '…', · 21:                'email_verified_at' => now(),
  1
  70:        Model::unguarded(function () { · 71:            $this->getSeeder()->__invoke();
  .claude/skills/tester-navigateur/SKILL.md:21:  Absent en base → `docker compose exec -T app php artisan db:seed --class=DatabaseSeeder`.
  database/seeders/DevDataSeeder.php:21: * Usage : php artisan db:seed --class=DevDataSeeder
  ```
- Code mort, qui écrirait `users` mais qu'aucune route n'atteint : `ProfileController::destroy`
  (suppression du compte), `PasswordController::edit`, `TwoFactorAuthenticationController::show`.
  `git grep -n -E "public function (destroy|edit|update|store|show)\(" -- app/Http/Controllers/Settings | cut -c1-140` ;
  `git grep -n -E "ProfileController|PasswordController|TwoFactorAuthenticationController" -- routes | cut -c1-140` (fusion, 16:01)
  ```
  PasswordController.php:17: edit · :25: update · ProfileController.php:19: edit · :30: update · :46: destroy · TwoFactorAuthenticationController.php:28: show
  routes/web.php:62: …ProfileController::class, 'edit' · :63: …'update' · :64: PasswordController::class, 'update'   (rien d'autre)
  ```
- Création du compte de prod : chemin inconnu. Aucune commande artisan ne crée de compte, malgré
  le commentaire « comptes créés manuellement via artisan » de `config/fortify.php:147` ; le seeder
  aurait posé `email_verified_at`, vide en prod (Q7) ; avant le 2026-03-13, il n'y avait ni page de
  connexion ni groupe `auth`. Supposé : création à la main (`tinker`) après le déploiement de la
  connexion. Question à l'utilisateur.
  `git grep -n -i -E "signature = '[^']*(user|compte|account)|User::(create|firstOrCreate|updateOrCreate|forceCreate)" -- app/Console routes/console.php` (fusion, 16:01) ;
  `git show 'ed7b8e0^:routes/web.php' | grep -n -E "middleware\('auth'|auth"` ; `git ls-tree -r --name-only 'ed7b8e0^' -- resources/js/pages | grep -i -E 'auth|login|register|settings'` (B)
  ```
  app/Console/Commands/ImportInpiComptesCommand.php:13:    protected $signature = 'inpi:import-comptes   (aucune commande de compte)
  (vide)
  (vide)
  ```

## Q4 — Lecteurs

- L1 — garde de session : toutes les routes de `routes/web.php` sont sous `auth` ; chaque requête
  relit le compte de la session. L2 — connexion Fortify : lecture par adresse (`username` =
  `email`, adresses mises en minuscules). L3 — `HandleInertiaRequests::share` : prop `auth.user` sur
  chaque page, soit les attributs non cachés (id, nom, adresse, dates), affichés dans la barre
  latérale par `UserCard` (initiales, nom et adresse) et `CompactUserAvatar` (initiales, nom en
  titre), et préremplis dans `settings/profile.tsx`. L4 — règle d'unicité de l'adresse
  (`ProfileUpdateRequest.php:28`). Aucune page Admin, aucun cache, aucun export, aucun score ne lit
  la table.
  `sed -n 14p routes/web.php` ; `sed -n 43,47p app/Http/Middleware/HandleInertiaRequests.php` (B) ;
  `grep -n -E "'username' =>|'lowercase_usernames' =>|'home' =>|'limiters' =>|'login' =>" config/fortify.php` ;
  `grep -n -E "auth\??\.user|user\??\.(name|email)|UserCard|CompactUserAvatar|function UserCard|function CompactUserAvatar" resources/js/layouts/app-sidebar-layout.tsx | cut -c1-160` (fusion, 15:44-16:02) ;
  `git grep -n -i -E "'users'|FROM users" -- app/Services/AdminStatusService.php app/Http/Controllers app/Repository` (B)
  ```
  Route::middleware('auth')->group(function () {
  'name' => config('app.name'), 'quote' => […], 'auth' => [ 'user' => $request->user(), ],
  48:    'username' => 'email', · 63:    'lowercase_usernames' => true, · 76:    'home' => '/', · 117: 'limiters' => [ · 118: 'login' => 'login',
  434:function UserCard() { · 440: const initials = getInitials(user.name); · 450: {user.name} · 453: {user.email}
  480:function CompactUserAvatar({ open }: { open: boolean }) { · 482: … getInitials(auth.user.name) … · 494: title={auth?.user?.name}
  (vide)
  ```
- `sessions.user_id` : le gestionnaire de sessions en base l'écrit pour une session connectée
  (`DatabaseSessionHandler.php:204-220`) ; dev : 2 sessions sur 3 le portent ; prod, 2026-10-20 :
  aucune des 292 (Q7). Le limiteur de connexion de Fortify range l'adresse saisie et l'IP dans le
  cache (`cache.md`, Q3).
  `grep -n -E "Guard::class|function addUserInformation|function userId|user_id" vendor/laravel/framework/src/Illuminate/Session/DatabaseSessionHandler.php | cut -c1-150` (A) ;
  `echo "SELECT COUNT(*) sessions, SUM(user_id IS NOT NULL) avec_utilisateur, COUNT(DISTINCT user_id) utilisateurs, FROM_UNIXTIME(MIN(last_activity)), FROM_UNIXTIME(MAX(last_activity)) FROM sessions;" | $DB` (B)
  ```
  204: protected function addUserInformation(&$payload) · 206: if ($this->container->bound(Guard::class)) { · 207: $payload['user_id'] = $this->userId(); · 218: protected function userId()
  3	2	2	2026-10-09 08:33:51	2026-10-13 09:38:41
  ```
- Tests : 12 fichiers créent des comptes (base de test, `tests/CLAUDE.md` §1) ; les tests des
  fonctions coupées (inscription, réinitialisation, vérification d'adresse) se sautent quand leur
  route manque.
  `git grep -l -E "User::factory|App\\\\Models\\\\User|actingAs" -- tests | wc -l` (A) ;
  `grep -n -A6 'function skipSiRouteAbsente' tests/Support/FortifyDesactive.php` ; `git grep -l 'FortifyDesactive::skipSiRouteAbsente' -- tests` (fusion, 15:45)
  ```
  12
  19:    public static function skipSiRouteAbsente(string ...$routes): void · 21: $absentes = array_values(array_filter($routes, fn (string $r) => ! Route::has($r)));
  tests/Feature/Auth/EmailVerificationTest.php · PasswordResetTest.php · RegistrationTest.php · VerificationNotificationTest.php · tests/Feature/Settings/PasswordUpdateTest.php · ProfileUpdateTest.php
  ```

## Q5 — Fraîcheur

- Aucun cron, aucun cache de la table. Lue à chaque requête ; écrite seulement par W1 et W2 (W3
  n'écrit jamais, Q3).

## Q6 — Historique

- Avant le 2026-03-13, aucune page de connexion ni groupe `auth`. Le 2026-03-13 : connexion et
  coupure des fonctions de Fortify à 10:24:31 (`ed7b8e0`), page et routes de profil à 10:30:06
  (`d1fa670`) ; le compte de prod date de 11:59:43 le même jour (Q7), 1 h 35 après la connexion
  (lien supposé). Ce déploiement n'a pas de repère : les repères automatiques commencent le
  2026-03-25 (`v0.2.0`). Seeder inchangé depuis le premier commit, hormis la ligne de fabrique
  commentée et une ligne vide retirées le 2026-05-02 (`49879eb`) : la ligne du mot de passe, 22 dans
  `first`, est la 20 depuis.
  `git log --diff-filter=A --format='%h %ad %s' --date=short -- resources/js/pages/settings/profile.tsx resources/js/pages/auth/login.tsx` ;
  `git log -1 --format='%h %ad %s' --date=iso d1fa670` ; `git log -1 --format='%h %ad %s' --date=iso ed7b8e0` (A et B) ;
  `git log --format='%h %ad %s' --date=short -- database/seeders/DatabaseSeeder.php` ;
  `git show 49879eb --format= -- database/seeders/DatabaseSeeder.php | grep -E '^[-+]' | sed -E "s/'[^']*'/'…'/g"` ;
  `git for-each-ref --format='%(refname:short) %(*objectname:short) %(taggerdate:iso) %(contents:subject)' refs/tags` (fusion, 15:42-15:45, extrait) ;
  `git show 7de3b2a:database/seeders/DatabaseSeeder.php | grep -n -E "User::factory|firstOrCreate|email_verified_at|'password'|->create\(" | sed -E "s/=> '[^']*'/=> '…'/g"` (A)
  ```
  d1fa670 2026-03-13 page de profile · ed7b8e0 2026-03-13 ajoute du login
  d1fa670 2026-03-13 11:30:06 +0100 page de profile · ed7b8e0 2026-03-13 11:24:31 +0100 ajoute du login
  49879eb 2026-05-02 features: maj des pages avec nouvelles donnes et ajout de seedere · 7de3b2a 2025-11-25 first
  -        // User::factory(10)->create();
  -
  v0.0.1-mvp 4ac6769 2026-03-18 15:35:21 +0100 … · v0.2.0 d596d4c 2026-03-25 22:23:32 +0000 Release v0.2.0 - deploy automatique
  16: // User::factory(10)->create(); · 18: User::firstOrCreate( · 22: 'password' => '…', · 23: 'email_verified_at' => now(),
  ```

## Q7 — Mesures de prod

- Prod, 2026-10-20 : 1 compte, 0.03 Mo ; remplis : id, nom, adresse, mot de passe, `created_at`,
  `updated_at` ; vides : `email_verified_at`, les trois colonnes de double authentification,
  `remember_token`. `created_at` = `updated_at` = 2026-03-13 11:59:43 : jamais modifié.
  `grep -n '^users' $R | grep -o -E '"dates":.*'` (B)
  ```
  "dates":{"email_verified_at":[null,null],"two_factor_confirmed_at":[null,null],"created_at":["2026-03-13 11:59:43","2026-03-13 11:59:43"],"updated_at":["2026-03-13 11:59:43","2026-03-13 11:59:43"]}
  ```
- Prod, même mesure : 292 sessions, aucune avec `user_id` : aucune session connectée en base à
  08:08 UTC (supposé : sessions anonymes, celles du compte expirées et purgées).
  `grep -n -E '^(cron_runs|users|cache|cache_locks|sessions)\s' $R | cut -c1-200` (fusion, 15:52, ligne 32)
  ```
  32:sessions	{"lignes":292,"taille_mo":0.20,"colonnes":{"id":292,"user_id":0,"ip_address":292,"user_agent":292,"payload":292,"last_activity":292},"dates":{}}
  ```
- Dev : 2 comptes, ids 1 et 18, compteur 19, table recréée le 2026-08-17 à 15:12:00. L'id 1 a la
  date de création du compte de prod, à la seconde : copie de la prod (supposé), non vérifié,
  modifié en dev le 2026-08-18 à 18:35:50. L'id 18 est le compte du seeder : son adresse est celle du
  seeder (comparée sans être affichée), créé et vérifié le 2026-09-22 à 06:11:39, sans jeton ni
  double authentification (supposé : lancé par la fiche de test au navigateur, Q3). Ids 2 à 17
  absents : cause inconnue (dev seulement). Les deux hachages sont en bcrypt de coût 12.
  `echo "SELECT id, created_at, updated_at, email_verified_at IS NOT NULL verifie, email_verified_at, password LIKE '\$2y\$12\$%' bcrypt_cout_12, CHAR_LENGTH(password) longueur_hachage FROM users ORDER BY id;" | $DB` (A) ;
  `sed -n "s/.*'email' => '\([^']*\)'.*/SET SESSION max_execution_time = 300000; SET SESSION TRANSACTION READ ONLY; SELECT id, email = '\1' AS adresse_du_seeder, created_at, email_verified_at IS NOT NULL AS verifie FROM users ORDER BY id;/p" database/seeders/DatabaseSeeder.php | docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
  (fusion, 15:42 : la requête est fabriquée depuis le seeder, l'adresse n'apparaît ni dans la commande ni dans la sortie) ;
  requête de mesure regroupée, ligne TU1 (fusion, 15:47)
  ```
  1	2026-03-13 11:59:43	2026-08-18 18:35:50	0	NULL	1	60
  18	2026-09-22 06:11:39	2026-09-22 06:11:39	1	2026-09-22 06:11:39	1	60
  1	0	2026-03-13 11:59:43	0
  18	1	2026-09-22 06:11:39	1
  TU1	2	1	18	2	1	0	0	0	2026-03-13 11:59:43	2026-09-22 06:11:39	2026-09-22 06:11:39	1
  ```
- Non mesurés en prod : compteur et ids (comptes créés puis supprimés ?), algorithme et coût du
  hachage, modifications depuis le 2026-10-20 : TU1, TS3.

## Q8 — Fiabilité

- Aucune valeur fausse. Chaque colonne vide a sa cause, par construction : `email_verified_at`,
  aucun écrivain en prod depuis le 2026-03-13 (vérification coupée, modèle sans `MustVerifyEmail`,
  seeder jamais passé en prod) ; double authentification, fonction coupée et sans route ;
  `remember_token`, formulaire toujours à `remember: false` (Q3).
- Le compte de prod n'a jamais été modifié (`updated_at` = `created_at`, Q7) : ni nom, ni adresse,
  ni mot de passe changés, ni hachage refait depuis le 2026-03-13 (supposé : W1, W2 et le
  rehachage avancent `updated_at`).
- Il ne vient pas du seeder (déduit : le seeder pose toujours `email_verified_at`, vide en prod, et
  la ligne n'a jamais été modifiée) : aucune ligne de prod n'a le mot de passe écrit dans le dépôt.
  Supposé aussi : aucun autre compte créé puis supprimé (compteur de prod non lu, TS3).
  (Corrigé par la prod : prouvé, compteur à 2 pour un seul id 1 ; section « Mesures de production
  du 2026-10-25 ».)
- Code mort et tests sautés des fonctions coupées (Q3, Q4) ; un seul compte, que plusieurs
  personnes peuvent partager (fait hors base, question à l'utilisateur, règle 9).

## Q9 — Conséquences

- Rien de faux à l'écran : la barre latérale et la page de profil montrent le nom et l'adresse du
  compte.
- Effets des choix, non des défauts : un mot de passe oublié ne se réinitialise pas dans
  l'application, seulement sur le serveur (supposé) ; sans « se souvenir de moi », la session ne
  survit pas à son délai d'inactivité (120 min par défaut, valeur de prod non lue) ; favoris et
  recherches ne suivent pas le compte (ADR-002, R57, R59).
  `grep -n -E "'lifetime' =>|'expire_on_close' =>|'cookie' =>" config/session.php` (fusion, 15:44)
  ```
  35:    'lifetime' => (int) env('SESSION_LIFETIME', 120),
  ```
- Sécurité (constats, à trancher) : connexion par mot de passe seul, double authentification
  coupée, pour un compte unique sans rôle, qui voit tout, page Admin comprise (`/admin` et
  `/api/admin/status` sous `auth` seulement, trouvaille déjà versée pour D1f dans
  `database/audit/reparations.md`) ; un `php artisan db:seed` lancé en prod créerait un compte
  vérifié, d'adresse d'exemple, au mot de passe écrit dans le dépôt (latent : aucun signe que ce
  soit arrivé, Q8) ; le limiteur de connexion (5 essais par minute et par couple adresse-IP)
  garde l'adresse saisie et l'IP dans le cache au-delà de leur minute (`cache.md`, Q8 (7)).
  `sed -n 55,60p routes/web.php` ; `sed -n 54,62p app/Providers/FortifyServiceProvider.php` (fusion, 15:52-16:02)
  ```
  Route::get('/admin', [AdminController::class, 'index'])->name('admin');
  Route::get('/api/admin/status', [AdminController::class, 'status'])->name('api.admin.status');
  $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip()); return Limit::perMinute(5)->by($throttleKey);
  ```

## Mesures de prod manquantes

Regroupées pour les trois tables du groupe dans une seule requête, à verser dans `database/audit`
(SQL et sortie de dev dans le fichier de travail de la fusion, hors dépôt).

- **TS1, TS2, TS3** — colonnes, index, compteur et date de création de la table en prod : le schéma
  de prod est-il celui de dev ; combien de comptes ont été créés depuis la création de la table ?
- **TU1** — comptes, plus petit et plus grand id, comptes au hachage bcrypt de coût 12, adresses
  vérifiées, double authentification, jetons, dates de création et de modification (comptes et
  dates seulement) : un compte a-t-il été créé puis supprimé ; le compte a-t-il été modifié depuis
  le 2026-10-20 ; algorithme et coût du hachage ?

## Mesures de production du 2026-10-25

Requête `database/audit/complement-divers-technique.sql`, sortie
`database/audit/complement-divers-technique-prod.txt`, lancée le 2026-10-25 de 19:45:44 à
19:46:00 UTC (20:45 Paris). Règle 8 : aucune tâche n'écrit `users` (Q3) ; rien n'a pu changer la
table pendant la mesure, hors un enregistrement du profil depuis la page (aucune modification
depuis la création, ci-dessous).

- Schéma (TS1, TS2) : 11 colonnes et index (`PRIMARY`, `users_email_unique`) identiques à la dev.
- Compteur (TS3) : `AUTO_INCREMENT` à 2, table créée le 2026-03-12 22:40:39 UTC : un seul compte
  a jamais été créé, aucun supprimé (Q8, corrigé).
- Compte (TU1, comptes et dates seulement) : 1 compte, id 1, hachage bcrypt de coût 12 ; adresse
  non vérifiée, aucune double authentification, aucun jeton « se souvenir de moi » ; créé le
  2026-03-13 11:59:43 UTC et jamais modifié depuis (`updated_at` égal à `created_at`).

## Réponse de l'utilisateur du 2026-10-26

- Création et usage du compte (règle 9) : « un compte unique pour éviter que les bots internet ne
  viennent m'embêter et que n'importe qui y accède, créé avec l'IA rapidement ». Compte unique
  voulu ; mode de création non dit (supposé : à la main, Q3).

## Q10 — Aucun chantier

Aucun chantier ne s'impose. La table a une ligne et pèse 0.03 Mo (`grep -n '^users' database/audit/mesures-prod-2026-10-20.txt` → `"lignes":1,"taille_mo":0.03`). Chacune de ses colonnes toujours vides a un lecteur ou un écrivain dans le code, que leur retrait casserait : les trois colonnes de double authentification sont lues par le trait `TwoFactorAuthenticatable`, masquées et castées par le modèle, et écrites par la fabrique des tests, comme `email_verified_at` et `remember_token` (`git grep -n -E "two_factor|TwoFactorAuthenticatable|remember_token|email_verified_at" -- app resources/js routes database/seeders database/factories config` → `app/Models/User.php:9`, `:14`, `:34-36`, `:47`, `:49` · `database/factories/UserFactory.php:29`, `:31-34`, `:44`, `:54-56` · `app/Http/Controllers/Settings/ProfileController.php:35` · `database/seeders/DatabaseSeeder.php:21`). Cette fabrique sert à 12 fichiers de test (`git grep -l -E "User::factory|App\\\\Models\\\\User|actingAs" -- tests | wc -l` → `12`), qui échoueraient sur une colonne absente. Les colonnes de double authentification sont aussi celles que reprendrait la fonction si elle revient (`config/fortify.php:151`, commentée), réponse possible au point de sécurité de la fiche (connexion par mot de passe seul). `remember_token` est écrite par la garde de session (`vendor/laravel/framework/src/Illuminate/Auth/SessionGuard.php:739-743`, `cycleRememberToken()` puis `updateRememberToken()`). Le seeder (R83) est du code, pas du schéma : sa correction touche `database/seeders/DatabaseSeeder.php:16-22` et la fiche de test au navigateur qui le lance en dev (`.claude/skills/tester-navigateur/SKILL.md:21`), et aucun test (`git grep -n -E "DatabaseSeeder|->seed\(|db:seed" -- tests` → vide).


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **« Écrite par » : la commande ne montre pas les écrivains cités.**
   - Fiche : « `PATCH /profile` et `PUT /password` (page profil) ; la connexion (rehachage éventuel) ; `DatabaseSeeder` (dev) […] — `git grep -n -e "User::" -e "users" -- app/Http app/Actions database/seeders routes` ».
   - Juste : la commande rend l'action d'inscription, morte, une règle de validation (un lecteur) et le seeder. Les deux écritures de la page profil se montrent par une autre commande, à citer à sa place.
   - Preuve : `git grep -n -e "User::" -e "users" -- app/Http app/Actions database/seeders routes` → `app/Actions/Fortify/CreateNewUser.php:28: Rule::unique(User::class),` · `CreateNewUser.php:33: return User::create([` · `app/Http/Requests/Settings/ProfileUpdateRequest.php:28: Rule::unique(User::class)->ignore($this->user()->id),` · `database/seeders/DatabaseSeeder.php:16: User::firstOrCreate(` (rien d'autre). `git grep -n -E "user\(\)->(fill|update|save|delete|forceFill)|->save\(\)|->delete\(\)" -- app/Http/Controllers/Settings` → `PasswordController.php:32: $request->user()->update([` · `ProfileController.php:32: $request->user()->fill($request->validated());` · `ProfileController.php:38: $request->user()->save();` · `ProfileController.php:56: $user->delete();` (méthode sans route).

2. **« Écrite par » oublie le seul écrivain qui ait écrit la ligne de prod.**
   - Fiche : les écritures de la page profil, de la connexion et du seeder. Aucune n'a touché la ligne de prod (jamais modifiée, seeder jamais passé en prod).
   - Juste : la ligne a été créée le 2026-03-13 à 11:59:43 UTC par un chemin inconnu. Aucune commande du dépôt ne crée de compte, et l'utilisateur dit l'avoir « créé avec l'IA rapidement » (réponse du 2026-10-26 ; supposé : à la main). À ajouter en tête de la rubrique.
   - Preuve : `sed -n '146,150p;339,341p' database/audit/preuves/users.md` → « Création du compte de prod : chemin inconnu. Aucune commande artisan ne crée de compte […] Supposé : création à la main (`tinker`) » · « créé avec l'IA rapidement ». Jamais modifié : `TU1 … comptes_modifies 0` (`complement-divers-technique-prod.txt` l. 118).

3. **« Lue par » : la commande ne trouve pas la garde, et la rubrique oublie les pages.**
   - Fiche : « la garde de session de toutes les routes (`auth`), Fortify à la connexion, `sessions.user_id` — `git grep -n -e "middleware(\['auth" -e "Fortify::" -- routes app/Providers` ».
   - Juste : le motif `middleware(['auth` ne trouve rien, le groupe s'écrit `Route::middleware('auth')` ; la commande ne rend que la vue de connexion et la clé du limiteur. Manquent deux lecteurs : la prop Inertia `auth.user`, envoyée à chaque page, qui affiche nom et adresse dans la barre latérale et préremplit la page profil ; la règle d'unicité de l'adresse à l'enregistrement du profil. `sessions.user_id` n'est pas un lecteur : c'est une colonne de `sessions`, sans clé étrangère, que remplit la garde.
   - Preuve : `git grep -n -e "middleware(\['auth" -e "Fortify::" -- routes app/Providers` → `app/Providers/FortifyServiceProvider.php:46: Fortify::loginView(…)` · `:59: $throttleKey = …` (rien dans `routes`). `git grep -n -E "middleware\(.auth.\)|middleware\(\[.auth" -- routes` → `routes/web.php:14:Route::middleware('auth')->group(function () {`. `git grep -n -E "'auth' =>|'user' => \\\$request->user\(\)" -- app/Http/Middleware/HandleInertiaRequests.php` → `45: 'auth' => [` · `46: 'user' => $request->user(),`. `git grep -n -E "auth\??\.user|auth: \{|user\??\.(name|email)" -- resources/js` → `resources/js/layouts/app-sidebar-layout.tsx:440` (initiales), `:450` (`{user.name}`), `:453` (`{user.email}`), `:482`, `:494` · `resources/js/pages/settings/profile.tsx:21-22`. Règle d'unicité : `ProfileUpdateRequest.php:28` (erreur 1).

4. **R83 : un `db:seed` lancé en prod ne crée rien sans `--force`, et l'adresse vérifiée n'y change rien.**
   - Fiche : « le seeder écrit un mot de passe littéral en clair […], avec une adresse marquée vérifiée ; un `db:seed` lancé en prod créerait un compte connectable ».
   - Juste : la prod tourne en `APP_ENV=production`. `db:seed` y demande une confirmation, « non » par défaut, et s'arrête sans `--force`. Sans terminal, comme dans la commande de la fiche de test au navigateur (`docker compose exec -T app php artisan db:seed --class=DatabaseSeeder`), l'invite prend sa valeur par défaut : arrêt aussi. Aucune route n'exige une adresse vérifiée et le modèle n'implémente pas `MustVerifyEmail` : le compte serait connectable, vérifié ou non. Texte proposé : « un `db:seed --force` (ou confirmé à l'invite) lancé en prod créerait un compte connectable, au mot de passe écrit dans le dépôt ».
   - Preuve : `grep -n -E "APP_ENV|APP_DEBUG" docker-compose.prod.yml` → `25: APP_ENV: production` · `69: APP_ENV: production`. `sed -n '56,63p' vendor/laravel/framework/src/Illuminate/Database/Console/Seeds/SeedCommand.php` → `if ($this->isProhibited() || ! $this->confirmToProceed()) { return Command::FAILURE; }`. `sed -n '20,45p' vendor/laravel/framework/src/Illuminate/Console/ConfirmableTrait.php` → `if ($this->hasOption('force') && $this->option('force')) { return true; }` · `$confirmed = confirm('Are you sure you want to run this command?', default: false);` ; même fichier l. 53 : `return $this->getLaravel()->environment() === 'production';`. `grep -rn "Prompt::interactive" vendor/laravel/framework/src/Illuminate/Console/Concerns/ConfiguresPrompts.php` → `32: Prompt::interactive(($input->isInteractive() && defined('STDIN') && stream_isatty(STDIN)) || …)` ; `grep -n -E "interactive|return \\\$this->default" vendor/laravel/prompts/src/Prompt.php` → `113: if (! static::$interactive) {` · `114: return $this->default();`. `git grep -n -E "verified|MustVerifyEmail|EnsureEmailIsVerified" -- routes app bootstrap` → `ProfileController.php:7, 22, 35` et l'import commenté `app/Models/User.php:5`, rien dans `routes`. `git grep -n -E "prohibitDestructiveCommands|prohibit\(|SeedCommand" -- app bootstrap config` → vide.

5. **« N'en fait pas partie » renvoie à une ligne d'`AMELIORATIONS.md` qui n'existe pas** (à écarter si elle doit être versée avec R61 à R83).
   - Fiche : « le code mort de l'inscription et de la réinitialisation (`AMELIORATIONS.md`) ».
   - Juste : `AMELIORATIONS.md` n'a aucune ligne sur `CreateNewUser`, `ResetUserPassword`, les tests sautés de Fortify ou l'inscription.
   - Preuve : `grep -n -i -E "ResetUserPassword|CreateNewUser|réinitialis|inscription|code mort|seeder|DatabaseSeeder|schedule:list|session" AMELIORATIONS.md` → une seule ligne, `37:- \`CessionsRepository::getAcquereurs()\` et \`getSignaux()\` n'ont aucun appelant : code mort […]`. `grep -n -i -E "fortify|mot de passe|password|users|compte|PasswordReset|test sauté|sautés" AMELIORATIONS.md` → l. 7, 11, 33 et 35, sans rapport (la l. 35 parle des comptes MySQL).


### Doutes

1. **« compteur à 2 : aucun autre compte n'a existé » ne vaut sûrement que depuis le 2026-03-12 à 22:40:39 UTC.** La table de prod date de ce soir-là (TS3, L1b), comme treize autres tables dont la création est mesurée, nées entre 22:38:32 UTC (`cache`) et 22:40:48 UTC (`favorites`), une heure après `cc71b16` (« maj des fichiers docker pour déploiement en production », 21:40:49 UTC). Et `migrations`, créée à 22:40:38 UTC, porte les lots 1 à 11 des migrations de 2025 (ids 1 à 24), qu'un `migrate` lancé dans une table neuve aurait mis dans un seul lot : la base a été rechargée ce soir-là (« la base a déjà été supprimée une fois par erreur, je crois », réponse du 2026-10-26 versée dans `password_reset_tokens.md`). Or la configuration de prod existait depuis le 2025-12-21 (`685b7c7`), et l'inscription de Fortify était servie jusqu'à `ed7b8e0`. Le compteur ne dit cette période que si le rechargement l'a recopié (probable : un export SQL recopie `AUTO_INCREMENT` par défaut ; supposé). Texte proposé : « compteur à 2 : un seul compte depuis la création de la table actuelle, le 2026-03-12 à 22:40:39 UTC ». Commandes : `sed -n '4,11p;37p;60,61p' database/audit/complement-divers-laravel-prod.txt` → `L1b … migrations 2026-03-12 22:40:38 NULL 78` · `L1b users 2026-03-12 22:40:39 NULL 2` · `L4b 1 1 0001_01_01_000000_create_users_table` · `L4b 24 11 2025_12_12_175308_create_company_valuations_table` · `L4b 25 12 2026_03_03_100001_create_csv_imports_table` ; `sed -n 152p database/audit/complement-divers-technique-prod.txt` → `TS3 cache … 2026-03-12 22:38:32` ; `sed -n 51p database/audit/complement-scores-fusion-prod.txt` → `M7d favorites 4 2026-03-12 22:40:48 3` ; `git log -1 --format="%h %ad %s" --date=iso cc71b16` → `cc71b16 2026-03-12 22:40:49 +0100 maj des fichiers docker pour déploiement en production` ; `git log -1 --format="%h %ad %s" --date=iso 685b7c7` → `685b7c7 2025-12-21 22:15:34 +0100 docker de prodution` ; `git grep -n -E "createUsersUsing|resetUserPasswordsUsing" "ed7b8e0^" -- app/Providers/FortifyServiceProvider.php` → `:41: Fortify::resetUserPasswordsUsing(ResetUserPassword::class);` · `:42: Fortify::createUsersUsing(CreateNewUser::class);`.

2. **La trouvaille Admin passée à D1f n'est pas soldée par son nom.** La fiche range la connexion par mot de passe seul en « choix, pas défaut », sans dire qu'elle répond à la trouvaille versée pour D1f dans `reparations.md` (`/admin` et `/api/admin/status` protégés par la seule connexion, sans rôle). Avec un compte unique, un contrôle de rôle n'aurait rien à distinguer. À écrire, pour que la trouvaille ait son sort ; sa seconde moitié (messages d'erreur des journaux d'enrichissement rendus par `/api/admin/status`) ne relève pas de `users`. Commande : `sed -n 104,106p database/audit/reparations.md` → « Trouvaille pour D1f (#291) : `/admin` et `/api/admin/status` ne sont protégés que par la connexion (groupe `auth`), sans contrôle de rôle […] ».

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### users$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Écrite par : commande qui montre les routes du profil).
2. Corrigée dans la fiche (Écrite par : création du compte de prod, chemin inconnu, réponse de l'utilisateur).
3. Corrigée dans la fiche (Lue par : `Route::middleware('auth')`, prop `auth.user`, règle d'unicité).
4. Corrigée dans la fiche (Fiabilité : `db:seed` s'arrête sans `--force` en prod ; R83 latent).
5. Écartée : la ligne d'`AMELIORATIONS.md` sur le code mort est versée avec les réparations de la famille — `grep -n -i "CreateNewUser" AMELIORATIONS.md`.

## Écarts A/B tranchés par la fusion (2026-10-25)

Écarts entre les relevés indépendants A et B (gardés hors dépôt) qui portent sur cette table, chacun
tranché par une commande ; la sortie complète est à la question citée.

1. Écart A/B tranché : le front lit `name` (initiales, titre) et `email` (page de profil seule)
   (A) / `UserCard` affiche nom et adresse dans la barre latérale (B) → B ;
   `grep -n -E "auth\??\.user|user\??\.(name|email)|UserCard|…" resources/js/layouts/app-sidebar-layout.tsx` (16:02) ;
   `450: {user.name} · 453: {user.email}` (Q4).
2. Écart A/B tranché : l'id 18 de dev est le compte du seeder, supposé (A) / prouvé par comparaison
   (B) → prouvé, sans afficher l'adresse ; requête fabriquée depuis le seeder (15:42) ;
   `1 0 … · 18 1 …` (Q7).
3. Écart A/B tranché : ligne du mot de passe du seeder, 22 (A, lue dans `first`) / 20 (B, lignes
   17 et 19 pour l'adresse et le nom) → 20 aujourd'hui, 22 dans `first` ;
   `grep -n -E "'(password|email|name|email_verified_at)' =>|firstOrCreate|factory" database/seeders/DatabaseSeeder.php | sed -E "s/=> '[^']*'/=> '…'/g"` (15:42) ;
   `20:                'password' => '…',` (Q3, Q6).
4. Écart A/B tranché : « seeder actuel depuis `49879eb` » (A) / « inchangé depuis `first`, hormis la
   ligne de fabrique commentée » (B) → B, plus une ligne vide ;
   `git show 49879eb --format= -- database/seeders/DatabaseSeeder.php | grep -E '^[-+]' | sed -E "s/'[^']*'/'…'/g"` (15:42) ;
   `-        // User::factory(10)->create();` · `-` (Q6).
5. Écart A/B tranché : rehachage possible du mot de passe à la connexion (A seul) → reprouvé :
   `rehash_on_login` vrai par défaut, aucun `config/hashing.php` ; `grep -n -E "rehash_on_login|'rounds' =>" vendor/laravel/framework/config/hashing.php` (15:44) ;
   `32: 'rounds' => env('BCRYPT_ROUNDS', 12), · 66: 'rehash_on_login' => true,` (Q3).
6. Écart A/B tranché : jeton « se souvenir de moi » renouvelé à la déconnexion seulement s'il existe
   (B seul) → reprouvé ; `grep -n -A6 'public function logout()' vendor/laravel/framework/src/Illuminate/Auth/SessionGuard.php | …` (15:46) ;
   `672- if (! is_null($this->user) && ! empty($user->getRememberToken())) {` (Q3).
7. Écart A/B tranché : routes de Fortify restantes, lues par `route:list` (B seul) → reprouvé ;
   `docker compose exec -T app php artisan route:list --path=…` (15:42-15:43) ; `3 routes log · 3 routes user · register, two-factor, verif : aucune` (Q3).
8. Écart A/B tranché : code mort, `ProfileController::destroy`, `CreateNewUser`, `ResetUserPassword`
   (A) / `ProfileController::destroy`, `PasswordController::edit`, contrôleur de double
   authentification (B) → les deux listes ; `git grep -n -E "public function (destroy|edit|update|store|show)\(" -- app/Http/Controllers/Settings` (16:01) ;
   `PasswordController.php:17: edit · ProfileController.php:46: destroy · TwoFactorAuthenticationController.php:28: show` (Q3).
9. Écart A/B tranché : délai d'inactivité de la session, 120 min par défaut (B seul) → reprouvé ;
   `grep -n -E "'lifetime' =>…" config/session.php` (15:44) ; `35: 'lifetime' => (int) env('SESSION_LIFETIME', 120),` (Q9).
10. Écart A/B tranché : « tests de fonctions coupées » (A) / dossiers de tests cités (B) → les deux,
    précisés : ces tests se sautent quand leur route manque ; `git grep -l 'FortifyDesactive::skipSiRouteAbsente' -- tests` (15:45) ;
    `6 fichiers` (Q4).

Faits ajoutés par la fusion, absents des deux relevés : l'écriture de `email_verified_at` par le
seeder malgré `$fillable` (`Model::unguarded`), et le lancement du seeder par la fiche de test au
navigateur (Q3) ; le repère manquant du déploiement du 2026-03-13 (Q6).
