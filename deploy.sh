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
    log_error "Copie .env.prod.example en .env et remplis les variables."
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

# 1. Arrêter les conteneurs existants
echo "Arrêt des conteneurs existants..."
docker compose -f docker-compose.prod.yml --env-file .env down 2>/dev/null || true
log_info "Conteneurs arrêtés"
echo ""

# 2. Build de l'image
echo "Build de l'image Docker..."
docker compose -f docker-compose.prod.yml --env-file .env build
log_info "Image buildée avec succès"

# Purge les anciennes images et le build cache pour libérer l'espace disque
echo "Nettoyage des images Docker obsolètes..."
docker image prune -f
docker builder prune -f --keep-storage=5gb
log_info "Nettoyage terminé"
echo ""

# 3. Démarrer app, db, scheduler, phpmyadmin — nginx démarré après la synchro des assets
# (évite que nginx serve les anciens assets pendant le déploiement)
echo "Démarrage des services (hors nginx)..."
docker compose -f docker-compose.prod.yml --env-file .env up -d --force-recreate app db scheduler phpmyadmin
log_info "Services app/db/scheduler démarrés"
echo ""

# 3b. Synchroniser TOUT le dossier public/ depuis la nouvelle image vers le volume
# Le named volume Docker "app_public" persiste entre les déploiements et masque les nouveaux fichiers.
# On copie l'intégralité de public/ (favicon, logo, build/, etc.) — pas seulement public/build/.
echo "Synchronisation des assets publics vers le volume..."
rm -rf /tmp/new_public  # Nettoyage défensif si un deploy précédent a planté
TEMP_CONTAINER=$(docker create laravel-inertia-app-prod true)
docker cp "${TEMP_CONTAINER}:/var/www/public" /tmp/new_public
docker rm "${TEMP_CONTAINER}" > /dev/null
# Remplacer tout le contenu du volume par les fichiers de la nouvelle image
docker exec laravel-inertia-app-prod bash -c "rm -rf /var/www/public/* /var/www/public/.[!.]*" 2>/dev/null || true
docker cp /tmp/new_public/. laravel-inertia-app-prod:/var/www/public/
rm -rf /tmp/new_public
log_info "Assets publics synchronisés (favicon, logo, build/...)"
echo ""

# 3c. Démarrer nginx maintenant que les assets sont à jour dans le volume
echo "Démarrage de nginx..."
docker compose -f docker-compose.prod.yml --env-file .env up -d --force-recreate nginx
log_info "nginx démarré avec les nouveaux assets"
echo ""

# 4. Attendre que la base de données soit prête
echo "Attente de MySQL..."
MAX_WAIT=120
WAITED=0
until docker exec laravel-inertia-db-prod mysqladmin ping -u"${DB_USERNAME:-laravel}" -p"${DB_PASSWORD}" --silent > /dev/null 2>&1; do
    if [ $WAITED -ge $MAX_WAIT ]; then
        log_error "Timeout : MySQL n'est pas prête après ${MAX_WAIT}s"
        log_error "Vérifiez : docker compose -f docker-compose.prod.yml logs db"
        exit 1
    fi
    sleep 5
    WAITED=$((WAITED + 5))
    echo "  ... attente MySQL (${WAITED}s / ${MAX_WAIT}s max)"
done
log_info "MySQL prête (${WAITED}s)"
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

# 8. Statut
echo "Statut des conteneurs :"
docker compose -f docker-compose.prod.yml ps
echo ""

# 9. Vérification
echo "Vérification de l'application..."
sleep 5
if curl -sf http://localhost:8080/up > /dev/null 2>&1; then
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
echo "  Arrêter        : docker compose -f docker-compose.prod.yml down"
echo "  Redémarrer     : docker compose -f docker-compose.prod.yml restart"
echo "  Scanner BODACC : docker exec laravel-inertia-app-prod php artisan bodacc:scan"
echo ""
