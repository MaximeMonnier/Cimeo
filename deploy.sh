#!/bin/bash

set -e

echo "========================================="
echo "Déploiement de l'application M&A"
echo "========================================="
echo ""

GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m'

log_info() { echo -e "${GREEN}✓${NC} $1"; }
log_warn() { echo -e "${YELLOW}⚠${NC} $1"; }
log_error() { echo -e "${RED}✗${NC} $1"; }

# Vérifier Docker
if ! command -v docker &> /dev/null; then
    log_error "Docker n'est pas installé !"
    exit 1
fi
if ! docker compose version &> /dev/null; then
    log_error "Docker Compose n'est pas installé !"
    exit 1
fi
log_info "Docker et Docker Compose sont installés"
echo ""

# Charger le fichier .env (production)
if [ ! -f .env ]; then
    log_error "Fichier .env introuvable !"
    log_error "Copie .env.example en .env et remplis les variables (DEPLOY.md, § 2)."
    exit 1
fi
set -a
source .env
set +a
log_info "Configuration chargée depuis .env"

# Vérifier les variables obligatoires
if [ -z "$APP_KEY" ] || [ "$APP_KEY" = "base64:GENERER_AVEC_commande_ci_dessous" ]; then
    log_error "APP_KEY non définie dans .env !"
    exit 1
fi
if [ -z "$DB_PASSWORD" ] || [ "$DB_PASSWORD" = "MOT_DE_PASSE_FORT_ICI" ]; then
    log_error "DB_PASSWORD non définie dans .env !"
    exit 1
fi
if [ -z "$APP_URL" ] || [ "$APP_URL" = "https://votre-domaine.com" ]; then
    log_warn "APP_URL semble être une valeur par défaut. Vérifie .env"
fi
log_info "Variables d'environnement OK"
echo ""

# 1. Build de l'image, site encore ouvert
# Les conteneurs en service gardent l'ancienne image pendant la construction ; un build en
# échec sort (set -e) avant l'arrêt, site intact.
echo "Build de l'image Docker..."
docker compose -f docker-compose.prod.yml --env-file .env build
log_info "Image buildée avec succès"
# Images téléchargées AVANT l'arrêt : un échec (Docker Hub indisponible) sort ici, site intact.
# Services nommés : scheduler et queue portent l'image construite sur place, qu'un pull global
# chercherait sur Docker Hub.
docker compose -f docker-compose.prod.yml --env-file .env pull db nginx
log_info "Images téléchargées"
echo ""

# 2. Arrêter les conteneurs existants
echo "Arrêt des conteneurs existants..."
# --profile outils : sans lui, down laisse tourner phpMyAdmin s'il a été lancé.
docker compose -f docker-compose.prod.yml --env-file .env --profile outils down 2>/dev/null || true
log_info "Conteneurs arrêtés"

# Purge les anciennes images et le build cache pour libérer l'espace disque.
# Après l'arrêt : avant, l'ancienne image est encore utilisée et ne serait pas purgée.
echo "Nettoyage des images Docker obsolètes..."
docker image prune -f
docker builder prune -f --keep-storage=5gb
log_info "Nettoyage terminé"
echo ""

# 3. Démarrer app, db.
#
# ⚠️ nginx, le scheduler ET le worker de queue démarrent PLUS TARD, après les migrations (étape 7b)
#    — pas seulement après la synchro des assets. Le nouveau code interroge des colonnes que la
#    migration n'a pas encore créées : ouvrir le site avant `migrate` renvoie des 500 (`Unknown column`)
#    sur tout ce que la migration touche, pendant toute sa durée — jusqu'à ~6 min lors de la refonte NAF
#    d'août 2026 (4,3 M de lignes réécrites). Scheduler et worker suivent la même règle : les crons de
#    réchauffage (toutes les 30 min) et les jobs échoueraient dans la même fenêtre. Le scheduler doit
#    aussi être ARRÊTÉ quand l'étape 7b libère les verrous (cf. 7b).
# `up` attend que db soit en bonne santé avant de démarrer app (healthcheck et depends_on de
# docker-compose.prod.yml, jusqu'à ~5 min) : plus de boucle d'attente.
echo "Démarrage des services (hors nginx, scheduler et queue)..."
docker compose -f docker-compose.prod.yml --env-file .env up -d --force-recreate app db
log_info "Services app/db démarrés"
echo ""

# 3b. Synchroniser TOUT le dossier public/ depuis la nouvelle image vers le volume
# Le named volume Docker "app_public" persiste entre les déploiements et masque les nouveaux fichiers.
# On copie l'intégralité de public/ (favicon, logo, build/, etc.) — pas seulement public/build/.
echo "Synchronisation des assets publics vers le volume..."
rm -rf /tmp/new_public  # Nettoyage défensif si un deploy précédent a planté
TEMP_CONTAINER=$(docker create laravel-inertia-app-prod true)
if ! docker cp "${TEMP_CONTAINER}:/var/www/public" /tmp/new_public; then
    log_error "Impossible de copier public/ depuis l'image !"
    docker rm "${TEMP_CONTAINER}" > /dev/null 2>&1 || true
    exit 1
fi
docker rm "${TEMP_CONTAINER}" > /dev/null
# Vider le volume via le conteneur en cours (find évite les erreurs sur répertoires)
docker exec laravel-inertia-app-prod sh -c 'find /var/www/public -mindepth 1 -delete'
# Copier les nouveaux fichiers dans le volume
if ! docker cp /tmp/new_public/. laravel-inertia-app-prod:/var/www/public/; then
    log_error "Impossible de copier les assets dans le volume !"
    rm -rf /tmp/new_public
    exit 1
fi
rm -rf /tmp/new_public
# Vérification : le manifest Vite doit être présent
if ! docker exec laravel-inertia-app-prod test -f /var/www/public/build/manifest.json; then
    log_error "manifest.json absent après sync — les assets ne sont pas à jour !"
    exit 1
fi
MANIFEST_DATE=$(docker exec laravel-inertia-app-prod stat -c '%y' /var/www/public/build/manifest.json 2>/dev/null || echo "?")
log_info "Assets publics synchronisés (manifest.json : ${MANIFEST_DATE})"
echo ""

# 5. Migrations
echo "Migrations..."
docker exec laravel-inertia-app-prod php artisan migrate --force
log_info "Migrations OK"
echo ""

# 6. Lien symbolique storage
echo "Lien symbolique storage..."
docker exec laravel-inertia-app-prod php artisan storage:link 2>/dev/null || log_warn "Lien déjà existant"
echo ""

# 7. Optimisation production
echo "Optimisation (cache config/routes/views)..."
docker exec laravel-inertia-app-prod php artisan optimize:clear
docker exec laravel-inertia-app-prod php artisan config:cache
docker exec laravel-inertia-app-prod php artisan route:cache
docker exec laravel-inertia-app-prod php artisan view:cache
log_info "Application optimisée"
echo ""

# 7b. Verrous, logs, puis ouverture du site — l'ordre compte
# 1. `down` (étape 2) tue les tâches en cours sans qu'elles relâchent leur verrou
#    withoutOverlapping. Un verrou orphelin empêche la commande de redémarrer, en
#    silence : elle n'apparaît ni en échec ni nulle part. Cf. bootstrap/app.php.
#    À faire scheduler ARRÊTÉ : sinon on libère le verrou d'une tâche vivante et le
#    tick suivant en lance une seconde en parallèle.
# 2. Le volume storage/logs est partagé entre `app` (root), `scheduler` et `queue` (www-data).
#    Le chown vient APRÈS les artisan des étapes 5-7, qui tournent en root et créent
#    sinon un laravel.log que scheduler et queue ne pourront plus ouvrir. Même règle pour le
#    volume storage/app/entreprises (ADR-015) : une commande `comptes:*` lancée à la main dans
#    `app` y laisse des dossiers à root, que `scheduler` ne pourrait plus écrire.
# 3. nginx, scheduler et queue seulement maintenant : cf. l'étape 3. `--no-deps` garantit
#    qu'aucune dépendance (`app`, `db`) n'est touchée : recréer `app` effacerait le cache de
#    config de l'étape 7 (`bootstrap/cache` n'est ni un volume ni dans l'image).
echo "Libération des verrous du scheduler..."
docker exec laravel-inertia-app-prod php artisan schedule:clear-cache
docker exec laravel-inertia-app-prod chown -R www-data:www-data /var/www/storage/logs
docker exec laravel-inertia-app-prod chown -R www-data:www-data /var/www/storage/app/entreprises
log_info "Verrous libérés, propriété des logs et des fichiers des entreprises normalisée (www-data)"

echo "Démarrage de nginx, du scheduler et du worker de queue..."
docker compose -f docker-compose.prod.yml --env-file .env up -d --no-deps --force-recreate nginx scheduler queue
log_info "nginx, scheduler et queue démarrés"
echo ""

# 7c. Réchauffer le cache vidé à l'étape 7
# Après l'ouverture du site, pas avant : la coupure s'allongerait de toute la durée des warms.
# La liste se lit dans le code, comme dans DEPLOY.md §5. artisan en www-data : cf. 7b, point 2.
echo "Réchauffage du cache..."
COMMANDES=""
if ! COMMANDES=$(docker exec -u www-data laravel-inertia-app-prod php artisan list --raw); then
    log_warn "artisan list en échec : cache non réchauffé"
fi
WARMS=$(printf '%s\n' "$COMMANDES" | awk '{print $1}' | grep -E ':warm(-|$)' || true)
if [ -n "$COMMANDES" ] && [ -z "$WARMS" ]; then
    log_warn "Aucune commande *:warm trouvée : cache non réchauffé"
fi
for c in $WARMS; do
    if docker exec -u www-data laravel-inertia-app-prod php artisan "$c"; then
        log_info "$c"
    else
        log_warn "$c en échec : le cache attendra le prochain passage du scheduler"
    fi
done
echo ""

# 8. Statut
echo "Statut des conteneurs :"
docker compose -f docker-compose.prod.yml ps
echo ""

# 9. Vérification
echo "Vérification de l'application..."
sleep 5
# Le port 8080 n'écoute que sur 172.17.0.1 (docker-compose.prod.yml) : localhost ne répond plus.
if curl -sf http://172.17.0.1:8080/up > /dev/null 2>&1; then
    log_info "Application accessible — health check OK"
else
    log_warn "L'app ne répond pas encore. Vérifie : docker compose -f docker-compose.prod.yml logs -f app"
fi
echo ""

echo "========================================="
echo "Déploiement terminé !"
echo "========================================="
echo ""
echo "Application : $APP_URL"
echo ""
echo "Commandes utiles :"
echo "  Logs           : docker compose -f docker-compose.prod.yml logs -f"
echo "  Arrêter        : docker compose -f docker-compose.prod.yml --profile outils down"
echo "  Redémarrer     : docker compose -f docker-compose.prod.yml restart"
echo "  Chaîne de nuit : docker exec -u www-data laravel-inertia-app-prod php artisan taches:enchainer nuit"
echo ""
