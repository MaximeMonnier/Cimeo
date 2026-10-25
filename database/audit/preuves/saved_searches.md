# saved_searches

Preuves fusionnées des relevés A et B (#290, étape 3 de `database/audit/METHODE.md`), 2026-10-24.
Sources : relevé A (mesures de dev de 14:24 à 15:01 UTC) et relevé B (14:25 à 15:15 UTC), gardés
hors dépôt ; fusion : chaque écart tranché par une commande lancée de 15:24 à 16:15 UTC, heure
donnée avec chaque extrait. `$DB` = `{ echo 'SET SESSION TRANSACTION READ ONLY; SET time_zone = "+00:00"; SET SESSION information_schema_stats_expiry = 0;'; cat; } | docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; une requête s'écrit
`echo "…" | $DB`. Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, le
2026-10-20 à 08:16 UTC) ; `$P` = `database/audit/complement-scores-prod.txt` (M1 à M6, lancée vers
14:22 UTC le 2026-10-24) ; `$Q` = `database/audit/complement-scores-fusion-prod.txt` (M7 à M15,
2026-10-24 de 16:38:31 à 16:42:45 UTC ; lecture : dernière section). Dev : `$D` = sortie de dev de
`complement-scores.sql` (2026-10-24, 14:17
UTC) et `$F` = sortie de dev de `database/audit/complement-scores-fusion.sql` (M7 à M15, 2026-10-24
de 15:49:19 à 15:49:44 UTC), gardées hors dépôt. Heures en UTC, sauf « Paris » ; l'application
tourne en UTC (`config/app.php`). Un chiffre de dev est marqué « dev ». Table vide en dev, 2 lignes
en prod : les faits portent surtout sur le schéma et le code. Aucune valeur de `session_id`, `name`
ni `query` ne sort ici. Commandes lancées depuis la racine du dépôt.

## Q1 — Schéma

- 6 colonnes (dev, 15:39) : `session_id` `varchar(64)` obligatoire, `name` `varchar(60)`
  obligatoire, `query` text obligatoire ; index unique `(session_id, name)` ; ni clé étrangère ni
  autre index. Collation `utf8mb4_unicode_ci` : la comparaison de `name` ignore la casse et les
  accents (A seul ; vérifié).
  `echo "SELECT GROUP_CONCAT(CONCAT(column_name, ' ', column_type, IF(is_nullable = 'NO', ' NN', '')) ORDER BY ordinal_position SEPARATOR ' | ') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'saved_searches'; SELECT index_name, IF(non_unique = 0, 'unique', ''), GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'saved_searches' GROUP BY index_name, non_unique;" | $DB` (15:39) ;
  `echo "SELECT column_name, collation_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'saved_searches' AND column_name IN ('session_id', 'name'); SELECT _utf8mb4'Test' COLLATE utf8mb4_unicode_ci = _utf8mb4'test', _utf8mb4'Énergie' COLLATE utf8mb4_unicode_ci = _utf8mb4'energie';" | $DB` (15:34)
  ```
  id bigint unsigned NN | session_id varchar(64) NN | name varchar(60) NN | query text NN | created_at timestamp | updated_at timestamp
  PRIMARY unique id | saved_searches_session_id_name_unique unique session_id,name
  name utf8mb4_unicode_ci | session_id utf8mb4_unicode_ci
  1	1
  ```
- Une migration (`ffed7f7`, 2026-08-14, lot 29 en dev) ; seul changement ultérieur : commentaires
  (`5d996dc`). Elle dit `session_id` = cookie visiteur, « même mécanique que `favorites` ».
  `git log --follow --format='%h %ad' --date=short -- database/migrations/2026_08_14_000101_create_saved_searches_table.php` ;
  `sed -n 23,25p database/migrations/2026_08_14_000101_create_saved_searches_table.php`
  ```
  5d996dc 2026-09-22
  ffed7f7 2026-08-14
   * `session_id` = cookie visiteur `ma_visitor_id` (trait `HandlesVisitorCookie`), même
   * mécanique que `favorites`. ⚠️ Système temporaire : à migrer vers `user_id` quand l'auth
   * multi-utilisateurs arrivera (ADR-002) — la colonne se remplace, la table reste.
  ```
- Prod (M1) : `created_at` et `updated_at` nullables, sans défaut ; reste du schéma de prod non
  mesuré (M7). (Corrigé par la prod : index et empreinte des colonnes identiques à la dev ; table
  créée en prod le 2026-08-17 à 12:52:49, par sa migration ; compteur 4 pour un plus grand id de 3
  et 2 recherches (M15) : un identifiant absent, une recherche supprimée ou une insertion en échec ;
  `$Q` l. 16-17, 46 et 53 ; dernière section.)
  `sed -n '10,11p' $P`
  ```
  saved_searches	created_at	timestamp	1	NULL	0
  saved_searches	updated_at	timestamp	1	NULL	0
  ```
- Dev : 0 ligne, compteur à 2, table recréée le 2026-08-17 15:08:12 : une ligne créée puis
  supprimée, ou une insertion en échec, depuis la restauration ; ou un compteur porté par le dump
  lui-même (supposé dans les trois cas : `CREATE TABLE … AUTO_INCREMENT=n` d'un dump garde le
  compteur de la source). A et B concordent sur le compteur, pas sur sa cause (supposée).
  (Précisé par la prod : la table de prod existe depuis le 2026-08-17 12:52:49, deux heures avant la
  restauration de la dev (15:08:12), et la prod a perdu un identifiant sur trois ; un dump de prod
  pris après la création et la suppression d'une première recherche donnerait exactement la table
  de dev, vide au compteur 2 ; reste supposé, la source du dump n'étant pas tracée ; `$Q` l. 53.)
  `sed -n '/^M7d.*saved_searches/p' $F`
  ```
  M7d	saved_searches	2	2026-08-17 15:08:12	NULL
  ```

## Q2 — Modèle

- `app/Models/SavedSearch.php` : `$fillable` = `session_id`, `name`, `query` ; ni relation ni
  `$casts`. `session_id` = même cookie `ma_visitor_id` que `favorites` (90 jours, jamais prolongé,
  `favorites.md` Q2). `query` est la query string normalisée par `SavedSearchRequest` (paramètres
  permis `ALLOWED_PARAMS`, valeurs non vides), jamais une URL.
  `sed -n 13,20p app/Models/SavedSearch.php` ; `grep -n -E "ALLOWED_PARAMS = |function normalizedQuery|function searchName" app/Http/Requests/SavedSearchRequest.php`
  ```
  34:    private const ALLOWED_PARAMS = [   80:    public function searchName(): string   92:    public function normalizedQuery(): string
  ```

## Q3 — Écrivains

Écrivains et lecteurs : `git grep -n -e 'SavedSearch\b' -e 'SavedSearch::' -e 'saved_searches' -e 'savedSearches' -e 'recherches-sauvegardees' -e 'saved-searches' -- app routes resources/js bootstrap database/migrations`
: écritures `SavedSearchController.php:53, 65, 74` et
`ExpandSavedSearchFamillesCommand.php:42-62` ; lectures `CarteController.php:242, 262-274` et
`SavedSearchController.php:43, 47` ; front `resources/js/components/carte/SavedSearches.tsx:126, 133,
145, 161` et `resources/js/pages/Carte.tsx:1108, 2225` ; routes `routes/web.php:27-29`.

- W1 — `POST /recherches-sauvegardees` (`SavedSearchController::store`) : plafond de 50 recherches
  par visiteur (une recherche du même nom ne compte pas), `updateOrCreate` sur `(session_id, name)`
  de la `query` normalisée. W2 — `PATCH /recherches-sauvegardees/{savedSearch}` (`update`,
  renommage) ; W3 — `DELETE …/{savedSearch}` (`destroy`) ; propriété vérifiée par `session_id`, 404
  sinon. Appelés par `SavedSearches.tsx` (`form.post`, `router.patch`, `router.delete`).
  `sed -n 27,29p routes/web.php | cut -c1-110` ; `sed -n '36,83p' app/Http/Controllers/SavedSearchController.php | grep -E 'MAX_PER_VISITOR|updateOrCreate|->update\(|->delete\(\)|abort_unless'`
  ```
  Route::post('/recherches-sauvegardees', [SavedSearchController::class, 'store'])->name('saved-searches.store');
  Route::patch('/recherches-sauvegardees/{savedSearch}', [SavedSearchController::class, 'update']) …   Route::delete('/recherches-sauvegardees/{savedSearch}', …
  if (! $existing && SavedSearch::where('session_id', $visitorId)->count() >= self::MAX_PER_VISITOR) {
  SavedSearch::updateOrCreate( ['session_id' => $visitorId, 'name' => $name], ['query' => $request->normalizedQuery()], );
  $savedSearch->update(['name' => $request->searchName()]);   $savedSearch->delete();   abort_unless($savedSearch->session_id === $this->getVisitorId(), 404);
  ```
- Le renommage n'est soumis à aucune règle d'unicité : renommer vers un nom déjà pris heurte l'index
  unique (exception, supposé : non rejoué, il faudrait écrire). Enregistrer « test » quand « Test »
  existe met à jour la requête de « Test » sans changer son nom, la comparaison ignorant la casse
  (Q1 ; `updateOrCreate` ne remplit les attributs de recherche qu'à la création) (A seul ; code et
  collation vérifiés, écriture non rejouée). (Corrigé après relecture (1) : le menu prévient avant
  l'envoi, « Une recherche porte déjà ce nom — elle sera remplacée. », et son bouton devient
  « Remplacer », sa comparaison ignorant la casse ; le remplacement n'est silencieux que pour deux
  noms qui ne diffèrent que par les accents, « Énergie » et « Energie », que la collation confond et
  le menu non.)
  `sed -n '62,67p' app/Http/Requests/SavedSearchRequest.php`
  ```
  public function rules(): array { return [ 'name' => ['required', 'string', 'max:60'], 'query' => ['nullable', 'string', 'max:'.self::MAX_QUERY_LENGTH], ];
  ```
- W4 — `saved-searches:expand-familles --before=<date>` (manuel, ADR-008) : réécrit par `chunkById`
  la `query` des recherches créées avant la date dont un slug de famille a éclaté. Sans objet en prod
  (supposé : recherches créées les 2026-08-20 et 21, après ADR-008, fusionné sur `main` le 2026-08-19
  à 21:32 Paris ; aucune modifiée, M6). Aucun cron n'écrit la table ; la migration
  `migrate_famille_labels_to_slugs` ne la traite pas (`TABLES = ['vendeur_potentiels', 'sirene_entreprises']`).
  `sed -n '42,62p' app/Console/Commands/ExpandSavedSearchFamillesCommand.php | grep -E "where\('created_at'|chunkById|->update\("` ;
  `git log --format='%h %ad %s' --date=iso -- app/Console/Commands/ExpandSavedSearchFamillesCommand.php | cut -c1-60` ; `git merge-base --is-ancestor 7740c1b c01cef4 && echo contenu` ;
  `git log -1 --format='%h %ad' --date=iso c01cef4`
  ```
  SavedSearch::where('created_at', '<', $before) ->chunkById(200, function ($searches) use (…) {   $search->update(['query' => $rewritten]);
  5d996dc 2026-09-22 10:00:17 +0200 · 7740c1b 2026-08-19 18:34:17 +0200 fix(naf): un filtre secteur ne s'etend plus …
  contenu
  c01cef4 2026-08-19 21:32:19 +0200
  ```

## Q4 — Lecteurs

- Carte d'accueil `/` : prop `savedSearches` (`CarteController::savedSearches()`, `peekVisitorId()`,
  donc sans poser de cookie, tri par nom, hors cache) → `SavedSearches.tsx` (appliquer, renommer,
  supprimer) ; le rejeu passe par `NafService::resolveFamilles()` (ADR-008).
  `sed -n '262,274p' app/Http/Controllers/CarteController.php | grep -E 'peekVisitorId|SavedSearch::where|orderBy|get\('` ; `sed -n 425p app/Http/Controllers/CarteController.php`
  ```
  $visitorId = $this->peekVisitorId();   return SavedSearch::where('session_id', $visitorId) ->orderBy('name') ->get(['id', 'name', 'query', 'updated_at'])
  $familles = $this->nafService->resolveFamilles($this->cleanArray($request->get('familles', [])));
  ```
- `SavedSearchController::store()` relit la table pour le plafond (Q3). Aucun autre lecteur, aucun
  cache. Test : `tests/Feature/SavedSearchFamillesMigrationTest.php` (W4 seulement).
  `git grep -l -e 'SavedSearch' -e 'saved_searches' -- tests`
  ```
  tests/Feature/SavedSearchFamillesMigrationTest.php
  ```

## Q5 — Fraîcheur

- Aucun cron, aucun cache. Une recherche n'est visible que tant que vit le cookie de son visiteur :
  90 jours au plus après sa pose, sans prolongation (`favorites.md`, Q2, Q5).

## Q6 — Historique

- Table et écrivains du 2026-08-14 (`ffed7f7`), W4 du 2026-08-19 (`7740c1b`) ; aucun changement de
  comportement depuis, seulement des commentaires (`5d996dc`).
  `git log --format='%h %ad %s' --date=iso -- app/Console/Commands/ExpandSavedSearchFamillesCommand.php app/Http/Controllers/SavedSearchController.php app/Http/Requests/SavedSearchRequest.php app/Models/SavedSearch.php | cut -c1-70`
  ```
  5d996dc 2026-09-22 10:00:17 +0200 chore(claude): rendre autonomes les c
  7740c1b 2026-08-19 18:34:17 +0200 fix(naf): un filtre secteur ne s'eten
  ffed7f7 2026-08-14 22:58:24 +0200 feat(carte): recherches enregistrées
  ```

## Q7 — Mesures de prod

- 2 lignes, 2 visiteurs, créées le 2026-08-20 08:29:39 et le 2026-08-21 15:50:42, jamais
  modifiées. Dev : vide.
  `grep '^saved_searches' $R | cut -c1-130` ; `sed -n 96p $P` ; `sed -n 79p $D`
  ```
  30:saved_searches	{"lignes":2,"taille_mo":0.03,"colonnes":{"id":2,"session_id":2,"name":2,"query":2,…
  saved_searches	2	2	2026-08-20 08:29:39	2026-08-21 15:50:42	0
  saved_searches	0	0	NULL	NULL	NULL   (dev)
  ```
- Mesures de production qui manquent (numérotation commune aux six fichiers, à la suite de M1 à M6
  de `complement-scores.sql`, regroupées dans `database/audit/complement-scores-fusion.sql`, sortie
  de dev `$F`) :
  - **M7** — compteur `AUTO_INCREMENT` et index de la table en prod : des recherches ont-elles été
    supprimées (compteur au-dessus du plus grand id) ? Dev : compteur 2, table vide. Faite : un
    identifiant absent sur trois (dernière section).
  - **M15** — une ligne par visiteur, sans identifiant (favoris et recherches) : les deux visiteurs
    des recherches ont-ils écrit avant (favori, cookie plus ancien), et leur cookie est-il plus vieux
    que la première recherche ? Dev : aucune recherche. Faite : le premier a des favoris d'avril, le
    second n'a rien écrit d'autre (dernière section) ; reste non mesurable en base : la date de pose
    du cookie du second.

## Q8 — Fiabilité

- (1) **Recherches perdues à l'expiration du cookie.** Les 2 recherches de prod deviendront
  invisibles au plus tard vers le 2026-11-18 et le 2026-11-19, 90 jours après leur création, plus
  tôt si le cookie de leur visiteur a été posé avant (visite de la liste Opportunités, de Mes
  données ou favori, `favorites.md` Q3) ; les lignes restent en base (supposé : date de pose du
  cookie inconnue ; M15). (Corrigé par la prod : la recherche du 2026-08-20 est celle du visiteur
  des deux favoris d'avril, dont le cookie est d'un an (`favorites.md`, Q8 (1)) : visible jusqu'au
  2027-04-08 au plus tard ; seule celle du 2026-08-21, unique écrit de son visiteur, dépend d'un
  cookie de 90 jours au plus : invisible au plus tard vers le 2026-11-19 ; M15, `$Q` l. 185-186 ;
  supposé : cookies gardés par le navigateur.) (Corrigé après relecture (2) : borne vraie si son
  cookie est de 90 jours, non prouvée.) Cause : identité par cookie sans prolongation ni compte
  (ADR-002 en attente). (Corrigé après relecture (3) : ou changement de la clé de l'application, qui
  chiffre le cookie.) Rattachement : nouveau, à joindre à `favorites` (1).
- (2) **Nom en double à la casse près** : renommer vers un nom déjà pris lève une exception
  (supposé), et enregistrer « test » quand « Test » existe écrase la requête de « Test » sans le
  dire (Q3). Latent : 2 lignes en prod. (Corrigé après relecture (1) : « Energie » quand « Énergie »
  existe, le menu prévenant d'un nom égal à la casse près.) Rattachement : nouveau.
- (3) **Défaut de sécurité (faible) : recherches d'un compte visibles par un autre compte du même
  navigateur.** Même cause que `favorites.md`, Q8 (3) : les recherches sont rangées sous le cookie
  `ma_visitor_id`, lié à aucun compte, que la déconnexion n'efface pas, et leur propriété n'est
  vérifiée que sur lui (Q3). Deux comptes du même navigateur voient, appliquent, renomment et
  suppriment donc les recherches l'un de l'autre. Latent : 2 recherches en prod (M15), rien d'exposé
  aujourd'hui. Décision de l'utilisateur du 2026-10-25 : réparation de la section D1e, sans issue,
  rattachée à ADR-002 (`DECISIONS.md`). Rattachement : réparation R59
  (`database/audit/reparations.md`), avec R57.
  `git grep -n -e 'peekVisitorId' -e 'getVisitorId' -e 'session_id' -- app/Http/Controllers/SavedSearchController.php app/Http/Controllers/CarteController.php` (2026-10-25, 09:55 UTC ; extrait)
  ```
  CarteController.php:264: $visitorId = $this->peekVisitorId();   :270: return SavedSearch::where('session_id', $visitorId)
  SavedSearchController.php:38: $visitorId = $this->getVisitorId();   :54: ['session_id' => $visitorId, 'name' => $name],
  SavedSearchController.php:82: abort_unless($savedSearch->session_id === $this->getVisitorId(), 404);
  ```

## Q9 — Conséquences

- Recherches enregistrées qui disparaissent du menu de la carte sans avertissement, propres au
  navigateur, partagées entre les personnes d'un même navigateur (Q8 (1)) ; en prod, la première à
  disparaître sera celle du 2026-08-21, au plus tard vers le 2026-11-19 (M15). (Corrigé après
  relecture (2) : si son cookie est de 90 jours.)
- Renommage qui échoue en erreur, ou recherche existante remplacée sans avertissement (Q8 (2)).
  (Corrigé après relecture (1) : sans avertissement seulement pour deux noms qui ne diffèrent que par
  les accents.)
- Un autre compte connecté sur le même navigateur voit, applique, renomme ou supprime les recherches
  du premier, la déconnexion ne changeant pas de visiteur (Q8 (3)) ; en prod, rien d'exposé (2
  recherches, M15).

## Mesures de production du 2026-10-24

`database/audit/complement-scores-fusion.sql` (M7 à M15), lancée en prod en lecture seule, avec
l'accord de l'utilisateur, le 2026-10-24 (samedi) de 16:38:31 à 16:42:45 UTC (18:38 à 18:42 Paris) ;
sortie `$Q` = `database/audit/complement-scores-fusion-prod.txt` (187 lignes, numéros cités). Hors
du créneau de son en-tête ; aucun cron n'écrit cette table, et les crons qui pouvaient tourner
(`enrich:annuaire`, `bodacc:reenrich-cession-naf`, supposé) ne la lisent pas. Aucune valeur de
`session_id`, de nom ni de requête ne sort. Mesures de cette table : M7, M15.

- **M7, schéma et compteur.** Index unique `(session_id, name)` et empreinte des colonnes identiques
  à la dev (`opportunity_scores.md`, dernière section, pour la comparaison des six tables) ; table
  créée en prod le 2026-08-17 à 12:52:49, par sa migration ; compteur 4, plus grand id 3, et 2
  recherches (M15) : un identifiant absent, une recherche supprimée ou une insertion en échec.
  Précise Q1 ; ferme la question M7 de Q7.
  `sed -n '16,17p;46p;53p' $Q`
  ```
  M7a	saved_searches	PRIMARY	1	id
  M7a	saved_searches	saved_searches_session_id_name_unique	1	session_id,name
  M7c	saved_searches	6	1286656413
  M7d	saved_searches	4	2026-08-17 12:52:49	3
  ```
- **M15, visiteurs.** La recherche du 2026-08-20 08:29:39 appartient au visiteur des deux favoris
  d'avril (première écriture le 2026-04-08, cookie d'un an, `favorites.md`, dernière section) ; celle
  du 2026-08-21 15:50:42 est le seul écrit de son visiteur. Lecture vérifiée contre la requête : une
  ligne par `session_id` sur l'union des favoris et des recherches. Tranche Q8 (1) ; ferme la
  question M15 de Q7.
  `sed -n '184,186p' $Q`
  ```
  mesure	favoris	recherches	premiere_ecriture	derniere_ecriture	premiere_ecriture_il_y_a_plus_de_90_jours	notes
  M15	2	1	2026-04-08 18:40:29	2026-08-20 08:29:39	1	0
  M15	0	1	2026-08-21 15:50:42	2026-08-21 15:50:42	0	0
  ```
- Précisé dans le corps : Q1 (schéma, création et compteur de prod ; compteur de dev), Q7 (liste des
  mesures), Q8 (1), Q9.


## Q10 — Aucun chantier B1

- « Aucun » tient : 2 lignes, table récente, défauts tenant au cookie et au code.

## Q10 — Remplacement de `session_id` par l'utilisateur (ADR-002)

- Voir la section du même nom de `favorites`, commune aux deux tables. Propre à cette table : index
  unique `(session_id, name)` à remplacer par `(user_id, name)`, conflits de noms entre les
  navigateurs d'un même utilisateur, plafond de 50 par visiteur à recompter, propriété vérifiée par
  `session_id` (`SavedSearchController.php:80-82`) à passer sur l'utilisateur.

## Q10 — Unicité du nom au renommage (défaut (2))

- Touche : code seulement : règle d'unicité au renommage (`SavedSearchRequest.php:62-67`, propre au
  visiteur, en ignorant la ligne renommée), et comparaison du front alignée sur la collation, qui
  ignore aussi les accents (`SavedSearches.tsx:76-77`, par exemple `localeCompare` à sensibilité
  `base`).
- Casse : rien ; `SavedSearchController.php:61-66` (renommage) reçoit une erreur de validation au
  lieu d'une exception, que le front affiche déjà sous la ligne (`SavedSearches.tsx:151-154`).
  Changer plutôt la collation de `name` (sensible à la casse) changerait l'appariement de
  `updateOrCreate` (`SavedSearchController.php:53-56`), le test du plafond (`:43-47`) et le
  commentaire du front (`SavedSearches.tsx:68-75`) : non recommandé.
- Préalables : aucun. Façon de le mener : correctif de code ordinaire.

## Relecture neutre du 2026-10-24

1. **Fausse** — Fiabilité (2) : « enregistrer « test » quand « Test » existe remplace la requête de
   « Test » sans le dire » (et preuves Q8 (2), Q9 : « recherche existante remplacée sans
   avertissement »). Le menu prévient avant l'envoi : « Une recherche porte déjà ce nom — elle sera
   remplacée. », et le bouton devient « Remplacer » ; sa comparaison ignore la casse. Le
   remplacement n'est silencieux que pour deux noms qui ne diffèrent que par les accents
   (« Énergie » et « Energie »), que la collation confond et le front non. Correction : « enregistrer
   « Energie » quand « Énergie » existe remplace la requête de « Énergie » sans le dire, le menu ne
   prévenant que d'un nom égal à la casse près ».
   `sed -n '76,77p;102,104p;196,199p;210,211p' resources/js/components/carte/SavedSearches.tsx` ;
   `docker compose exec -T node node -e "console.log('Énergie'.trim().toLocaleLowerCase('fr') === 'energie'.trim().toLocaleLowerCase('fr'), 'Test'.toLocaleLowerCase('fr') === 'test'.toLocaleLowerCase('fr'))"` ; preuves Q1 (collation : `1	1`)
   ```
   const sameName = (a: string, b: string) => a.trim().toLocaleLowerCase('fr') === b.trim().toLocaleLowerCase('fr');
   const overwrites = form.data.name.trim() !== '' && searches.some((s) => sameName(s.name, form.data.name));
   {!form.errors.name && overwrites && ( … Une recherche porte déjà ce nom — elle sera remplacée.
   : overwrites ? 'Remplacer' : 'Enregistrer'
   false true
   ```
   Corrigée : fiche (2) et preuves Q3, Q8 (2), Q9. Vérifié le 2026-10-25 par
   `sed -n '76,77p;102,104p;196,199p;210,211p' resources/js/components/carte/SavedSearches.tsx`.
2. **Imprécise** — Fiabilité (1) : « celle du 2026-08-21, seul écrit de son visiteur, dépend d'un cookie
   de 90 jours au plus et disparaîtra au plus tard vers le 2026-11-19 ». Même raison que la
   relecture (2) de `favorites` : borne vraie pour un cookie de 90 jours, non prouvée. Correction :
   « … invisible au plus tard vers le 2026-11-19 si son cookie est de 90 jours ».
   Corrigée : fiche (1) et preuves Q8 (1), Q9.
3. **Imprécise** — Fiabilité (1) : cause incomplète, le changement d'`APP_KEY` (relecture (3) de
   `favorites`). Correction : ajouter « ou que la clé de l'application change ».
   Corrigée : fiche (1) et preuves Q8 (1) ; même vérification que la relecture (3) de `favorites`.

## Écarts A/B tranchés par la fusion (2026-10-24)

Liste des écarts entre les relevés indépendants A et B (gardés hors dépôt) qui portent sur cette table : 2 des 34 de la fusion, numérotés comme elle. Chacun a été tranché par une commande, dont la sortie est à la question citée ; seuls certains y portent la mention « Écart A/B tranché ». Ajoutée le 2026-10-25 après la revue. Les mesures de production versées plus haut priment sur ce qu'elles corrigent (« Corrigé par la prod »).

33. saved_searches Q3 — renommage vers un nom pris et « test »/« Test » (A seul) : règles, `updateOrCreate` et collation vérifiés ; l'exception n'est pas rejouée (supposé).
34. saved_searches Q1 — compteur à 2 « depuis la restauration » (A, B) : précisé, le compteur peut venir du dump (supposé).
