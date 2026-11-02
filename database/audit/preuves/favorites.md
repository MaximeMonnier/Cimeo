# favorites

Preuves fusionnées des relevés A et B (#290, étape 3 de `database/audit/METHODE.md`), 2026-10-24.
Sources : relevé A (mesures de dev de 14:24 à 15:01 UTC) et relevé B (14:25 à 15:15 UTC), gardés
hors dépôt ; fusion : chaque écart tranché par une commande lancée de 15:24 à 16:15 UTC, heure
donnée avec chaque extrait. `$DB` = `{ echo 'SET SESSION TRANSACTION READ ONLY; SET time_zone = "+00:00"; SET SESSION information_schema_stats_expiry = 0;'; cat; } | docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; une requête s'écrit
`echo "…" | $DB`. Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, le
2026-10-20 à 08:16 UTC) ; `$P` = `database/audit/complement-scores-prod.txt` (M1 à M6, lancée vers
14:22 UTC le 2026-10-24) ; `$Q` = `database/audit/complement-scores-fusion-prod.txt` (M7 à M15,
2026-10-24 de 16:38:31 à 16:42:45 UTC ; lecture : section « Mesures de production du 2026-10-24 », que désignent les renvois « dernière section ») ; `$T` = `database/audit/complement-scores-relecture-prod.txt` (M16 à M23, 2026-10-25 de 03:52:33 à 03:54:50 UTC ; lecture : section « Mesures de production du 2026-10-25 »). Dev : `$D` = sortie de dev de
`complement-scores.sql` (2026-10-24, 14:17
UTC) et `$F` = sortie de dev de `database/audit/complement-scores-fusion.sql` (M7 à M15, 2026-10-24
de 15:49:19 à 15:49:44 UTC) et `$G` = sortie de dev de `database/audit/complement-scores-relecture.sql` (M16 à M23, 2026-10-24 à 20:01 UTC), gardées hors dépôt. Heures en UTC, sauf « Paris » ; l'application
tourne en UTC (`config/app.php`). Un chiffre de dev est marqué « dev ». La table de dev vient de la
restauration du 2026-08-17 (Q1), supposée copie de la prod (`bodacc_scan_jobs.md`, Q7). Aucune
valeur de `session_id` ni de `notes` ne sort ici. Commandes lancées depuis la racine du dépôt.

## Q1 — Schéma

- 6 colonnes (dev, 15:39) : `company_id` obligatoire, `session_id` `varchar(255)` nullable, `notes`
  text ; index unique `(company_id, session_id)`, index `company_id` (préfixe de l'unique, donc
  redondant) et `session_id` ; clé étrangère `company_id` → `companies` `ON DELETE CASCADE`. Avec un
  `session_id` nul, l'unique n'empêcherait pas deux lignes ; aucun écrivain n'en écrit de nul (Q3).
  `echo "SELECT GROUP_CONCAT(CONCAT(column_name, ' ', column_type, IF(is_nullable = 'NO', ' NN', '')) ORDER BY ordinal_position SEPARATOR ' | ') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'favorites'; SELECT index_name, IF(non_unique = 0, 'unique', ''), GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'favorites' GROUP BY index_name, non_unique; SELECT constraint_name, delete_rule FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() AND table_name = 'favorites';" | $DB` (15:39)
  ```
  id bigint unsigned NN | company_id bigint unsigned NN | session_id varchar(255) | notes text | created_at timestamp | updated_at timestamp
  favorites_company_id_index company_id | favorites_company_id_session_id_unique unique company_id,session_id | favorites_session_id_index session_id | PRIMARY unique id
  favorites_company_id_foreign	CASCADE
  ```
- Une migration (`0b32e3e`, 2025-12-11, lot 8 en dev), jamais modifiée ; elle annonce une colonne
  provisoire, « pas d'auth ».
  `git log --follow --format='%h %ad' --date=short -- database/migrations/2025_12_11_181803_create_favorites_table.php` ; `sed -n 16,23p database/migrations/2025_12_11_181803_create_favorites_table.php`
  ```
  0b32e3e 2025-12-11
  $table->string('session_id')->nullable(); // Pour l'instant, pas d'auth
  $table->unique(['company_id', 'session_id']); // Un seul favori par entreprise et session
  ```
- Prod (M1) : `created_at` et `updated_at` nullables, sans défaut ; reste du schéma de prod non
  mesuré (M7). (Corrigé par la prod : index, clé étrangère et empreinte des colonnes identiques à la
  dev ; table créée en prod le 2026-03-12 à 22:40:48 ; compteur 4 pour un plus grand id de 3 et 3
  lignes : ids 1 à 3, aucun favori n'a jamais été retiré en prod, aucune insertion n'a échoué ;
  `$Q` l. 6-9, 40, 44 et 51 ; dernière section.)
  `sed -n '5,6p' $P`
  ```
  favorites	created_at	timestamp	1	NULL	0
  favorites	updated_at	timestamp	1	NULL	0
  ```
- Dev : ids 1 et 2, compteur à 3, table recréée le 2026-08-17 15:07:58 : aucun favori retiré en dev
  depuis la restauration.
  `sed -n '/^M7d.*favorites/p' $F`
  ```
  M7d	favorites	3	2026-08-17 15:07:58	2
  ```

## Q2 — Modèle

- `app/Models/Favorite.php` : `$fillable` = `company_id`, `session_id`, `notes` ; relation
  `company()` ; ni `$casts`, ni fabrique, ni soft delete. `Company::favorites()` est un `hasMany`.
  `sed -n '10,22p' app/Models/Favorite.php` ; `sed -n 153,156p app/Models/Company.php`
- `session_id` ne porte ni une session Laravel ni un utilisateur, mais l'identifiant du cookie
  `ma_visitor_id` : un UUID posé au premier appel de `getVisitorId()`, pour 90 jours, jamais
  prolongé (le cookie n'est réécrit qu'à sa création) ; `peekVisitorId()` le lit sans le créer. Le
  rattachement à l'utilisateur attend ADR-002 (« en attente d'une décision produit »).
  `sed -n '20,51p' app/Http/Controllers/Concerns/HandlesVisitorCookie.php | grep -E 'function|return|cookie\(\)->queue|VISITOR_COOKIE_TTL'` ;
  `grep -n 'VISITOR_COOKIE_TTL_MINUTES' app/Support/CacheKeys.php` ; `grep -n -A2 '^## ADR-002' DECISIONS.md | tail -1`
  ```
  private function peekVisitorId(): ?string { return request()->cookie(self::VISITOR_COOKIE_NAME); }
  private function getVisitorId(): string { … if ($visitorId = request()->cookie($cookieName)) { return $visitorId; }
      $visitorId = Str::uuid()->toString(); cookie()->queue( $cookieName, $visitorId, CacheKeys::VISITOR_COOKIE_TTL_MINUTES, '/', null, …
  263:    const VISITOR_COOKIE_TTL_MINUTES = 129600; // 60 * 24 * 90 = 90 jours en minutes
  Date : 2026-04-06 · Statut : ⏳ en attente d'une décision produit
  ```

## Q3 — Écrivains

Inventaire : `git grep -n -e 'Favorite::' -e 'favorites' -e 'is_favorite' -- app` (écritures :
`OpportunitiesController.php:86, 89, 114-124`).

- W1 — `POST /api/opportunites/{companyId}/favorite` (`toggleFavorite`, groupe `throttle:60,1`) :
  entreprise non retirée exigée, note de 1000 caractères au plus ; supprime le favori du visiteur
  s'il existe, sinon le crée. Appelé par `Entreprises.tsx`, `EntrepriseDetails.tsx`,
  `Dashboard.tsx` et `MesDonnees.tsx` (`fetch`). Deux clics très rapprochés pourraient heurter
  l'index unique (A seul ; supposé, non rejoué : il faudrait écrire).
  `sed -n '71,99p' app/Http/Controllers/OpportunitiesController.php | grep -E "exists:companies|max:1000|getVisitorId|->delete\(\)|Favorite::create"` ;
  `sed -n 35,40p routes/web.php | grep -E "throttle|favorite'"` ; `git grep -n -F '/favorite' -- resources/js | cut -d: -f1,2`
  ```
  'company_id' => 'required|integer|exists:companies,id,deleted_at,NULL',   'notes' => 'nullable|string|max:1000',
  $sessionId = $this->getVisitorId();   $favorite->delete();   Favorite::create([
  Route::middleware('throttle:60,1')->group(function () {   Route::post('/api/opportunites/{companyId}/favorite', …
  resources/js/pages/Dashboard.tsx:37 · EntrepriseDetails.tsx:214 · Entreprises.tsx:181, 210 · MesDonnees.tsx:98
  ```
- W2 — `PATCH /api/opportunites/{companyId}/favorite/note` (`updateFavoriteNote`) : `notes`.
  `sed -n 105,125p app/Http/Controllers/OpportunitiesController.php | grep -E 'getVisitorId|update\('`
- W3 — cascade de `companies:purge` (`forceDelete()` d'une entreprise retirée depuis 90 jours,
  `opportunity_scores.md`, Q3 W4). Aucun autre écrivain.
- Le cookie est posé par la première écriture, mais aussi par la première lecture de la liste
  Opportunités (`GET /api/opportunites`), de son export et de `/mes-donnees`, qui appellent
  `getVisitorId()`, contre la règle écrite dans le trait (« À utiliser en LECTURE … `peekVisitorId()` »).
  `git grep -n -e 'getVisitorId()' -e 'peekVisitorId()' -- app/Http/Controllers | grep -v Concerns | cut -c1-110` ;
  `grep -n -E 'public function' app/Http/Controllers/OpportunitiesController.php | sed -n '3,7p'` ; `sed -n 15,18p app/Http/Controllers/Concerns/HandlesVisitorCookie.php`
  ```
  CarteController.php:264: $visitorId = $this->peekVisitorId();
  MesDonneesController.php:27: $visitorId = $this->getVisitorId();
  OpportunitiesController.php:52 (list) · :79 (toggleFavorite) · :112 (updateFavoriteNote) · :133 (exportCsv) : $this->getVisitorId()
  SavedSearchController.php:38, 82: $this->getVisitorId()
  * ⚠️ À utiliser en LECTURE (« ce visiteur a-t-il des données à afficher ? »).
  * `getVisitorId()` pose un cookie : l'appeler au chargement d'une page publique en poserait un à tout le monde, …
  ```

## Q4 — Lecteurs

- Liste Opportunités et son export (`GET /api/opportunites`, `…/export`) : filtre « favoris
  uniquement » (`whereHas('favorites')` du visiteur) et colonnes `is_favorite`, `favorite_note`
  injectées par ligne, hors cache (`CompanyRepository.php:401-404, 516-524`). (Corrigé après
  relecture (1) : l'export n'a aucune colonne de favori et ne lit les favoris que par ce filtre ;
  l'étoile et la note ne sont ajoutées qu'à la liste paginée.)
- Tableau de bord : `is_favorite` injecté hors cache dans le top 10 (`DashboardController.php:23-34`).
  Analytics : même injection (`AnalyticsController.php:43-54`) dans un top 10 que la page n'affiche
  pas (interne ; B seul pour les favoris, vérifié pour tout le top 10, `opportunity_scores.md`, Q4 L4).
- Fiche entreprise : prop `isFavorite` (`CompanyController.php:109-111`). Mes données : prop
  `favoris`, entreprises non retirées seulement, avec la note (`MesDonneesController.php:27-57`).
- Aucun cache partagé : l'invariant « hors cache » de `CLAUDE.md` est tenu. Aucun test.
  `git grep -n -e 'Favorite::where' -- app | cut -d: -f1,2` ; `git grep -l -E 'Favorite|favorites' -- tests`
  ```
  AnalyticsController.php:47 · CompanyController.php:111 · DashboardController.php:27 · MesDonneesController.php:30 · OpportunitiesController.php:81, 114 · CompanyRepository.php:516
  (aucun test)
  ```

## Q5 — Fraîcheur

- Aucun cron, aucun cache. Un favori n'est visible que tant que vit le cookie qui porte son
  `session_id` : au plus 90 jours après la pose du cookie, sans prolongation (Q2) ; rien ne purge les
  lignes devenues invisibles. Un favori d'une entreprise retirée est masqué par Mes données, puis
  supprimé par la purge 90 jours après (0 en dev et en prod, M5).

## Q6 — Historique

- 2025-12-11 (`0b32e3e`) : `session_id` = `session()->getId()`, perdu à chaque nouvelle session.
  2026-03-08 (`d3c0788`) : cookie `ma_visitor_id` d'un an dans `OpportunitiesController` ;
  2026-03-10 (`6950d49`) : même cookie d'un an dans `MesDonneesController`. 2026-03-16 (`a61da44`) :
  90 jours dans `OpportunitiesController`. 2026-04-01 (`b4be543`) : 90 jours dans
  `MesDonneesController` ; le soir même (`663fb60`), durée dans `CacheKeys` et trait
  `HandlesVisitorCookie`. Écart A/B tranché : A datait les 90 jours du 2026-04-01, B du 2026-03-16 ;
  les deux sont justes, chacun pour une route : la route des favoris pose 90 jours depuis le
  2026-03-16, `/mes-donnees` posait un an jusqu'au 2026-04-01. Dates de mise en prod non lues.
  `git show 0b32e3e:app/Http/Controllers/OpportunitiesController.php | grep -n 'session()->getId()' | head -1` ;
  `git log --format='%h %ad %s' --date=iso -S'60 * 24 * 365' -- app | cut -c1-60` ; `git log --format='%h %ad %s' --date=iso -S'60 * 24 * 90' -- app | cut -c1-60` ;
  `git show a61da44 --format= -- app/Http/Controllers/OpportunitiesController.php | grep -E '^[-+].*cookie\(\)->queue'` ;
  `git show b4be543 --format= -- app/Http/Controllers/MesDonneesController.php | grep -E '^[-+].*cookie\(\)->queue'`
  ```
  112:            $sessionId = session()->getId();
  b4be543 2026-04-01 22:35:39 +0200 · a61da44 2026-03-16 22:40:39 +0100 · 6950d49 2026-03-10 16:17:14 +0100 · d3c0788 2026-03-08 11:19:39 +0100   (1 an)
  663fb60 2026-04-01 23:13:18 +0200 · b4be543 2026-04-01 22:35:39 +0200 · a61da44 2026-03-16 22:40:39 +0100   (90 jours)
  -        cookie()->queue($cookieName, $visitorId, 60 * 24 * 365);   +        cookie()->queue($cookieName, $visitorId, 60 * 24 * 90);   (a61da44, favoris)
  -        cookie()->queue($cookieName, $visitorId, 60 * 24 * 365);   +        cookie()->queue($cookieName, $visitorId, 60 * 24 * 90);   (b4be543, Mes données)
  ```

## Q7 — Mesures de prod

- 3 lignes, 2 visiteurs, créées du 2026-04-08 18:40:29 au 2026-10-16 12:55:34, aucune modifiée,
  aucune note ; aucune entreprise absente ni retirée (M5, M6, relevé du 2026-10-20).
  `grep '^favorites' $R | cut -c1-130` ; `sed -n '91p;95p' $P`
  ```
  18:favorites	{"lignes":3,"taille_mo":0.06,"colonnes":{"id":3,"company_id":3,"session_id":3,"notes":0,…
  favorites	3	0	0	0
  favorites	3	2	2026-04-08 18:40:29	2026-10-16 12:55:34	0
  ```
- Dev (copie du 2026-08-17, supposée) : 2 lignes d'un seul visiteur, créées le 2026-04-08 18:40:29
  et le 2026-04-15 08:49:42, sans note, jamais modifiées ; ce visiteur a écrit pour la première fois
  il y a plus de 90 jours (M15 sur dev).
  `sed -n '74p;78p' $D` ; `sed -n '/^M15/p' $F`
  ```
  favorites	2	0	0	0
  favorites	2	1	2026-04-08 18:40:29	2026-04-15 08:49:42	0
  M15	2	0	2026-04-08 18:40:29	2026-04-15 08:49:42	1	0
  ```
- Mesures de production qui manquent (numérotation commune aux six fichiers, à la suite de M1 à M6
  de `complement-scores.sql`, regroupées dans `database/audit/complement-scores-fusion.sql`, sortie
  de dev `$F`) :
  - **M7** — index et compteur `AUTO_INCREMENT` de la table en prod : combien de favoris ont été
    retirés (compteur au-dessus du plus grand id), l'unique est-il là ? Dev : compteur 3 pour 2
    lignes. Faite : aucun retiré, unique présent (dernière section).
  - **M15** — une ligne par visiteur, sans identifiant : favoris, recherches, première et dernière
    écriture, première écriture vieille de plus de 90 jours, notes. Tranche : les deux favoris
    d'avril sont-ils d'un même visiteur, et ce visiteur a-t-il écrit depuis (cookie encore vivant) ?
    Faite : oui et oui, le 2026-08-20 (dernière section) ; reste non mesurable en base : la date de
    pose de chaque cookie et son effacement éventuel par le navigateur.

## Q8 — Fiabilité

- (1) **Favoris perdus à l'expiration du cookie.** Supposé (déduit : la dev est la copie de la prod
  au 2026-08-17 et y porte les deux favoris d'avril, d'un seul visiteur ; la prod a 3 lignes pour 2
  visiteurs) : 2 des 3 favoris de prod sont ceux d'un visiteur dont le cookie, posé au plus tard le
  2026-04-08 par la route des favoris (90 jours), a expiré au plus tard vers le 2026-07-07 ; seul un
  cookie d'un an, posé avant le 2026-03-16 par cette route ou avant le 2026-04-01 par
  `/mes-donnees` (Q6), les garderait visibles. Les lignes restent en base, invisibles. Cause :
  identité par cookie de navigateur, sans prolongation ni compte (ADR-002 en attente). Prod : M15.
  (Corrigé par la prod : les deux favoris d'avril sont bien d'un même visiteur, qui a enregistré une
  recherche le 2026-08-20 sous le même identifiant, 134 jours après le 2026-04-08 (M15, `$Q` l.
  185) ; son cookie, qui ne se prolonge jamais, est donc un cookie d'un an, posé entre le 2026-03-08
  et le 2026-04-08 : ses favoris restent visibles jusqu'au 2027-04-08 au plus tard. Le troisième
  favori (2026-10-16) est le seul écrit de son visiteur (l. 187) : cookie de 90 jours au plus,
  favori invisible au plus tard vers le 2027-01-14. Supposé dans les deux cas : cookie gardé par le
  navigateur, date de pose inconnue. Aucun favori de prod n'est donc encore perdu par
  l'expiration ; le défaut reste pour tout cookie de 90 jours.) (Corrigé après relecture (2) : être
  le seul écrit de son visiteur ne borne pas l'âge du cookie du troisième favori, qu'une visite de la
  liste ou de Mes données a pu poser plus tôt, pour un an avant le passage à 90 jours : invisible au
  plus tard vers le 2027-01-14 s'il est de 90 jours, plus tard sinon, non mesurable en base. Corrigé
  après relecture (3) : autre cause, un changement de la clé de l'application, qui chiffre le cookie
  et rendrait illisibles tous les identifiants d'un coup ; le même identifiant écrit le 2026-04-08
  puis le 2026-08-20 montre qu'elle n'a pas changé entre ces deux dates.) Rattachement : nouveau
  (ADR-002, décision en attente, sans issue).
- (2) **Cookie posé à la simple lecture** de la liste Opportunités, de son export et de Mes données
  (Q3) : la durée de 90 jours court dès cette visite, si bien qu'un favori créé ensuite expire plus
  tôt que sa date de création ne le laisse croire ; contraire à la règle du trait. Rattachement :
  nouveau (interne).
- (3) **Défaut de sécurité (faible) : favoris et notes d'un compte visibles par un autre compte du
  même navigateur.** Toutes les pages exigent une connexion (groupe `auth` de `routes/web.php`),
  mais favoris et notes libres (1000 caractères au plus, Q3) sont rangés sous le cookie
  `ma_visitor_id` du navigateur, lié à aucun compte, que la déconnexion n'efface pas : aucun code de
  l'application ne l'oublie, et la déconnexion de Fortify (paquet d'authentification de Laravel),
  que l'application ne remplace pas, ne vide que la session. Deux comptes qui se servent du même
  navigateur voient donc la liste et les notes l'un de l'autre, et peuvent les modifier ou les
  retirer (Q3). Latent : 3 favoris sans note en prod (M15), rien d'exposé aujourd'hui. Relevé par la
  relecture neutre du 2026-10-24 (gardée hors dépôt) ; décision de l'utilisateur du 2026-10-25 :
  réparation de la section D1e, sans issue, rattachée à ADR-002 (`DECISIONS.md`). Rattachement :
  réparation R59 (`database/audit/reparations.md`), avec R57.
  `sed -n 14p routes/web.php` ; `git grep -n ma_visitor_id -- app` ;
  `git grep -n -i -e 'Cookie::forget' -e 'withoutCookie' -e 'forget(' -e 'expire' -- app/Http/Controllers/Concerns/HandlesVisitorCookie.php app/Http/Controllers/Auth app/Http/Middleware` ;
  `grep -n -A10 'public function destroy' vendor/laravel/fortify/src/Http/Controllers/AuthenticatedSessionController.php` ;
  `git grep -n -e 'LogoutResponse' -e 'Fortify::' -- app` (2026-10-25, 09:53 UTC)
  ```
  Route::middleware('auth')->group(function () {
  AnalyticsController.php:43 · Company/CompanyController.php:109 · Concerns/HandlesVisitorCookie.php:10 · DashboardController.php:23
  (vide)
  destroy() : $this->guard->logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
  FortifyServiceProvider.php:46 Fortify::loginView(…) · :59 Fortify::username()   (aucune LogoutResponse)
  ```

## Q9 — Conséquences

- L'utilisateur perd ses favoris et leurs notes sans avertissement, 90 jours au plus après sa
  première visite de la liste Opportunités, de Mes données ou son premier favori (Q8 (1), (2)) ;
  en prod, aucun favori n'est encore perdu (supposé) : un cookie d'un an jusqu'en avril 2027, un de
  90 jours jusqu'en janvier 2027 (M15). (Corrigé après relecture (2) : le second, s'il est de 90
  jours.)
- Un favori ne suit ni l'utilisateur ni un autre navigateur ou poste ; deux personnes du même
  navigateur partagent la même liste ; le filtre « favoris uniquement », l'étoile et Mes données
  suivent le cookie, pas le compte (ADR-002).
- Un autre compte connecté sur le même navigateur voit, modifie ou retire les favoris et les notes du
  premier, la déconnexion ne changeant pas de visiteur (Q8 (3)) ; en prod, rien d'exposé (3 favoris
  sans note, M15).

## Mesures de production du 2026-10-24

`database/audit/complement-scores-fusion.sql` (M7 à M15), lancée en prod en lecture seule, avec
l'accord de l'utilisateur, le 2026-10-24 (samedi) de 16:38:31 à 16:42:45 UTC (18:38 à 18:42 Paris) ;
sortie `$Q` = `database/audit/complement-scores-fusion-prod.txt` (187 lignes, numéros cités). Hors
du créneau de son en-tête ; les crons qui pouvaient tourner (`enrich:annuaire`,
`bodacc:reenrich-cession-naf`, supposé) n'écrivent pas cette table, et aucun cron ne l'écrit ; un
visiteur pouvait en revanche ajouter ou retirer un favori pendant la mesure (M7d et M15 donnent
3 favoris, cohérents). Aucune valeur de `session_id` ni de note ne sort. Mesures de cette table :
M7, M15.

- **M7, schéma et compteur.** Index (unique `(company_id, session_id)`), clé `CASCADE` et empreinte
  des colonnes identiques à la dev (`opportunity_scores.md`, dernière section, pour la comparaison
  des six tables) ; table créée en prod le 2026-03-12 à 22:40:48 ; compteur 4, plus grand id 3, et
  3 favoris (M15) : ids 1 à 3, aucun favori retiré ni insertion en échec en prod. Ferme la question
  M7 de Q7.
  `sed -n '6,9p;40p;44p;51p' $Q`
  ```
  M7a favorites favorites_company_id_index 0 company_id | favorites_company_id_session_id_unique 1 company_id,session_id | favorites_session_id_index 0 session_id | PRIMARY 1 id
  M7b	favorites	favorites_company_id_foreign	companies	CASCADE
  M7c	favorites	6	1327197977
  M7d	favorites	4	2026-03-12 22:40:48	3
  ```
- **M15, visiteurs.** Trois visiteurs pour 3 favoris et 2 recherches : le premier a écrit 2 favoris
  et 1 recherche, du 2026-04-08 18:40:29 au 2026-08-20 08:29:39, sans note, première écriture vieille
  de plus de 90 jours ; le deuxième, 1 recherche le 2026-08-21 15:50:42 ; le troisième, 1 favori le
  2026-10-16 12:55:34. Lecture vérifiée contre la requête : une ligne par `session_id` sur l'union
  des deux tables, `premiere_ecriture_il_y_a_plus_de_90_jours` compare la première écriture à
  `NOW()` − 90 jours, sans lire le cookie. Le même identifiant écrit le 2026-04-08 et le 2026-08-20
  prouve un cookie vivant 134 jours, donc d'un an (Q2 : jamais prolongé). Tranche Q8 (1) ; ferme la
  question M15 de Q7.
  `sed -n '184,187p' $Q`
  ```
  mesure	favoris	recherches	premiere_ecriture	derniere_ecriture	premiere_ecriture_il_y_a_plus_de_90_jours	notes
  M15	2	1	2026-04-08 18:40:29	2026-08-20 08:29:39	1	0
  M15	0	1	2026-08-21 15:50:42	2026-08-21 15:50:42	0	0
  M15	1	0	2026-10-16 12:55:34	2026-10-16 12:55:34	0	0
  ```
- Précisé dans le corps : Q1 (schéma, création et compteur de prod), Q7 (liste des mesures), Q8 (1),
  Q9.


## Q10 — Aucun chantier B1

- « Aucun » tient : 3 lignes, défauts tenant à l'identité par cookie (ADR-002) et au code. Le
  retrait de l'index `company_id`, redondant, est possible (la clé étrangère resterait servie par
  l'index unique `(company_id, session_id)`, M7a) mais sans gain (0.06 Mo ; dev : lu 2 fois en
  10 h, M18 sur dev) : à ne pas faire. (Corrigé par la prod : aucune lecture par cet index en
  2 j 6 h 37 min de service ; M18, `$T` l. 12.)

## Q10 — Remplacement de `session_id` par l'utilisateur (ADR-002 ; commun avec `saved_searches`)

- Touche : `favorites.session_id` (`varchar(255)`, index unique `(company_id, session_id)`, index
  `session_id`) et `saved_searches.session_id` (`varchar(64)`, index unique `(session_id, name)`),
  remplacés par un `user_id` (clé vers `users`).
- Casse (liste exhaustive) : `git grep -n -e "session_id" -e "_visitor_id" -e "visitorId" -e "getVisitorId\|peekVisitorId" -e "ma_visitor_id" -- app routes resources/js tests database/migrations`
  - Trait `HandlesVisitorCookie.php:8-51` et ses utilisateurs : `OpportunitiesController.php:52, 79-96,
    112-124, 133`, `MesDonneesController.php:27-57`, `SavedSearchController.php:38-82`,
    `CarteController.php:262-274`.
  - Lecteurs du cookie qui n'emploient pas le trait, absents de l'inventaire prévu par ADR-002
    (« `git grep -l HandlesVisitorCookie -- app` ») : `DashboardController.php:23-34`,
    `Company/CompanyController.php:109-111`, `AnalyticsController.php:43-54`.
  - `CompanyRepository.php:401-404` (filtre « favoris uniquement »), `:513-524` (étoile et note de
    la liste) ; modèles `Favorite.php:12`, `SavedSearch.php:16` ; `CacheKeys.php:263` ; migrations
    `2025_12_11_181803_create_favorites_table.php:17-23`, `2026_08_14_000101_create_saved_searches_table.php:35-50` ;
    commentaire `SavedSearches.tsx:68-75` ; test `SavedSearchFamillesMigrationTest.php:19` ; requêtes
    d'audit `complement-scores.sql` M5 et M6, `complement-scores-fusion.sql` M15 (lisent
    `session_id`) ; `DECISIONS.md` (ADR-002).
  - Données : les lignes existantes ne portent qu'un identifiant de cookie. Toutes les routes sont
    sous `auth` (`routes/web.php:14`) : une ligne se rattache à la requête suivante de l'utilisateur
    connecté qui présente ce cookie. Un utilisateur à deux navigateurs donnera des conflits sur
    l'index unique (même entreprise en favori, même nom de recherche) et peut dépasser le plafond
    de 50 recherches (`SavedSearchController.php:33, 47`) : fusion à prévoir. Les lignes des cookies
    expirés ne seront jamais rattachées.
- Préalables : décision ADR-002 (option A recommandée) ; rattachement avant tout retrait de
  `session_id` ; sans sauvegarde (#125 abandonnée), supprimer les lignes jamais rattachées est
  définitif (prod : 3 favoris de 2 visiteurs, 2 recherches de 2 visiteurs, M15) ; aucun test des
  favoris aujourd'hui : en écrire avant.
- Façon de le mener : en deux livraisons (ajout de `user_id` et rattachement, puis bascule des
  lectures et retrait de `session_id` et du trait) ; migrations instantanées sur 3 et 2 lignes, à
  l'étape 5 de `deploy.sh` ; ni lot, ni enjeu de verrou ou de place.

## Relecture neutre du 2026-10-24

1. **Imprécise** — Lue par : « liste Opportunités et son export (filtre « favoris uniquement »,
   colonnes `is_favorite` et `favorite_note`) ». L'export n'a aucune colonne de favori : il ne lit
   les favoris que par le filtre ; l'étoile et la note ne sont ajoutées qu'à la liste paginée.
   Correction : « liste Opportunités (filtre « favoris uniquement », colonnes `is_favorite` et
   `favorite_note`) et son export (filtre seulement) ». Même correction dans les preuves, Q4.
   `sed -n 137,156p app/Http/Controllers/OpportunitiesController.php | tr -d ' \n'` ; `sed -n 513,524p app/Repository/CompanyRepository.php | grep -n -E "is_favorite|favorite_note"`
   ```
   $header=['SIREN','Nom','Ville','CodePostal','Secteur(NAF)','Activité','Effectifs','StatutSanté','DateProcédure','Score','Niveau','ConfianceScore','DonnéesPappers','ValorisationMin(€)','ValorisationMédiane(€)','ValorisationMax(€)','ConfianceValorisation','DateCréation',];
   11: $company->is_favorite = !is_null($fav);   12: $company->favorite_note = $fav?->notes;
   ```
   Corrigée : fiche (Lue par) et preuves Q4. Vérifié le 2026-10-25 par
   `sed -n 137,156p app/Http/Controllers/OpportunitiesController.php | grep -c -i -E "favori|is_favorite|favorite_note"` (0).
2. **Imprécise** — Fiabilité (1) : « le troisième (2026-10-16), seul écrit de son visiteur, dépend d'un
   cookie de 90 jours au plus et disparaîtra au plus tard vers le 2027-01-14 ». Être le seul écrit ne
   borne pas l'âge du cookie : une simple visite de la liste Opportunités ou de Mes données pose le
   cookie (défaut (2)), et jusqu'à la mise en prod du passage à 90 jours (code du 2026-03-16 pour la
   liste, du 2026-04-01 pour Mes données, dates de mise en prod non lues) elle posait un cookie d'un
   an. Correction : « dépend d'un cookie posé au plus tard le 2026-10-16 : invisible au plus tard
   vers le 2027-01-14 s'il est de 90 jours, plus tard s'il a été posé pour un an par une visite
   d'avant le passage à 90 jours (non mesurable en base) ». Preuves Q6 (`a61da44`, `b4be543`).
   Corrigée : fiche (1) et preuves Q8 (1), Q9.
3. **Imprécise** — Fiabilité (1) : « Quand le cookie expire, ou que le navigateur l'efface, favoris et
   notes disparaissent de l'écran ». Une autre cause manque : le cookie est chiffré par la clé de
   l'application (seuls `appearance` et `sidebar_state` en sont exclus) ; un changement d'`APP_KEY`
   rend illisibles tous les `ma_visitor_id`, et chaque visiteur reçoit un nouvel identifiant :
   favoris et recherches disparaissent tous d'un coup. Le même identifiant écrit le 2026-04-08 puis
   le 2026-08-20 (M15) montre que la clé n'a pas changé entre ces deux dates. Correction : ajouter
   « ou que la clé de l'application change (cookie chiffré) ».
   `sed -n 25p bootstrap/app.php` ; `sed -n 38,47p app/Http/Controllers/Concerns/HandlesVisitorCookie.php | tr -d ' \n'`
   ```
           $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
   cookie()->queue($cookieName,$visitorId,CacheKeys::VISITOR_COOKIE_TTL_MINUTES,'/',null,config('session.secure',false),true,false,'lax'
   ```
   Corrigée : fiche (1) et preuves Q8 (1). Vérifié le 2026-10-25 par `sed -n 25p bootstrap/app.php`.

## Mesures de production du 2026-10-25

`database/audit/complement-scores-relecture.sql` (M16 à M23), demandée par la relecture neutre,
lancée en prod en lecture seule, avec l'accord de l'utilisateur, le 2026-10-25 (dimanche) de
03:52:33 à 03:54:50 UTC (04:52 à 04:54 Paris, heure d'hiver) ; sortie `$T` (49 lignes, numéros
cités), sortie de dev `$G`. M18 lit les compteurs d'usage des index du serveur
(`performance_schema`), qui courent depuis son démarrage, 196621 s plus tôt (2 j 6 h 37 min, le
2026-10-22 vers 21:16 UTC, déduit) ; aucune tâche n'écrit la table. Aucune valeur de `session_id`
ni de note ne sort. Mesure de cette table : M18.

- **M18, usage des index** (Q10 « Aucun chantier B1 », index `company_id` redondant). En 2 j 6 h
  37 min de service : l'index `company_id` n'a servi aucune lecture, l'index unique
  `(company_id, session_id)` 5, l'index `session_id` aucune, la clé primaire 1 ; parcours de la
  table sans index : 12 lignes lues. Sur 3 lignes, MySQL préfère parcourir la table (supposé).
  L'index redondant ne sert pas, mais son retrait reste sans gain (0.06 Mo) : la conclusion de Q10
  tient. Dev : 2, 3, 2, 9 et 17 (`$G`).
  `sed -n '11,15p' $T`
  ```
  M18	favorites	NULL	12	12
  M18	favorites	favorites_company_id_index	0	0
  M18	favorites	favorites_company_id_session_id_unique	5	5
  M18	favorites	favorites_session_id_index	0	0
  M18	favorites	PRIMARY	1	1
  ```
- Précisé dans le corps : Q10 (« Aucun chantier B1 »).

## Écarts A/B tranchés par la fusion (2026-10-24)

Liste des écarts entre les relevés indépendants A et B (gardés hors dépôt) qui portent sur cette table : 4 des 34 de la fusion, numérotés comme elle. Chacun a été tranché par une commande, dont la sortie est à la question citée ; seuls certains y portent la mention « Écart A/B tranché ». Ajoutée le 2026-10-25 après la revue. Les mesures de production versées plus haut priment sur ce qu'elles corrigent (« Corrigé par la prod »).

29. favorites Q6 — cookie de 90 jours depuis le 2026-04-01 (A) ou le 2026-03-16 (B) : les deux, par route (favoris `a61da44` 2026-03-16, Mes données `b4be543` 2026-04-01).
30. favorites Q4 — `is_favorite` injecté dans un top 10 qu'Analytics n'affiche pas (B seul) : vérifié (aucun favori ni `topOpportunities` dans `Analytics.tsx`).
31. favorites Q1 — index `company_id` redondant avec l'unique (A seul) : vérifié (préfixe de `(company_id, session_id)`).
32. favorites Q3 — deux clics rapprochés contre l'index unique (A seul) : reste supposé (il faudrait écrire).
