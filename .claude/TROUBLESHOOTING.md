# 🔧 Guide de Dépannage - Scan BODACC

## Problèmes courants et solutions

---

### 1. ❌ Le scan s'arrête après ~10% ou 20%

**Symptômes** :
- Le scan détecte des milliers d'entreprises (ex: 20 120)
- S'arrête après avoir synchronisé seulement 10-20%
- Message d'erreur ou timeout

**Causes possibles** :
- Rate limit API SIRENE dépassé
- Timeout PHP
- Mémoire insuffisante

**Solutions** :

#### Solution A : Scanner moins de jours (RECOMMANDÉ) ⭐
```bash
# Au lieu de 30 jours, scanner 7 jours
docker-compose exec app php artisan bodacc:scan --days=7

# Résultat : ~3000-5000 entreprises au lieu de 20 000+
```

#### Solution B : Approche progressive
```bash
# Jour 1
docker-compose exec app php artisan bodacc:scan --days=7

# Jour 2 (ajoute 7 jours de plus)
docker-compose exec app php artisan bodacc:scan --days=14

# Jour 3 (ajoute encore 7-16 jours)
docker-compose exec app php artisan bodacc:scan --days=30
```

#### Solution C : Augmenter le timeout PHP
```bash
# Lancer avec timeout illimité
docker-compose exec app php -d max_execution_time=0 artisan bodacc:scan --deep
```

---

### 2. ⚠️ Erreur "429 Too Many Requests"

**Symptômes** :
```
❌ Erreur pour SIREN 123456789: 429 Too Many Requests
```

**Cause** : Rate limit API SIRENE dépassé

**Solution** : Le système gère automatiquement ✅

Le code détecte les erreurs 429 et :
1. Met en pause pendant 60 secondes
2. Retry automatiquement
3. Continue le scan

**Vérification** : Tu devrais voir dans les logs :
```
⏸️ Rate limit atteint, pause de 60 secondes...
```

**Si ça persiste** : Augmente le délai dans le code
```php
// Dans ScanBodaccCommand.php ligne 91
usleep(1000000); // Passer de 500ms à 1000ms
```

---

### 3. 🔄 Le scan trouve toujours les mêmes entreprises

**Symptômes** :
- Tu relances le scan
- Il trouve 20 000 SIREN
- Mais synchronise toujours les mêmes

**Cause** : C'est NORMAL ! ✅

Le scan trouve TOUS les SIREN sur la période, puis synchronise.
Avec `updateOrCreate()`, pas de doublons = mise à jour des existantes.

**Solution** : Utilise `--days` progressif plutôt que `--limit`

---

### 4. 💾 Le scan crash et perd la progression

**Symptômes** :
- Le scan s'arrête brutalement
- Tu dois tout recommencer

**Solution implémentée** : Sauvegarde automatique ✅

Le système sauvegarde la progression tous les 100 entreprises dans `scan_histories`.

**Pour vérifier** :
```bash
docker-compose exec app php artisan tinker
```
```php
// Voir le dernier scan
ScanHistory::latest()->first()

// Champs utiles :
// - companies_synced : combien synchronisées avant le crash
// - errors : nombre d'erreurs
// - duration : temps écoulé
```

**Recommandation** : Relance le scan, les entreprises déjà en base seront mises à jour (pas recréées).

---

### 5. 🐳 Le scheduler Docker ne tourne pas

**Symptômes** :
```bash
docker-compose ps | grep scheduler
# Rien ne s'affiche ou Status: Exited
```

**Solutions** :

#### A. Lancer le scheduler
```bash
docker-compose up -d scheduler
```

#### B. Vérifier les logs
```bash
docker-compose logs scheduler
```

#### C. Reconstruire si nécessaire
```bash
docker-compose down
docker-compose up -d --build
```

#### D. Vérifier la configuration
```bash
docker-compose exec app php artisan schedule:list
```

Devrait afficher :
```
0 6 * * * bodacc:scan ... Next Due: Tomorrow at 06:00
```

---

### 6. ⏰ Le scan automatique ne s'exécute pas à 6h

**Symptômes** :
- 6h passée, aucun scan lancé
- Aucune entrée dans `scan_histories`

**Vérifications** :

#### A. Le scheduler tourne-t-il ?
```bash
docker-compose ps | grep scheduler
# Doit afficher : Up X hours
```

#### B. Voir les logs du scheduler
```bash
docker-compose logs -f scheduler
```

À 6h pile, tu devrais voir :
```
Running scheduled command: bodacc:scan
```

#### C. Timezone correcte ?
```bash
docker-compose exec app php artisan tinker
```
```php
config('app.timezone')
// Doit afficher : Europe/Paris
```

Si ce n'est pas le cas, édite `.env` :
```env
APP_TIMEZONE=Europe/Paris
```

Puis redémarre :
```bash
docker-compose restart scheduler
```

---

### 7. 💥 Out of memory (mémoire insuffisante)

**Symptômes** :
```
PHP Fatal error: Allowed memory size exhausted
```

**Solutions** :

#### A. Augmenter la limite mémoire PHP
```bash
# Lancer avec plus de mémoire
docker-compose exec app php -d memory_limit=512M artisan bodacc:scan --deep
```

#### B. Scanner moins d'entreprises
```bash
# Scanner 7 jours au lieu de 30
docker-compose exec app php artisan bodacc:scan --days=7
```

---

### 8. 🔌 Erreur de connexion à la base de données

**Symptômes** :
```
SQLSTATE[HY000] [2002] Connection refused
```

**Solutions** :

#### A. Vérifier que MySQL tourne
```bash
docker-compose ps | grep db
# Doit afficher : Up
```

#### B. Redémarrer la base
```bash
docker-compose restart db
```

#### C. Attendre quelques secondes
MySQL peut prendre 10-30 secondes à démarrer.

```bash
# Attendre puis retry
sleep 10
docker-compose exec app php artisan bodacc:scan
```

---

### 9. 🔍 Comment vérifier que tout fonctionne ?

**Checklist complète** :

```bash
# 1. Tous les containers tournent
docker-compose ps
# Doit afficher : app, scheduler, db, nginx (tous Up)

# 2. Scheduler actif
docker-compose logs scheduler | tail -20
# Doit afficher : Running scheduled tasks...

# 3. Base de données accessible
docker-compose exec app php artisan tinker
>>> DB::connection()->getPdo();
# Doit retourner un objet PDO, pas d'erreur

# 4. Schedule configuré
docker-compose exec app php artisan schedule:list
# Doit afficher : bodacc:scan ... Next Due: ...

# 5. Test scan manuel
docker-compose exec app php artisan bodacc:scan --limit=10
# Doit synchroniser 10 entreprises en ~10-20 secondes
```

---

## 📊 Commandes de diagnostic

### Voir les statistiques
```bash
docker-compose exec app php artisan tinker
```
```php
// Total entreprises
Company::count()

// Cibles
Company::where('is_target', true)->count()

// Par statut
Company::where('health_status', 'liquidation')->count()
Company::where('health_status', 'judicial_recovery')->count()

// Dernier scan
ScanHistory::latest()->first()

// Tous les scans
ScanHistory::orderBy('created_at', 'desc')->get()
```

### Voir les logs Laravel
```bash
docker-compose exec app tail -f storage/logs/laravel.log
```

### Nettoyer et recommencer
```bash
# ATTENTION : Supprime TOUT
docker-compose down -v
docker-compose up -d
docker-compose exec app php artisan migrate:fresh
```

---

## 💡 Bonnes pratiques

### ✅ À FAIRE
1. **Commencer par un scan 7 jours** pour tester
2. **Surveiller les logs** pendant le premier scan
3. **Vérifier les statistiques** après chaque scan
4. **Laisser tourner la nuit** les scans longs
5. **Utiliser `--days` progressif** pour construire la base

### ❌ À ÉVITER
1. ~~Lancer plusieurs scans en parallèle~~ (rate limit)
2. ~~Utiliser `--limit` pour traiter progressivement~~ (ne traite toujours que les premiers)
3. ~~Arrêter brutalement un scan~~ (mais pas grave, progression sauvegardée)
4. ~~Scanner 30 jours sans timeout illimité~~ (risque timeout)

---

## 🆘 Support

Si le problème persiste après ces solutions :

1. **Copie les logs** :
   ```bash
   docker-compose logs scheduler > scheduler.log
   docker-compose logs app > app.log
   ```

2. **Vérifie la dernière erreur** :
   ```bash
   docker-compose exec app tail -50 storage/logs/laravel.log
   ```

3. **Partage les informations** :
   - Version Laravel : `docker-compose exec app php artisan --version`
   - Nombre d'entreprises en base : `Company::count()`
   - Dernier scan : `ScanHistory::latest()->first()`
