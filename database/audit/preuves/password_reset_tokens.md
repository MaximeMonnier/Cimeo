# password_reset_tokens

Preuves du relevé unique (méthode allégée choisie le 2026-10-25, #291), revérifiées par la fusion,
2026-10-25. Relevé : un seul agent, mesures de dev de 10:40 à 11:15 UTC, gardé hors dépôt ; fusion :
chaque commande du relevé qui porte un chiffre, un numéro de ligne ou une cause rejouée de 15:19 à
16:10 UTC, heure donnée avec chaque extrait de base ; ce qui a été vérifié ou précisé est listé dans
la dernière section. `$DB` = `docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' 2>/dev/null`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; une requête s'écrit
`echo "$S …" | $DB`, avec `$S` = `SET SESSION max_execution_time = 300000; SET SESSION TRANSACTION READ ONLY; SET time_zone = '+00:00';`,
puis `$I` = `SET SESSION information_schema_stats_expiry = 0;` quand elle lit `information_schema`.
Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, le mardi 2026-10-20 à
08:16:43 UTC ; photo commune de toutes les tables prise entre 08:08:11 et 08:16:43 UTC,
`sessions.md` Q7). `$FW` = `vendor/laravel/framework/src/Illuminate` (Laravel 12.70.1 en dev).
Heures en UTC, sauf « Paris ». Chiffre de dev marqué « dev » ; serveur MySQL de dev démarré le
2026-10-24 à 09:17:58 UTC ; tables de dev recréées par la restauration du 2026-08-17
(`bodacc_scan_jobs.md`, Q7), supposée copie de la prod. Aucune adresse e-mail, aucun jeton ne sort :
comptes, identifiants et dates. Commandes lancées depuis la racine du dépôt.

## Q1 — Schéma

- 3 colonnes (dev, 15:20) : `email varchar(255)` clé primaire, `token varchar(255)` obligatoire,
  `created_at timestamp` nullable ; aucune colonne auto-incrémentée, d'où le compteur `NULL` ;
  migration `0001_01_01_000000_create_users_table` (l. 24-27, `sessions.md` Q1), du premier commit,
  jamais modifiée ; recréée en dev le 2026-08-17 à 15:08:02. Prod : mêmes noms ($R l. 26) ; types non
  mesurés (`complement-divers-laravel` L1c).
  Requêtes de `sessions.md` Q1 (15:20) ; `grep -n -E 'Schema::|\$table->' database/migrations/0001_01_01_000000_create_users_table.php` ; `grep -n '^password_reset_tokens' $R`
  ```
  password_reset_tokens	email varchar(255) NN | token varchar(255) NN | created_at timestamp
  password_reset_tokens	PRIMARY	unique	email
  password_reset_tokens	InnoDB	utf8mb4_unicode_ci	NULL	2026-08-17 15:08:02	NULL
  24:        Schema::create('password_reset_tokens', function (Blueprint $table) {
  25:            $table->string('email')->primary();
  26:            $table->string('token');
  27:            $table->timestamp('created_at')->nullable();
  26:password_reset_tokens	{"lignes":0,"taille_mo":0.02,"colonnes":{"email":0,"token":0,"created_at":0},"dates":{"created_at":[null,null]}}
  ```

## Q2 — Modèle

- Aucun modèle. Écrivain possible : `DatabaseTokenRepository` (création après suppression du jeton
  du même e-mail, suppression au changement de mot de passe, purge des expirés). Réglages : courtier
  `users`, table `password_reset_tokens`, expiration 60 min, délai 60 s entre deux demandes. `User`
  hérite de la classe d'authentification de Laravel (réinitialisation possible) et utilise
  `Notifiable`.
  `grep -n -E 'function (create|deleteExisting|delete|deleteExpired|exists|recentlyCreatedToken)\(|->insert\(|->delete\(\)' $FW/Auth/Passwords/DatabaseTokenRepository.php` ;
  `sed -n '90,101p' config/auth.php` ; `grep -n -E 'extends|^use |    use ' app/Models/User.php`
  ```
  35:    public function create(CanResetPasswordContract $user)
  46:        $this->getTable()->insert($this->getPayload($email, $token));
  57:    protected function deleteExisting(CanResetPasswordContract $user)
  141:    public function delete(CanResetPasswordContract $user)
  151:    public function deleteExpired()
  155:        $this->getTable()->where('created_at', '<', $expiredAt)->delete();
      'passwords' => [ 'users' => [ 'provider' => 'users',
              'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
              'expire' => 60,
              'throttle' => 60,
  7:use Illuminate\Foundation\Auth\User as Authenticatable;
  11:class User extends Authenticatable
  14:    use HasFactory, Notifiable, TwoFactorAuthenticatable;
  ```

## Q3 — Écrivains

- Aucun aujourd'hui. Fortify n'active aucune fonction (`resetPasswords` commentée depuis
  `ed7b8e0`) : aucune route `password.request`, `password.email` ni `password.reset`. Les seules
  routes de mot de passe sont `PUT /password` (`password.update`, changement par l'utilisateur
  connecté, `Settings\PasswordController`, qui ne touche pas la table) et la confirmation de Fortify.
  Aucun appel au courtier (`Password::broker`, `sendResetLink`) ; les actions `ResetUserPassword` et
  `CreateNewUser` ne sont branchées nulle part ; la page de connexion n'a aucun lien « mot de passe
  oublié ».
  `grep -n -E "Features::" config/fortify.php` ; `docker compose exec -T app php artisan route:list --except-vendor --path=password` ;
  `docker compose exec -T app php artisan route:list --only-vendor` (`sessions.md` Q3) ;
  `git grep -n -E "Mail::|Notification::|->notify\(|sendPasswordResetNotification|Password::|PasswordBroker|sendResetLink|ResetPassword|password_reset|forgot|reset-password|resetPassword" -- app routes resources/js bootstrap config tests ':!config/auth.php'` ;
  `git grep -n -E "ResetUserPassword|CreateNewUser|resetUserPasswordsUsing|createUsersUsing|updateUserPasswordsUsing" -- app bootstrap config routes` ;
  `grep -n -i -E 'forgot|oubli|reset|password\.request|canResetPassword' resources/js/pages/auth/login.tsx` (vide)
  ```
  148:        // Features::registration(),
  149:        // Features::resetPasswords(),
  150:        // Features::emailVerification(),
  151:        // Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
  PUT       password .... password.update › Settings\PasswordController@update
  login · login.store · logout · storage.local · storage.local.upload · up · password.confirm · password.confirm.store · password.confirmation   (9 routes de paquets)
  app/Actions/Fortify/PasswordValidationRules.php:16 Password::default() · ResetUserPassword.php:14 (commentaire) · Settings/PasswordController.php:29 Password::defaults() · config/fortify.php:42, 149 · tests/Feature/Auth/PasswordResetTest.php:4, 20, 26, 30, 36, 46, 52 · VerificationNotificationTest.php:14, 24, 28, 38
  app/Actions/Fortify/CreateNewUser.php:10:class CreateNewUser implements CreatesNewUsers
  app/Actions/Fortify/ResetUserPassword.php:9:class ResetUserPassword implements ResetsUserPasswords
  ```
- Du premier commit (2025-11-25) au 2026-03-13 (`ed7b8e0`), la réinitialisation de Fortify était
  active, avec ses routes ; ses pages front ont disparu dès le 2025-11-30 (`e6b1c00`, `sessions.md`
  Q6), mais `POST /forgot-password` restait servi et aurait inséré un jeton pour un compte existant
  (supposé : route de Fortify, non rejouée). Les vues étaient branchées sur ces pages disparues.
  `git grep -n -E "Fortify::(registerView|requestPasswordResetLinkView|resetPasswordView)" 'ed7b8e0^' -- app`
  ```
  ed7b8e0^:app/Providers/FortifyServiceProvider.php:56:        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
  ed7b8e0^:app/Providers/FortifyServiceProvider.php:61:        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
  ed7b8e0^:app/Providers/FortifyServiceProvider.php:69:        Fortify::registerView(fn () => Inertia::render('auth/register'));
  ```

## Q4 — Lecteurs

- Aucun aujourd'hui (le courtier ne lit la table qu'au changement de mot de passe par jeton). Le test
  `PasswordResetTest` se saute quand ses routes manquent : il ne tourne pas (lu, non lancé).
  `sed -n 11p tests/Feature/Auth/PasswordResetTest.php` ; `sed -n '19,31p' tests/Support/FortifyDesactive.php | grep -E 'Route::has|markTestSkipped'`
  ```
  beforeEach(fn () => FortifyDesactive::skipSiRouteAbsente('password.request', 'password.email'));
          $absentes = array_values(array_filter($routes, fn (string $r) => ! Route::has($r)));
          Assert::markTestSkipped(sprintf(
  ```

## Q5 — Fraîcheur

- Sans écrivain ; `auth:clear-resets` existe mais aucune tâche ne le planifie (`failed_jobs.md` Q3).

## Q6 — Historique

- Fenêtre où un jeton pouvait s'écrire : de la première prod (`685b7c7`, 2025-12-21) au déploiement
  de `ed7b8e0` (2026-03-13 ou après, date de déploiement non lue). Le seul compte de prod date du
  2026-03-13 à 11:59:43 ($R, `sessions.md` Q6) : supposé qu'aucun compte n'existait pendant la
  fenêtre, donc qu'aucun jeton n'a pu être créé ; des comptes créés puis supprimés avant ne sont pas
  exclus (compteur de `users` à mesurer, `complement-divers-laravel` L1b).
- En dev, le compteur de `users` vaut 19 pour 2 comptes (identifiants 1 et 18) : le compte 1 porte la
  date de création du compte de prod, le compte 18 a été créé en dev le 2026-09-22 à 06:11:39 ;
  les identifiants 2 à 17 manquent, cause inconnue (supposé : des insertions de dev, annulées ou
  effacées, entre la restauration et le 2026-09-22 ; le compteur porté par la copie est inconnu).
  `echo "$S SELECT id, created_at, updated_at, remember_token IS NOT NULL AS jeton_souvenir FROM users ORDER BY id;" | $DB` (15:27) ; Q1 de `sessions.md` pour le compteur
  ```
  1	2026-03-13 11:59:43	2026-08-18 18:35:50	0
  18	2026-09-22 06:11:39	2026-09-22 06:11:39	0
  users	InnoDB	utf8mb4_unicode_ci	19	2026-08-17 15:12:00	NULL
  ```
- Un courriel de réinitialisation serait parti dans le journal : `MAIL_MAILER` n'a jamais été
  déclaré en prod (`sessions.md` Q2), défaut `log` (supposé, règle 9 : question 1 du fichier de
  travail de la fusion, gardé hors dépôt ; dev résolu `log`).
  `grep -n "'default'" config/mail.php` ; `docker compose exec -T app php artisan config:show mail.default`
  ```
  17:    'default' => env('MAIL_MAILER', 'log'),
  mail.default ......... log
  ```

## Q7 — Mesures de prod

- Prod, 2026-10-20 : 0 ligne, `created_at` sans date ($R l. 26). Dev : 0 ligne (15:26).
  `echo "$S SELECT 'password_reset_tokens', COUNT(*) FROM password_reset_tokens;" | $DB` (15:26)
  ```
  password_reset_tokens	0
  ```
- Manque : `complement-divers-laravel` L6 (comptes et dates seulement) et le compteur de `users`
  (L1b).

## Q8 — Fiabilité

- (1) Table vide : aucun écrivain depuis le 2026-03-13, et supposé aucun compte avant (Q6).
  Rattachement : aucun défaut.
- (2) Code mort : `ResetUserPassword`, `CreateNewUser` (déclarations seules), `PasswordResetTest`
  (sauté), `ProfileController::destroy` (sans route, `sessions.md` Q3). Rattachement : nouveau
  (interne).

## Q9 — Conséquences

- Un utilisateur qui oublie son mot de passe ne peut pas le réinitialiser depuis l'application :
  seul un opérateur le peut, sur le serveur (« comptes créés manuellement via artisan »,
  `config/fortify.php` l. 147). Choix de `ed7b8e0`, pas un défaut ; à garder en tête si la fonction
  revient : `MAIL_MAILER` à déclarer d'abord, sinon aucun courriel ne part (Q6).
  `grep -n -E 'comptes créés manuellement' config/fortify.php`
  ```
  147:        // Inscription désactivée — comptes créés manuellement via artisan
  ```

## Mesures de prod manquantes

- `complement-divers-laravel` L6 — lignes, première et dernière date, jetons expirés : confirme la
  table vide (attendu : 0, Q8 (1)).
- `complement-divers-laravel` L1b — compteur de `users` : 2, un seul compte jamais créé en prod ;
  plus haut, d'autres comptes ont existé et ont pu demander un jeton avant le 2026-03-13 (Q6).
- `complement-divers-laravel` L1c — empreintes des colonnes et des index (Q1).

## Mesures de production du 2026-10-26

Requête `database/audit/complement-divers-laravel.sql`, sortie
`database/audit/complement-divers-laravel-prod.txt`, lancée le 2026-10-26 à 08:27:34 UTC (09:27
Paris), avec l'accord de l'utilisateur. Règle 8 : aucun écrivain depuis le 2026-03-13 (Q3).

- Schéma (L1c) : 3 colonnes, empreintes égales à la dev.
- Vide (L1, L6) : 0 jeton ; table créée le 2026-03-12 22:39:02 UTC, sans compteur (clé `email`),
  jamais écrite depuis le démarrage du serveur (`update_time` nul) (Q8, prouvé ; comptes et dates
  seulement).

## Réponses de l'utilisateur du 2026-10-26

- Vidage manuel des jetons (règle 9) : « non, mais la base a déjà été supprimée une fois par
  erreur, je crois » (date non dite).

## Q10 — Aucun chantier

Aucun chantier ne s'impose. La table est vide et pèse 0.02 Mo (`sed -n 119p database/audit/complement-divers-laravel-prod.txt` → `L6 0 NULL NULL NULL` ; `grep -n '^password_reset_tokens' database/audit/mesures-prod-2026-10-20.txt` → `"lignes":0,"taille_mo":0.02`). Elle n'a ni écrivain ni lecteur (`git grep -n -e resetPasswords -e password_reset_tokens -- config app database/migrations` → `config/auth.php:96`, la ligne commentée `config/fortify.php:149` et la migration ; `git grep -n -e password_reset_tokens -e PasswordReset -- app tests routes` → vide). La supprimer demanderait une migration nouvelle, puisqu'elle naît avec `users` et `sessions` dans `database/migrations/0001_01_01_000000_create_users_table.php:24` (retour arrière l. 46). Elle casserait aussi la remise en service de la réinitialisation : décommenter `Features::resetPasswords()` (`config/fortify.php:149`) ferait écrire le courtier, réglé sur cette table (`config/auth.php:96`), dans une table absente, et `PasswordResetTest`, sauté aujourd'hui (`tests/Feature/Auth/PasswordResetTest.php:11`), échouerait dès le retour de ses routes. Le retrait du code mort (`app/Actions/Fortify/ResetUserPassword.php`, `app/Actions/Fortify/CreateNewUser.php`) est du code, hors B1.


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **« jamais écrite depuis le démarrage du serveur » sans la date du démarrage : trois jours et demi.**
   - Fiche : « créée le 2026-03-12 22:39:02 UTC, jamais écrite depuis le démarrage du serveur ».
   - Juste : `update_time` ne vaut que depuis le démarrage du serveur MySQL de prod, le 2026-10-22 à 21:17:24 UTC (déploiement du soir), trois jours et demi avant la mesure ; sans la date, la phrase se lit « jamais écrite depuis sa création ». Ce qui couvre les sept mois : la table est vide (L6), rien ne la purge (`auth:clear-resets` non planifié ; aucun vidage à la main, réponse du 2026-10-26), et un jeton ne disparaît qu'à la réinitialisation, qui aurait changé le mot de passe du seul compte, jamais modifié (TU1) : aucun jeton depuis la création de la table (déduit). Texte proposé : « vide depuis sa création, le 2026-03-12 à 22:39:02 UTC (déduit : aucune purge, mot de passe jamais réinitialisé) ; aucune écriture depuis le démarrage du serveur, le 2026-10-22 à 21:17:24 UTC ».
   - Preuve : `sed -n '2p;9p;119p' database/audit/complement-divers-laravel-prod.txt` → `L1 282 0 0 0 0 0 77 1 2026-10-26 08:27:34.106671 2026-10-22 21:17:24.000000` · `L1b password_reset_tokens 2026-03-12 22:39:02 NULL NULL` · `L6 0 NULL NULL NULL`. `sed -n 118p database/audit/complement-divers-technique-prod.txt` → `TU1 1 1 1 1 0 0 0 0 2026-03-13 11:59:43 2026-03-13 11:59:43 2026-03-13 11:59:43 0`. `git grep -n -e "clear-resets" -e "deleteExpired" -- bootstrap routes app config` → vide. `sed -n 190,191p database/audit/preuves/password_reset_tokens.md` → « Vidage manuel des jetons (règle 9) : « non, mais la base a déjà été supprimée une fois par erreur, je crois » ».

2. **« Lue par » : la commande ne rend rien, pas même le test sauté qu'elle annonce.**
   - Fiche : « aucun lecteur aujourd'hui ; le test de réinitialisation est sauté faute de routes — `git grep -n -e password_reset_tokens -e PasswordReset -- app tests routes` ».
   - Juste : la commande ne rend aucune ligne : « PasswordReset » n'est que dans le nom du fichier de test, que `git grep` ne lit pas. « Aucun lecteur » tient ; le saut se montre par une autre commande.
   - Preuve : `git grep -n -e password_reset_tokens -e PasswordReset -- app tests routes` → vide. `git grep -n -E "skipSiRouteAbsente|password\.request|password\.email|password\.reset" -- tests/Feature/Auth/PasswordResetTest.php` → `11:beforeEach(fn () => FortifyDesactive::skipSiRouteAbsente('password.request', 'password.email'));`.

3. **La Fiabilité renvoie à une ligne d'`AMELIORATIONS.md` qui n'existe pas** (même constat que `users` (5) ; à écarter si la ligne doit être versée avec R61 à R83).
   - Fiche : « code mort de la réinitialisation (`ResetUserPassword`, test sauté) — `AMELIORATIONS.md` ».
   - Preuve : `grep -n -i -E "ResetUserPassword|CreateNewUser|réinitialis|inscription|code mort" AMELIORATIONS.md` → seule la l. 37, sur `CessionsRepository`.


### Doutes

1. **« désactivée depuis le 2026-03-13 » : la date de déploiement, « non lue » dans les preuves (Q6), se lit dans git.** Depuis `c3d8d23` (2026-03-12 à 23:00:11 UTC), chaque push sur `main` lance le script de déploiement de la racine par GitHub Actions. `ed7b8e0` est entré dans `main` avec la fusion de la PR #21, le 2026-03-13 à 10:38:08 UTC, suivie d'`e073383` (11:33:40 UTC) et d'`e127921`, « maj du fichier deploy » (11:48:00 UTC) ; le seul compte date de 11:59:43 UTC. La coupure a donc été lancée en prod le 2026-03-13, avant le premier compte (succès des passages supposé : journal d'Actions non lu). La table actuelle, née le 2026-03-12 à 22:39:02 UTC, n'a donc jamais eu de compte à qui envoyer un jeton tant que la fonction était servie. La date de la fiche est juste ; c'est sa preuve qui manque. Commandes : `git show c3d8d23:.github/workflows/deploy.yml` → `on: push: branches: - main - staging` (la dernière ligne lance le script de déploiement) ; `git log origin/main --first-parent --format="%h %ad %s" --date=iso --since=2026-03-12 --until=2026-03-14` → `7525759 2026-03-13 11:38:08 +0100 Merge pull request #21 from MaximeMonnier/Auth` · `e073383 2026-03-13 12:33:40 +0100 Merge pull request #23 from MaximeMonnier/Auth` · `e127921 2026-03-13 12:48:00 +0100 maj du fichier deploy` ; `git log --format="%h %ad %s" --date=iso "7525759^1..7525759^2"` → `… ed7b8e0 2026-03-13 11:24:31 +0100 ajoute du login`.

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### password_reset_tokens$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Couverture : date du démarrage du serveur MySQL).
2. Corrigée dans la fiche (Lue par : commande qui montre le test sauté).
3. Écartée : la ligne d'`AMELIORATIONS.md` sur le code mort est versée avec les réparations de la famille — `grep -n -i "ResetUserPassword" AMELIORATIONS.md`.

## Vérifications de la fusion (2026-10-25)

1. Q1 — colonnes, clé primaire `email`, date de recréation (2026-08-17 15:08:02), migration l. 24-27,
   `$R` l. 26 : identiques à 15:20.
2. Q2 — lignes de `DatabaseTokenRepository` (35, 46, 57, 141, 151 ; précisé : suppressions l. 59 et
   155), `config/auth.php` (60 min, 60 s), modèle `User` : identiques.
3. Q3 — fonctions Fortify commentées (l. 148-151), une seule route d'application sur le mot de passe,
   neuf routes de paquets, aucun appel au courtier, actions non branchées, aucun lien sur la page de
   connexion, vues d'avant `ed7b8e0` (l. 56, 61, 69) : identiques.
4. Q4 — saut du test (`PasswordResetTest.php` l. 11, `FortifyDesactive.php`) : identique.
5. Q6 — `config/mail.php` l. 17 et `mail.default` de dev : identiques ; **précisé** : le compteur de
   `users` à 19 vient de deux comptes d'identifiants 1 et 18, le premier à la date du compte de prod,
   le second créé en dev le 2026-09-22 ; le trou 2 à 17 reste de cause inconnue.
6. Q9 — commentaire de `config/fortify.php` l. 147 : identique.
