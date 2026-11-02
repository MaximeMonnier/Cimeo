# Méthode d'audit d'une table

Écrite le 2026-10-20, après #288 : trois relectures successives y ont trouvé des erreurs, parce
que les fiches avaient été écrites depuis quelques recherches, sans historique, sans chercher la
cause d'une valeur vide, et sans lister tout ce qu'un chantier casserait. Elle s'applique à chaque
ticket d'audit de la base (D1c à D1h) et à toute fiche d'`audit-base.md`.

## Règles

1. **Un fait, une preuve.** Chaque affirmation d'une fiche est suivie de la commande qui la
   prouve ; sa sortie est gardée dans le fichier de preuves de la table
   (`database/audit/preuves/<table>.md`). Ce qui n'a pas de preuve s'écrit « supposé », avec la
   raison.
2. **Une valeur vide ou fausse a une cause.** « Jamais écrit », « inutile » ou « vide » ne
   s'écrivent qu'après avoir cherché pourquoi : écrivain absent, `$fillable` ou `$casts` faux,
   ENUM incomplet, `increment()` sur `NULL`, filtre de sélection, ancienne version du code. Cause
   non trouvée : « cause inconnue ».
3. **Le code d'aujourd'hui ne raconte pas les lignes d'hier.** Les lignes anciennes se lisent
   avec l'historique des écrivains (`git log -p` sur chacun) et des migrations.
4. **Un chantier n'est proposé qu'avec ce qu'il casse.** Liste exhaustive des lecteurs et
   écrivains touchés (PHP, SQL brut, front, caches, crons), et préalables à faire avant.
5. **Indépendance.** Les faits sont établis par deux agents qui ne se voient pas ; chaque écart
   entre eux est tranché par une commande. Un agent neutre, qui n'a pas participé, relit la
   fiche finale et cherche ce que chaque chantier casserait (choix de l'utilisateur du
   2026-10-20 : un seul agent pour les deux).
6. **Les décisions viennent en dernier.** Verdict et chantier sont proposés à l'utilisateur une
   fois les faits stables, jamais avant.
7. **Lecture seule.** Base de prod : seulement une requête du dossier `database/audit`, en
   lecture seule, lancée avec l'accord de l'utilisateur, sortie versionnée.
8. **Une mesure dit ce qui a pu écrire pendant qu'elle tournait.** Lancée hors du créneau que
   donne son en-tête, elle nomme, dans la section de preuves qui la verse, les tâches de
   `bootstrap/app.php` qui ont pu tourner et les chiffres qu'elles touchent, ou dit qu'aucune ne
   touche la table. Ajoutée le 2026-10-25 (#290) : `complement-scores-fusion.sql`, lancée un samedi
   à 18:38 Paris, a lu les effectifs pendant un passage possible d'`enrich:annuaire`.
9. **Un fait hors de la base se demande à l'utilisateur.** Une variable d'environnement, une
   notification reçue ou un réglage du serveur ne se déduisent pas d'un statut en base : la
   question est posée à l'utilisateur, et sa réponse écrite dans les preuves avec sa date. Ajoutée
   le 2026-10-25 (#290) : `monitor:cron-digest` rend un succès même quand l'envoi échoue
   (`CronDigestCommand.php`, `return self::SUCCESS` après l'envoi), si bien que ses 35 succès ne
   prouvaient pas que l'échec de la reconstruction des vendeurs avait été signalé.
10. **Chaque erreur de la relecture neutre a son sort écrit.** Sous l'erreur, dans les preuves :
    « Corrigée : » avec ce qui a changé (fiche, preuves) et la commande qui l'a vérifié, ou
    « Écartée : » avec la commande et sa sortie. Ajoutée le 2026-10-25 (#290) : les 32 erreurs de
    la relecture de D1e ont ainsi pu être revues une à une.
11. **La date d'une table ne date pas ses lignes.** `information_schema.tables.create_time` donne
    la dernière reconstruction de la table, ou le chargement de la base, pas sa création ; un
    `TRUNCATE` ne la change pas mais donne un nouvel identifiant InnoDB
    (`information_schema.INNODB_TABLES.TABLE_ID`). Pour dire si une table a été vidée ou recréée,
    comparer les identifiants, pas les dates. Ajoutée le 2026-10-26 (#291) : les fiches disaient
    « créée le 2026-03-12 » pour une date de chargement de la base de prod, et « vidée sans
    `TRUNCATE` » pour deux tables que la mesure SM13 a montrées recréées par `TRUNCATE`.

## Questions, pour chaque table

| | Question | Où chercher |
|---|---|---|
| Q1 | Schéma : colonnes, types, ENUM, défauts, `NULL`, index, clés étrangères, et chaque migration qui l'a changé | `database/migrations`, `git log --follow` |
| Q2 | Modèle : `$table`, `$fillable`, `$guarded`, `$casts`, relations, scopes, `SoftDeletes`, événements `booted()` ; chaque écart avec le schéma (colonne absente, nom faux, valeur hors ENUM écrite par le code) | `app/Models` |
| Q3 | Écrivains : tout chemin d'écriture (Eloquent `create`, `update`, `save`, `updateOrCreate`, `firstOrCreate`, `upsert`, `insert`, `increment`, `delete`, `forceDelete`, `restore`, création par relation ; `DB::table` ; SQL brut `INSERT`, `UPDATE`, `DELETE`, `REPLACE`, `TRUNCATE`, `RENAME`, `CREATE … LIKE` ; jobs, observers, seeders, migrations de données). Pour chacun : colonnes écrites, déclencheur (cron et horaire, route, job), filtre de sélection | `app`, `routes`, `bootstrap/app.php`, `database` |
| Q4 | Lecteurs : tout chemin de lecture (Eloquent, relations chargées, `whereHas`, jointures, `DB::table`, SQL brut, sous-requêtes), et pour chacun la page, la prop Inertia et le composant front, l'export, le score, la valorisation ou le cache qui en dépend | `app`, `resources/js`, `routes` |
| Q5 | Fraîcheur : crons qui l'écrivent et la lisent, horaires, options ; une ligne déjà calculée est-elle recalculée (`doesntHave`, `whereNull`, `--force` planifié ou non) ; caches qui contiennent ses données, clé et durée | `bootstrap/app.php`, `Cache::remember`, commandes `*:warm` |
| Q6 | Historique : changements de comportement des écrivains qui expliquent des lignes anciennes différentes | `git log -p` sur chaque écrivain |
| Q7 | Mesures de prod : volume, couverture des colonnes utiles, dates ; mesure complémentaire si une question l'exige | `database/audit/*-prod*.txt` |
| Q8 | Fiabilité : chaque valeur douteuse, chiffrée, avec sa cause (Q2, Q3, Q5, Q6) | réponses précédentes |
| Q9 | Conséquences : ce que l'utilisateur voit ou subit de faux à cause de Q8 (page, score, cache, export, cron en échec) | Q4 |
| Q10 | Chantier : pour chaque changement proposé, ce qu'il casse et ses préalables | Q3, Q4, Q5 |

## Déroulé d'un ticket d'audit

1. Mesure complémentaire si besoin (règle 7).
2. Deux agents indépendants répondent à Q1 à Q9 pour chaque table, preuves jointes.
3. Fusion : les écarts entre les deux réponses sont tranchés par une commande ; le fichier de
   preuves de chaque table est écrit.
4. Les fiches sont écrites depuis les preuves seules, chantiers envisagés compris.
5. Un agent neutre relit chaque fiche contre ses preuves et le code, et répond à Q10 pour chaque
   chantier envisagé.
6. Verdicts et chantiers sont proposés à l'utilisateur, validés et datés.
7. Chaque défaut qui touche l'utilisateur est rattaché à une issue ouverte ou proposé en ticket.
