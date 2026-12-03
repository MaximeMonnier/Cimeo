# Guide de déploiement — M&A Platform

> Déploiement sur VPS avec Portainer + Nginx reverse proxy.

---

## Prérequis serveur

- Docker + Docker Compose installés
- Nginx externe (Portainer) configuré en reverse proxy vers `172.17.0.1:8080` (passerelle `docker0` : le seul endroit où `docker-compose.prod.yml` publie le port)
- Au minimum **40 GB** d'espace disque disponible (app, BDD, et le chargement mensuel du fichier SIRENE : environ 30 GB au plus fort, ADR-013)
- Git installé

---

## Déploiement initial (première fois)

### 1. Cloner le repo

```bash
git clone https://github.com/VOTRE_USER/VOTRE_REPO.git ~/docker/apps/Cimeo
cd ~/docker/apps/Cimeo
```

### 2. Créer le fichier `.env`

```bash
cp .env.example .env
nano .env
```

Renseigner obligatoirement :
- `APP_KEY` — générer avec la commande ci-dessous
- `APP_URL` — ton domaine (ex: `https://ma.example.com`)
- `DB_PASSWORD` — mot de passe fort
- `DB_ROOT_PASSWORD` — mot de passe root fort

Sources externes (une variable n'entre dans un conteneur que si `docker-compose.prod.yml` la
déclare : `grep -n -E "INSEE|INPI|ANTHROPIC" docker-compose.prod.yml`) :
- `INSEE_API_KEY` — API Sirene de l'INSEE (identité, ADR-013).
- `INPI_USERNAME`, `INPI_PASSWORD` — API du RNE : dirigeants et PDF des comptes (ADR-015). Le mot
  de passe se change sur data.inpi.fr ; `INPI_PROXY`, facultatif, si l'IP du serveur est bloquée.
- `INPI_FICHIERS_UTILISATEUR`, `INPI_FICHIERS_MOT_DE_PASSE` — serveur de fichiers de l'INPI (stocks
  des formalités et des comptes annuels), identifiants propres affichés sur data.inpi.fr, onglet
  « Accès SFTP RNE » (ADR-015, § Fichiers de l'INPI).
- `ANTHROPIC_API_KEY` — lecture des bilans en PDF des cibles (ADR-014).

Les appels au RNE tournent toutes les heures, hors de la chaîne de nuit : dirigeants des entreprises
modifiées de 02:00 à 07:59, dirigeants des cibles de 08:00 à 15:59, PDF des comptes de 16:00 à
23:59, heure de Paris (`grep -n -A3 "rafraichir-modifies' =>" bootstrap/app.php`). Les PDF et les
stocks de l'INPI sont gardés dans le volume `app_entreprises`, monté sur `app` et `scheduler`.

`PAPPERS_API_KEY`, `INFOGREFFE_API_KEY` et `SCHEDULE_ENABLE_ANNUAIRE_TASKS` ne sont plus lues depuis
le retrait de l'ancien code (#536) : les retirer du `.env` du serveur.

**Générer une APP_KEY :**
```bash
docker run --rm php:8.4-fpm-alpine php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
```

### 3. Importer la base de données (6 GB)

Démarrer uniquement MySQL en premier :

```bash
docker compose -f docker-compose.prod.yml --env-file .env up -d db

# Attendre que MySQL soit prêt (~30 secondes)
docker compose -f docker-compose.prod.yml logs -f db
# Attendre "ready for connections"
```

Uploader et importer le dump depuis ta machine locale :

```bash
# Upload (depuis ta machine)
scp dump.sql.gz user@serveur:docker/apps/Cimeo/

# Import sur le serveur
source .env
gunzip -c dump.sql.gz | docker exec -i laravel-inertia-db-prod \
  mysql -uroot -p"${DB_ROOT_PASSWORD}" \
  --max_allowed_packet=1G \
  --net_buffer_length=1M \
  "${DB_DATABASE:-laravel}"
```

> L'import d'un dump de 6GB prend environ 10-20 minutes.

### 4. Lancer le déploiement complet

```bash
./deploy.sh
```

Ce script :
1. Vérifie que `.env` est correctement rempli
2. Build l'image Docker (Node + PHP, ~5-10 min)
3. Démarre tous les services
4. Attend que MySQL soit prêt
5. Exécute les migrations
6. Crée le lien symbolique storage
7. Optimise (config:cache, route:cache, view:cache)
8. Vérifie que l'app répond

---

## Mises à jour (après déploiement initial)

Automatique : `.github/workflows/deploy.yml` part quand le workflow `CI` se termine sur un push
sur `main`, et seulement s'il est vert. Il se connecte en SSH au serveur, y fait
`git reset --hard` sur le commit testé par la CI, lance `./deploy.sh`, puis pose sur ce commit le
repère daté `deploy-AAAAMMJJ-HHMMSS` (heure UTC). Une CI qui démarre sur `main` annule celle qui
y tourne encore (`concurrency` de `ci.yml`), et une CI annulée ne déploie rien : seul le commit le
plus récent, qui contient les précédents, part en déploiement. Un commit sans repère est donc
normal quand un commit plus récent en porte un : sa CI a été annulée, son déploiement remplacé dans
la file, ou il est arrivé dans le même push. Au plus un déploiement en cours et un en attente : le
dernier arrivé dans la file remplace celui qui attend. Si le dernier commit de `main` n'a pas de
repère, il n'a pas été déployé : relancer la CI du dernier commit de `main`. Jamais celle d'un
commit plus ancien : elle annulerait la CI du dernier commit en cours, et pourrait déployer
l'ancien à sa place.

Un commit que le dernier repère `deploy-*` contient déjà (ancienne CI relancée) n'est pas déployé.
Redéployer le même commit passe donc par la voie de secours. Cette garde ne voit que les tags :
après un déploiement automatique en échec (code déjà en place, tag non posé), taguer à la main le commit en prod, sinon une ancienne CI relancée peut le faire reculer :

```bash
TAG="deploy-$(date -u +%Y%m%d-%H%M%S)"
git tag -a "$TAG" <commit en prod> -m "Déploiement manuel"
git push origin "$TAG"
```

Tant qu'aucun repère `deploy-*` n'existe, la garde lit le dernier `v0.N.0`. Ces tags sont
l'historique de l'ancien schéma, qui en posait un par déploiement ; il n'en est plus créé.

Voie de secours, à la main sur le serveur :

```bash
cd ~/docker/apps/Cimeo
git pull origin main
./deploy.sh
TAG="deploy-$(date -u +%Y%m%d-%H%M%S)"
git tag -a "$TAG" HEAD -m "Déploiement manuel"
git push origin "$TAG"
```

Le script rebuild l'image et réapplique les migrations automatiquement. Si `./deploy.sh` échoue,
ne pas poser le repère : il ferait écarter la relance. Un échec au build ou au téléchargement des
images laisse l'ancienne version en ligne ; plus loin, les conteneurs sont déjà arrêtés (étape 2)
et le site reste fermé jusqu'à une relance réussie.

⚠️ **`deploy.sh` ferme le site de l'arrêt des conteneurs à l'étape 7b, et c'est voulu.** Les
numéros sont ceux des commentaires du script : le build (étape 1) se fait site ouvert ; nginx, le
scheduler et la queue ne redémarrent qu'à l'étape 7b, une fois les migrations passées et la config
recachée.
Servir du code neuf sur un schéma ancien renvoie des 500 (`Unknown column`) sur tout ce que la
migration touche — jusqu'à ~6 min lors de la refonte NAF d'août 2026.

### Numéro de version

Le repère `deploy-*` n'est pas un numéro de version. Celui-ci (`vX.Y.Z`) se pose à la main, quand
une étape le mérite, sur le dernier commit déployé, avec une note de version GitHub. Depuis un
poste qui a cloné le dépôt, tags à jour (`git fetch --tags`) ; sans aucun repère, rien n'est
créé :

```bash
LAST=$(git tag --list 'deploy-*' --sort=-refname | head -n1)
if [ -n "$LAST" ]; then
  gh release create vX.Y.Z --target "$(git rev-list -n1 "$LAST")" --title "vX.Y.Z" --generate-notes
else
  echo "Aucun repère deploy-*" >&2
fi
```

---

## Déploiement avec changement de classement NAF

> ⚠️ **Depuis la bascule des scores (#576), ne pas lancer les commandes des étapes 3 et 4** (`vendeur:rebuild-potentiels`,
> `scoring:calculate`, `vendeur:calculate-scores`) : elles écrivent hors du domaine des scores, dont la chaîne de nuit
> réécrit la famille et les scores de `vendeur_potentiels`. Cette section est reprise par #577.

> À suivre **en plus** de `./deploy.sh` quand la livraison touche `resources/naf/familles.json`,
> `config/naf.php` ou `NafService`. La famille est **calculée une fois puis STOCKÉE** : changer la
> règle dans le code ne met pas à jour ce qui est déjà écrit, et les filtres portant les nouvelles
> familles renvoient **0 résultat** alors que les entreprises sont bien là.

### 0. Avant tout — sauvegarder

```bash
docker exec laravel-inertia-db-prod mysqldump -uroot -p"$DB_ROOT_PASSWORD" --single-transaction \
  --max-allowed-packet=1G laravel | gzip > /opt/backups/pre-naf-$(date +%F).sql.gz
```

⚠️ **Non négociable** : `BINLOG_EXPIRE` est réglé à 2 jours (`docker-compose.prod.yml`), la fenêtre
de restauration point-in-time est donc courte. Et le retour arrière n'est propre qu'avant l'étape 3
(voir plus bas).

Empreinte à comparer après coup :

```bash
docker exec laravel-inertia-db-prod mysql -uroot -p"$DB_ROOT_PASSWORD" laravel -e "
  SELECT DISTINCT index_name FROM information_schema.statistics
   WHERE table_schema='laravel' AND table_name='sirene_entreprises' AND index_name LIKE '%famille%';
  SELECT famille, COUNT(*) FROM sirene_entreprises GROUP BY famille ORDER BY 2 DESC;"
```

⚠️ **Ne pas déployer pendant le chargement du fichier SIRENE** (`identite:charger-stock-sirene`, chaîne de nuit, plusieurs heures la nuit qui suit la parution) — `deploy.sh` arrête les conteneurs ; le chargement interrompu laisse le stock précédent intact et repart la nuit suivante.

### 1. `./deploy.sh`

Build → up → **migrate** → `config:cache` → ouverture de nginx et du scheduler.

**Si une migration échoue à mi-parcours**, les deux sont rejouables : relancer `./deploy.sh` (ou
`php artisan migrate --force`). Vérifier d'abord les index :

```bash
docker exec laravel-inertia-db-prod mysql -uroot -p"$DB_ROOT_PASSWORD" laravel -e \
  "SHOW INDEX FROM sirene_entreprises WHERE Key_name LIKE 'sirene_ent_%famille%';"
# 2 index attendus. S'il en manque, les recréer AVANT de rejouer :
#   ALTER TABLE sirene_entreprises ADD INDEX sirene_ent_famille_idx (famille);
#   ALTER TABLE sirene_entreprises ADD INDEX sirene_ent_dept_famille_idx (departement, famille);
```

### 2. Reclasser les familles stockées

`naf:recompute-familles` ne traite plus `sirene_entreprises` (ADR-013) : le stock des entreprises actives se reclasse en rechargeant le fichier de l'INSEE. Pour l'appliquer sans attendre le mois suivant, dans un `screen` / `tmux` (plusieurs heures), hors du passage de la chaîne de nuit (01:15, voir `cron_runs`) : `docker exec -u www-data laravel-inertia-app-prod php artisan identite:charger-stock-sirene --depuis-le-debut` (en `www-data`, propriétaire des fichiers du volume ; un chargement déjà en cours refuse le second). `naf:recompute-familles` n'existe plus (#576) : la chaîne de nuit recopie dans `vendeur_potentiels` la famille de l'identité.

### 3. Reconstruire la table précalculée des vendeurs

⚠️ **APRÈS l'étape 4, pas avant** — ou alors relancer cette commande une seconde fois derrière.
`vendeur:rebuild-potentiels` **fige** le score M&A dans sa table (`MAX(os.score) AS
opportunity_score`) : lancé avant `scoring:calculate --force`, il recopie les **anciens** scores, et
la page Module Vendeur > Vendeurs, son filtre « a un score » et son tri par score affichent des
valeurs périmées jusqu'au cron de 00h45. Constaté en production le 18/08/2026, en suivant l'ordre
que ce fichier donnait alors.

```bash
docker exec laravel-inertia-app-prod php artisan vendeur:rebuild-potentiels
```

La plus sûre des quatre : construction dans `vendeur_potentiels_new`, `RENAME` atomique, refus du
swap si l'agrégation est vide. En cas de crash, la table en service est intacte et **il n'y a rien à
nettoyer à la main** — la commande droppe `_new` et `_old` en tête de `handle()`. Vérifié en créant
les deux tables résiduelles avant de relancer : reconstruction normale, résidus supprimés.

⚠️ **À lancer aussi hors déploiement, dès qu'un gros lot d'annonces vient d'entrer** (passage de rattrapage de
`taches:enchainer nuit`, reprise de données) : la table est un instantané et les chiffres du Module Vendeur
restent ceux du dernier rebuild jusqu'à 00h45 — cf. `CLAUDE.md` §8.5.

À lancer hors heure de pointe : le `RENAME` prend un verrou de métadonnées exclusif et attend les
lectures en cours.

### 4. Recalculer les scores M&A

```bash
docker exec laravel-inertia-app-prod php artisan scoring:calculate --force
# ⚠️ puis RE-figer les scores frais dans la table vendeurs (cf. étape 3)
docker exec laravel-inertia-app-prod php artisan vendeur:rebuild-potentiels
```

⚠️ **`--force` est obligatoire ici**, et c'est la commande qu'on oublie. Sans elle,
`scoring:calculate` (y compris le cron de 00h00) fait `doesntHave('opportunityScore')` : les
entreprises déjà scorées gardent **définitivement** leur ancien score sectoriel. Tout changement de
`config/naf.php` → clé `scores` reste alors sans effet sur le stock.

### `vendeur:calculate-scores --force` — **conditionnel, jamais systématique**

⚠️ **Ne PAS l'inclure dans la procédure de déploiement par défaut** : mesuré en production le
19/08/2026, **1 h 07 pour 226 155 SIREN** (~56 SIREN/s). Et il est déjà planifié — cron hebdomadaire
du **dimanche 22h**, qui rattrape seul toute dérive.

Une seule question à se poser : **ce déploiement change-t-il une règle de scoring vendeur ?**
(barème de `SecteurCessionCriterion`, seuils d'`AgeDirigeant`, ajout ou correctif d'un critère.)

- **Non** → ne rien lancer. C'est le cas de la plupart des déploiements.
- **Oui, et l'écart peut attendre dimanche** → ne rien lancer non plus.
- **Oui, et il faut que ce soit visible tout de suite** → le lancer, mais **seul et hors
  déploiement** : il rebat le classement de la page Vendeurs, et doit être suivi de
  `vendeur:rebuild-potentiels` (sinon la table garde les anciens scores jusqu'à 00h45).

⚠️ **Le chantier NAF d'août 2026 relevait du premier cas**, et c'est ce qui avait été écrit ici :
en rejouant l'ancienne règle contre la nouvelle sur les **1 580 codes du golden**, **0 code changeait
de score vendeur**. Ne pas lire cette mesure comme une règle générale — elle valait pour ce
déploiement-là.

⚠️ Il l'a préservé **y compris dans son défaut** : 5 des 9 entrées de ce critère n'ont jamais
correspondu à une famille (c'étaient des libellés de *division*), si bien que commerce, industrie,
BTP et santé scorent 3/10 depuis toujours — 39 221 vendeurs. Dette **antérieure** au chantier,
documentée en `CLAUDE.md` §9. La corriger rescore 39 k entreprises : **ne pas la mêler à ce
déploiement**.

**Pas de `valuation:calculate` non plus** : les barèmes ont été *déplacés* dans `config/naf.php`,
pas modifiés, et ils sont indexés par **division** — que le chantier n'a pas touchée.

### 5. Caches

```bash
docker exec laravel-inertia-app-prod php artisan cache:clear
for c in $(docker exec laravel-inertia-app-prod php artisan list --raw | awk '{print $1}' | grep -E ':warm(-|$)'); do
  docker exec laravel-inertia-app-prod php artisan "$c"
done
```

La liste se lit dans le code : la boucle lance toute commande nommée `*:warm` ou `*:warm-*`. Une
classe `Warm*` (`git grep -l 'class Warm' app/Console/Commands`) doit porter un tel nom.

`cache:clear` couvre les clés paramétrées non versionnées (`carte.actives_count.*`, TTL 24 h) qu'un
bump de version ne peut pas atteindre. `config:clear` est déjà fait par `deploy.sh`.

### 6. Vérifier

À lancer une fois le chargement de l'étape 2 terminé (`cron_runs`) : avant, `sirene_entreprises` garde les anciennes familles.

```sql
SELECT famille, COUNT(*) FROM sirene_entreprises GROUP BY famille ORDER BY 2 DESC;
-- attendu : que des slugs, aucun libellé, aucun slug disparu (restauration_chr, tech_numerique)
SELECT COUNT(*), SUM(is_patrimonial) FROM vendeur_potentiels;
SHOW INDEX FROM sirene_entreprises WHERE Key_name LIKE 'sirene_ent_%famille%';  -- 2 index
```

Puis à l'écran : `/`, `/entreprises-actives`, `/module-vendeur/vendeurs`, `/module-vendeur/analyse`,
`/module-cessions/analyse-sectorielle`.

### Retour arrière

⚠️ **`migrate:rollback` n'est propre QUE si l'étape 2 n'a pas été lancée.** Le `down()` de
`2026_08_17_000002` ne connaît que les 19 libellés d'origine. Après le reclassement, la table porte
des slugs nés des éclatements (`hotellerie`, `automobile`, `logiciel_it`, `medias_communication`,
`restauration_traditionnelle`, `restauration_rapide`, `debits_boissons`, `restauration`) qu'il n'a
aucun moyen de retraduire — le rollback laisserait un mélange libellés/slugs.

**Après l'étape 2, le seul retour arrière fiable est la restauration du dump de l'étape 0.**

---

## Monter la version de MySQL (8.0 → 8.4)

Le déploiement fait lui-même la montée : `deploy.sh` télécharge l'image de `db` puis le recrée,
et MySQL 8.4 convertit la base à son premier démarrage. La conversion ne se défait pas : MySQL 8.0
ne redémarre pas sur une base convertie. Le seul retour arrière est la sauvegarde faite juste avant.

### Sauvegarder avant la montée

Sauvegarde et merge le même jour, après 10 h 10 : avant, le cron de 10 h réécrirait le fichier
du jour avec une base déjà convertie, ou en même temps que la sauvegarde manuelle. Sur le
serveur, juste avant de merger preprod → main :

```bash
/home/rocky/dump-prod.sh >> /home/rocky/dump.log 2>&1
ls -lh /home/rocky/dump-*.sql.gz   # fichier du jour, heure de maintenant, ~1,6 Go comme les autres
tail -n 5 /home/rocky/dump.log     # aucune erreur
gunzip -c /home/rocky/dump-$(date +%F).sql.gz | tail -n 1   # « -- Dump completed on … » (supposé : mysqldump)
```

Supposé, d'après les noms de fichiers relevés le 16/10/2026 : le fichier du jour porte le nom de
celui de 10 h et le remplace, ceux des jours précédents restent. Un fichier nettement plus petit
que les précédents, ou une erreur dans `dump.log` : ne pas merger.

### Pendant le déploiement

Le merge dans `main` lance la CI puis `deploy.sh`. La montée a lieu à son étape 3 (`up -d … app db`),
qui attend que MySQL réponde, 5 min au plus (`start_period` du contrôle de santé de `db`).

Si `deploy.sh` s'arrête sur la santé de `db` :

```bash
# Sur le serveur : attendre « Server upgrade … completed » puis « ready for connections »
docker logs -f laravel-inertia-db-prod
# Depuis un poste qui a cloné le dépôt : relancer le déploiement en échec. Il refait le
# `git reset --hard`, puis deploy.sh, puis pose le repère deploy-* (la base est déjà convertie).
gh run rerun "$(gh run list --workflow 'Deploy Cimeo' --status failure --limit 1 --json databaseId --jq '.[0].databaseId')" --failed
```

Pas de `deploy.sh` lancé à la main ici : sans repère posé, une ancienne CI relancée pourrait
redéployer un fichier en 8.0 sur la base convertie, et MySQL ne redémarrerait pas (§ « Mises à jour »).

Une erreur dans ces journaux, et non une montée simplement longue : retour arrière.

Après le déploiement :

```bash
docker exec laravel-inertia-db-prod mysql --version   # Ver 8.4.…
curl -sf http://172.17.0.1:8080/up && echo OK
```

### Retour arrière en MySQL 8.0

Sur le serveur, depuis le dossier du dépôt, site coupé, avec la sauvegarde de « Sauvegarder avant
la montée ». Ce qui a été écrit en base depuis est perdu. Le rechargement prend de l'ordre d'une
heure (non mesuré).

```bash
source .env
docker compose -f docker-compose.prod.yml --env-file .env --profile outils down
docker volume ls --format '{{.Name}}' | grep dbdata   # nom du volume de la base
docker volume rm <nom affiché>
# Revenir en 8.0 dans le fichier du serveur. Le prochain déploiement automatique (git reset --hard)
# le remet comme le dépôt ; par la voie de secours, `git checkout docker-compose.prod.yml` d'abord.
sed -i -e 's/image: mysql:8.4/image: mysql:8.0/' \
  -e 's/--mysql-native-password=ON/--default-authentication-plugin=mysql_native_password/' \
  docker-compose.prod.yml
docker compose -f docker-compose.prod.yml --env-file .env up -d db   # base vide : attendre « healthy »
gunzip -c /home/rocky/dump-AAAA-MM-JJ.sql.gz | docker exec -i laravel-inertia-db-prod \
  mysql -uroot -p"${DB_ROOT_PASSWORD}" --max_allowed_packet=1G --net_buffer_length=1M \
  "${DB_DATABASE:-laravel}"
./deploy.sh
```

Puis, avant tout autre déploiement : annuler dans le dépôt le passage à 8.4 (`git revert` du
commit, PR vers preprod, puis preprod → main). Sans cela, le déploiement suivant remet le fichier
du dépôt en place et relance la montée. Relancer la CI d'un ancien commit ne sert à rien : la
garde de `deploy.yml` écarte un commit déjà déployé. Ne relancer ni le déploiement en échec ni la
CI du commit de la montée : arrêté en route, il n'a pas de repère `deploy-*`, la garde le laisse
passer et la montée recommence sur la base rechargée. Seul le commit d'annulation repart en prod.

---

## Vérifications post-déploiement

```bash
# Health check Laravel
curl https://votre-domaine.com/up

# Statut des conteneurs
docker compose -f docker-compose.prod.yml ps

# Logs en temps réel
docker compose -f docker-compose.prod.yml logs -f

# Vérifier l'app Laravel
docker exec laravel-inertia-app-prod php artisan about
```

Tous les services doivent être **Up** :
- `laravel-inertia-app-prod` — PHP-FPM
- `laravel-inertia-scheduler-prod` — Crons BODACC
- `laravel-inertia-db-prod` — MySQL
- `laravel-inertia-nginx-prod` — Nginx (port 8080, sur 172.17.0.1 seulement)

---

## Commandes utiles

```bash
# Accéder au container app
docker exec -it laravel-inertia-app-prod sh

# Lancer à la main la chaîne de nuit (procédures, puis identité des entreprises), hors du passage de 01:15 (voir cron_runs)
docker exec -u www-data laravel-inertia-app-prod php artisan taches:enchainer nuit

# Vérifier les crons planifiés
docker exec laravel-inertia-app-prod php artisan schedule:list

# Vider les caches
docker exec laravel-inertia-app-prod php artisan cache:clear
docker exec laravel-inertia-app-prod php artisan config:clear
docker exec laravel-inertia-app-prod php artisan route:clear

# Redémarrer l'app uniquement
docker compose -f docker-compose.prod.yml restart app

# phpMyAdmin — à la demande, à arrêter après usage
docker compose -f docker-compose.prod.yml --env-file .env --profile outils up -d --no-deps --pull always phpmyadmin
# depuis ta machine : ssh -L 8081:127.0.0.1:8081 <serveur>, puis http://localhost:8081
docker compose -f docker-compose.prod.yml --env-file .env --profile outils stop phpmyadmin

# Arrêter tout (données conservées)
docker compose -f docker-compose.prod.yml --profile outils down

# ⚠️ ATTENTION — supprime aussi la BDD
docker compose -f docker-compose.prod.yml --profile outils down -v
```

---

## Dépannage

### L'app ne démarre pas

```bash
docker compose -f docker-compose.prod.yml logs app
```

### Erreur de connexion BDD

```bash
source .env
docker exec laravel-inertia-db-prod mysqladmin -u"${DB_USERNAME}" -p"${DB_PASSWORD}" status
```

### Les assets ne se chargent pas (404)

```bash
# Vérifier que le build Vite est présent
docker exec laravel-inertia-app-prod ls -la /var/www/public/build

# Vérifier les permissions
docker exec laravel-inertia-app-prod chown -R www-data:www-data /var/www/public
```

### Le scheduler ne tourne pas

```bash
docker compose -f docker-compose.prod.yml logs scheduler
docker exec laravel-inertia-app-prod php artisan schedule:list
```

### Une commande planifiée ne démarre plus (sans jamais échouer)

Symptôme : la commande n'apparaît **ni en succès ni en échec** dans `cron_runs`, et
`schedule:list` affiche **`Has Mutex ›`** sur sa ligne. Son verrou `withoutOverlapping`
est resté pris — typiquement un run tué par un `docker compose down`.

```bash
docker exec laravel-inertia-app-prod php artisan schedule:list | grep Mutex
docker exec laravel-inertia-scheduler-prod ps aux | grep artisan   # un run vit-il encore ?
docker exec laravel-inertia-app-prod php artisan schedule:clear-cache
```

⚠️ Ne libérer le verrou qu'après avoir vérifié qu'aucun process ne tourne — sinon on
libère celui d'une tâche vivante, et le tick suivant en lance une seconde en parallèle.

`deploy.sh` s'en charge à chaque déploiement, et c'est pour ça que le **scheduler démarre
en dernier** (étape 7b) : verrous libérés, logs et fichiers des entreprises (`storage/app/entreprises`) remis à `www-data` alors qu'aucune tâche
ne tourne, puis seulement `up -d --no-deps nginx scheduler`. Ne pas remettre son démarrage à l'étape 3.

### Retrouver les erreurs d'un cron

Les tâches tournent en `runInBackground()` : leur sortie part dans `/dev/null` et
**n'apparaît jamais** dans `docker logs`. Tout passe par le fichier de log, conservé
entre les déploiements dans le volume `app_logs` :

```bash
docker exec laravel-inertia-scheduler-prod sh -c 'tail -100 storage/logs/laravel.log'
docker exec laravel-inertia-scheduler-prod sh -c 'grep -i "INPI" storage/logs/laravel.log | tail -20'
```

---

## Architecture des fichiers

```
.
├── docker/
│   ├── Dockerfile.prod         # Multi-stage : Node build + PHP-FPM
│   └── nginx/nginx.prod.conf   # Nginx prod (gzip, cache assets, real IP)
├── docker-compose.prod.yml     # Services prod (credentials via .env)
├── deploy.sh                   # Script de déploiement
├── .env.example                # Modèle du .env à copier sur le serveur
└── .env                        # Variables secrètes (NON commité en git)
```

---

## Différences Dev vs Production

| Aspect | Dev | Production |
|--------|-----|------------|
| Assets | Vite dev server (port 5173) | Pré-compilés dans `/public/build` |
| Debug | Activé | Désactivé |
| Composer | Toutes dépendances | `--no-dev` uniquement |
| Cache | Désactivé | config + route + view |
| Logs | Détaillés | Erreurs uniquement |
