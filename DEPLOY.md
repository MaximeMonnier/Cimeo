# 🚀 Guide de déploiement - Application M&A

Ce guide vous explique comment déployer l'application en mode production et l'exposer avec ngrok pour votre présentation.

## 📋 Prérequis

- Docker et Docker Compose installés
- ngrok installé (optionnel, pour exposer publiquement)
- Port 8080 disponible

## ⚡ Déploiement rapide (1 commande)

```bash
./deploy.sh
```

Ce script va automatiquement :
1. ✅ Arrêter les conteneurs existants
2. ✅ Builder l'image Docker avec les assets Vite compilés
3. ✅ Démarrer tous les services (app, scheduler, nginx, db)
4. ✅ Attendre que MySQL soit prêt (import automatique de `DB/` au premier lancement)
5. ✅ Exécuter les migrations
6. ✅ Optimiser l'application (cache config, routes, views)
7. ✅ Vérifier que l'application fonctionne

**Temps estimé** :
- **Premier déploiement** : 10-20 minutes (import de la base de données inclus)
- **Déploiements suivants** : 3-5 minutes (le volume `dbdata` existe déjà, pas de ré-import)

## 🔧 Déploiement manuel

Si vous préférez contrôler chaque étape :

### 1. Arrêter les conteneurs existants (si nécessaire)

```bash
docker-compose -f docker-compose.prod.yml down
```

### 2. Build de l'image Docker

```bash
docker-compose -f docker-compose.prod.yml build --no-cache
```

Cette étape va :
- Installer les dépendances npm
- **Builder les assets Vite** (React + CSS) en mode production
- Compiler l'image PHP avec toutes les dépendances

### 3. Démarrer les services

```bash
docker-compose -f docker-compose.prod.yml up -d
```

Services démarrés :
- `app` : Application Laravel (PHP-FPM)
- `scheduler` : Scheduler Laravel pour les scans BODACC quotidiens
- `db` : MySQL 8.0
- `nginx` : Serveur web (port 8080)

> **Premier déploiement** : MySQL importe automatiquement les fichiers SQL du dossier `DB/` avant d'accepter les connexions. Attendez que MySQL soit opérationnel avant de continuer :
> ```bash
> # Surveiller l'import en cours
> docker-compose -f docker-compose.prod.yml logs -f db
>
> # Tester quand MySQL est prêt
> docker exec laravel-inertia-db-prod mysql -uroot -proot -e "SELECT 1"
> ```

### 4. Migrer la base de données

```bash
docker exec laravel-inertia-app-prod php artisan migrate --force
```

### 5. Optimiser l'application

```bash
docker exec laravel-inertia-app-prod php artisan config:cache
docker exec laravel-inertia-app-prod php artisan route:cache
docker exec laravel-inertia-app-prod php artisan view:cache
docker exec laravel-inertia-app-prod php artisan storage:link
```

## 🌐 Exposer avec ngrok

L'application est maintenant accessible sur **un seul port (8080)**, ce qui est parfait pour ngrok.

### Installer ngrok (si pas déjà fait)

```bash
# Sur Linux/WSL
curl -s https://ngrok-agent.s3.amazonaws.com/ngrok.asc | sudo tee /etc/apt/trusted.gpg.d/ngrok.asc >/dev/null
echo "deb https://ngrok-agent.s3.amazonaws.com buster main" | sudo tee /etc/apt/sources.list.d/ngrok.list
sudo apt update && sudo apt install ngrok
```

### Authentification ngrok

```bash
ngrok config add-authtoken VOTRE_TOKEN
```

Obtenez votre token sur : https://dashboard.ngrok.com/get-started/your-authtoken

### Démarrer ngrok

```bash
ngrok http 8080
```

Vous obtiendrez une URL publique comme :
```
Forwarding  https://abc123.ngrok.io -> http://localhost:8080
```

### ⚠️ Important : Mettre à jour APP_URL

Une fois que vous avez votre URL ngrok, mettez à jour le fichier `.env` :

```env
APP_URL=https://votre-url-ngrok.ngrok.io
```

Puis redémarrez l'application :

```bash
docker-compose -f docker-compose.prod.yml restart app
docker exec laravel-inertia-app-prod php artisan config:cache
```

## 🔍 Vérifications

### Vérifier que tous les services tournent

```bash
docker-compose -f docker-compose.prod.yml ps
```

Tous les services doivent être "Up".

### Vérifier les logs

```bash
# Tous les services
docker-compose -f docker-compose.prod.yml logs -f

# Un service spécifique
docker-compose -f docker-compose.prod.yml logs -f app
docker-compose -f docker-compose.prod.yml logs -f nginx
```

### Tester l'application

```bash
curl http://localhost:8080
```

Vous devriez voir le HTML de votre application.

### Vérifier que les assets sont bien servis

```bash
curl -I http://localhost:8080/build/assets/app-XXXXX.js
```

Devrait retourner `200 OK`.

## 📊 Commandes utiles

### Scanner BODACC manuellement

```bash
docker exec laravel-inertia-app-prod php artisan bodacc:scan --days=1
```

### Accéder au conteneur

```bash
docker exec -it laravel-inertia-app-prod sh
```

### Voir les routes

```bash
docker exec laravel-inertia-app-prod php artisan route:list
```

### Nettoyer le cache

```bash
docker exec laravel-inertia-app-prod php artisan cache:clear
docker exec laravel-inertia-app-prod php artisan config:clear
docker exec laravel-inertia-app-prod php artisan route:clear
docker exec laravel-inertia-app-prod php artisan view:clear
```

### Redémarrer l'application

```bash
docker-compose -f docker-compose.prod.yml restart app
```

### Arrêter l'application

```bash
docker-compose -f docker-compose.prod.yml down
```

### Supprimer tout (données incluses)

```bash
docker-compose -f docker-compose.prod.yml down -v
```

## 🐛 Dépannage

### L'import de la base de données est lent (premier déploiement)

C'est normal pour une base volumineuse. Suivre la progression :
```bash
docker-compose -f docker-compose.prod.yml logs -f db
```
MySQL affiche `[Note] mysqld: ready for connections` quand l'import est terminé.

Si vous utilisez `deploy.sh`, il attend automatiquement jusqu'à 10 minutes. Au-delà, vérifiez les logs `db`.

> **Note** : `docker-compose -f docker-compose.prod.yml down -v` supprime le volume `dbdata`. Au prochain `up`, MySQL ré-importera automatiquement depuis `DB/`.

### L'application ne démarre pas

1. Vérifier les logs :
```bash
docker-compose -f docker-compose.prod.yml logs app
```

2. Vérifier que le port 8080 n'est pas déjà utilisé :
```bash
sudo netstat -tulpn | grep 8080
# ou
sudo ss -tulpn | grep 8080
```

3. Reconstruire complètement :
```bash
docker-compose -f docker-compose.prod.yml down -v
docker-compose -f docker-compose.prod.yml build --no-cache
docker-compose -f docker-compose.prod.yml up -d
```

### Les assets ne se chargent pas

1. Vérifier que le dossier `public/build` existe dans le conteneur :
```bash
docker exec laravel-inertia-app-prod ls -la /var/www/public/build
```

2. Vérifier les permissions :
```bash
docker exec laravel-inertia-app-prod chown -R www-data:www-data /var/www/public
```

### Erreur de connexion à la base de données

1. Vérifier que MySQL est démarré :
```bash
docker-compose -f docker-compose.prod.yml ps db
```

2. Tester la connexion :
```bash
docker exec laravel-inertia-db-prod mysql -uroot -proot -e "SELECT 1"
```

### Le scheduler ne fonctionne pas

1. Vérifier les logs du scheduler :
```bash
docker-compose -f docker-compose.prod.yml logs scheduler
```

2. Vérifier les tâches planifiées :
```bash
docker exec laravel-inertia-app-prod php artisan schedule:list
```

## 📁 Architecture des fichiers

```
.
├── DB/                         # Dump SQL — importé automatiquement au 1er lancement
├── docker/
│   ├── Dockerfile              # Dockerfile développement
│   ├── Dockerfile.prod         # Dockerfile production (avec build Vite)
│   └── nginx/
│       ├── nginx.conf          # Config Nginx dev
│       └── nginx.prod.conf     # Config Nginx prod (avec cache)
├── docker-compose.yml          # Compose dev (avec node service)
├── docker-compose.prod.yml     # Compose prod (sans node service)
├── deploy.sh                   # Script de déploiement automatique
├── .dockerignore               # Fichiers exclus du build
└── .env.production.example     # Variables d'environnement de production
```

## 🎯 Différences Dev vs Production

| Aspect | Développement | Production |
|--------|---------------|------------|
| **Vite** | Dev server (port 5173) | Assets buildés dans `/public/build` |
| **Ports exposés** | 8080 (app) + 5173 (vite) | 8080 uniquement |
| **Assets** | Compilés à la volée | Pré-compilés et optimisés |
| **Hot reload** | ✅ Oui | ❌ Non |
| **Cache** | ❌ Désactivé | ✅ Activé (nginx + Laravel) |
| **Debug** | ✅ Activé | ❌ Désactivé |
| **Composer** | Toutes les dépendances | Production uniquement (`--no-dev`) |
| **ngrok** | ❌ Nécessite 2 ports | ✅ 1 seul port |

## ✅ Checklist avant présentation

- [ ] L'application démarre sans erreur
- [ ] Tous les services sont "Up" (`docker-compose ps`)
- [ ] L'application est accessible sur http://localhost:8080
- [ ] Les assets se chargent correctement (pas d'erreur 404 dans la console)
- [ ] ngrok est configuré et fonctionne
- [ ] APP_URL est mis à jour avec l'URL ngrok
- [ ] La base de données est chargée (import `DB/` automatique au 1er lancement)
- [ ] Le scan quotidien fonctionne (vérifier les logs du scheduler)
- [ ] Les pages principales s'affichent correctement

## 🎉 Vous êtes prêt !

Votre application est maintenant déployée et accessible publiquement via ngrok.

**URL locale** : http://localhost:8080
**URL publique** : https://votre-url.ngrok.io

Bonne présentation ! 🚀
