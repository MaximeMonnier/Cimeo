# Guide de déploiement — M&A Platform

> Déploiement sur VPS avec Portainer + Nginx reverse proxy.

---

## Prérequis serveur

- Docker + Docker Compose installés
- Nginx externe (Portainer) configuré en reverse proxy vers le port **8080**
- Au minimum **20 GB** d'espace disque disponible (app + BDD 6GB)
- Git installé

---

## Déploiement initial (première fois)

### 1. Cloner le repo

```bash
git clone https://github.com/VOTRE_USER/VOTRE_REPO.git /opt/ma-platform
cd /opt/ma-platform
```

### 2. Créer le fichier `.env`

```bash
cp .env.prod.example .env
nano .env
```

Renseigner obligatoirement :
- `APP_KEY` — générer avec la commande ci-dessous
- `APP_URL` — ton domaine (ex: `https://ma.example.com`)
- `DB_PASSWORD` — mot de passe fort
- `DB_ROOT_PASSWORD` — mot de passe root fort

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
scp dump.sql.gz user@serveur:/opt/ma-platform/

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

```bash
cd /opt/ma-platform
git pull origin main
./deploy.sh
```

Le script rebuild l'image et réapplique les migrations automatiquement.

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
- `laravel-inertia-nginx-prod` — Nginx (port 8080)

---

## Commandes utiles

```bash
# Accéder au container app
docker exec -it laravel-inertia-app-prod sh

# Scanner BODACC manuellement
docker exec laravel-inertia-app-prod php artisan bodacc:scan --days=1

# Vérifier les crons planifiés
docker exec laravel-inertia-app-prod php artisan schedule:list

# Vider les caches
docker exec laravel-inertia-app-prod php artisan cache:clear
docker exec laravel-inertia-app-prod php artisan config:clear
docker exec laravel-inertia-app-prod php artisan route:clear

# Redémarrer l'app uniquement
docker compose -f docker-compose.prod.yml restart app

# Arrêter tout (données conservées)
docker compose -f docker-compose.prod.yml down

# ⚠️ ATTENTION — supprime aussi la BDD
docker compose -f docker-compose.prod.yml down -v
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
en dernier** (étape 7b) : verrous libérés et logs remis à `www-data` alors qu'aucune tâche
ne tourne, puis seulement `up -d scheduler`. Ne pas remettre son démarrage à l'étape 3.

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
├── .env.prod.example           # Template .env à copier sur le serveur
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
