#!/bin/bash

set -e

echo "========================================="
echo "🚀 Déploiement de l'application M&A"
echo "========================================="
echo ""

# Couleurs pour les messages
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m' # No Color

# Fonction pour afficher les messages
log_info() {
    echo -e "${GREEN}✓${NC} $1"
}

log_warn() {
    echo -e "${YELLOW}⚠${NC} $1"
}

log_error() {
    echo -e "${RED}✗${NC} $1"
}

# Vérifier que Docker est installé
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

# Charger .env.prod (URL ngrok)
if [ -f .env.prod ]; then
    set -a
    source .env.prod
    set +a
    log_info "Configuration chargée depuis .env.prod"
    if [ -z "$NGROK_URL" ] || [ "$NGROK_URL" = "http://localhost:8080" ]; then
        log_warn "NGROK_URL non définie — l'app sera accessible uniquement en local (http://localhost:8080)"
    else
        log_info "URL ngrok : $NGROK_URL"
    fi
else
    log_warn ".env.prod introuvable — création avec valeur par défaut (localhost)"
    printf "# URL ngrok de l'application — à mettre à jour à chaque restart ngrok\n# Exemple : NGROK_URL=https://abc123.ngrok-free.app\nNGROK_URL=http://localhost:8080\n" > .env.prod
    set -a
    source .env.prod
    set +a
    log_warn "Mets à jour NGROK_URL dans .env.prod puis relance ./deploy.sh"
fi
echo ""

# 1. Arrêter les conteneurs existants
echo "📦 Arrêt des conteneurs existants..."
docker compose -f docker-compose.prod.yml down 2>/dev/null || true
log_info "Conteneurs arrêtés"
echo ""

# 2. Build de l'image
echo "🔨 Build de l'image Docker (cela peut prendre quelques minutes)..."
docker compose -f docker-compose.prod.yml build --no-cache
log_info "Image buildée avec succès"
echo ""

# 3. Démarrer les services
echo "🚀 Démarrage des services..."
docker compose -f docker-compose.prod.yml up -d
log_info "Services démarrés"
echo ""

# 4. Attendre que la base de données soit prête (connexion TCP depuis le conteneur app)
echo "⏳ Attente de la base de données (premier déploiement = import SQL en cours, peut prendre plusieurs minutes)..."
MAX_WAIT=1200
WAITED=0
until docker exec laravel-inertia-app-prod php -r "new PDO('mysql:host=db;port=3306;dbname=laravel', 'root', 'root');" > /dev/null 2>&1; do
    if [ $WAITED -ge $MAX_WAIT ]; then
        log_error "Timeout : la base de données n'est pas prête après ${MAX_WAIT}s"
        log_error "Vérifiez les logs : docker compose -f docker-compose.prod.yml logs db"
        exit 1
    fi
    sleep 5
    WAITED=$((WAITED + 5))
    echo "  ... attente MySQL (${WAITED}s / ${MAX_WAIT}s max)"
done
log_info "Base de données prête et accessible depuis l'application (${WAITED}s)"
echo ""

# 5. Exécuter les migrations
echo "🗄️  Exécution des migrations..."
docker exec laravel-inertia-app-prod php artisan migrate --force
log_info "Migrations exécutées"
echo ""

# 6. Créer le lien symbolique pour le storage
echo "🔗 Création du lien symbolique pour le storage..."
docker exec laravel-inertia-app-prod php artisan storage:link || log_warn "Lien déjà existant"
echo ""

# 7. Optimiser l'application
echo "⚡ Optimisation de l'application..."
docker exec laravel-inertia-app-prod php artisan config:cache
docker exec laravel-inertia-app-prod php artisan route:cache
docker exec laravel-inertia-app-prod php artisan view:cache
log_info "Application optimisée"
echo ""

# 8. Afficher le statut
echo "📊 Statut des conteneurs :"
docker compose -f docker-compose.prod.yml ps
echo ""

# 9. Vérifier que l'application répond
echo "🔍 Vérification de l'application..."
sleep 5
if curl -f http://localhost:8080 > /dev/null 2>&1; then
    log_info "Application accessible sur http://localhost:8080"
else
    log_warn "L'application ne répond pas encore, vérifiez les logs avec : docker compose -f docker-compose.prod.yml logs -f"
fi
echo ""

echo "========================================="
echo "✅ Déploiement terminé !"
echo "========================================="
echo ""
echo "📍 Application : http://localhost:8080"
echo ""
echo "🔧 Commandes utiles :"
echo "  - Voir les logs        : docker compose -f docker-compose.prod.yml logs -f"
echo "  - Arrêter l'app        : docker compose -f docker-compose.prod.yml down"
echo "  - Redémarrer l'app     : docker compose -f docker-compose.prod.yml restart"
echo "  - Scanner BODACC       : docker exec laravel-inertia-app-prod php artisan bodacc:scan"
echo ""
echo "🌐 Pour exposer avec ngrok :"
echo "  ngrok http 8080"
echo ""
