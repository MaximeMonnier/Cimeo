## Long terme — Décisions d'architecture

> Ces tickets ne peuvent pas être exécutés sans une décision préalable.
> Chaque prompt est un prompt de **discussion** pour aligner sur l'approche avant de coder.

---

### LT-1 · Décider du pattern data frontend : fetch client-side vs Inertia props

**Priorité** : 🔵 Décision architecture  
**Statut** : `[ ]` Discussion requise

**Contexte** : Module Reprise = props Inertia au chargement. Module Cessions = fetch
client-side. Deux patterns dans le même projet. Justifié pour `AnalyseSectorielle`
(7 panels dynamiques), moins évident pour `Dashboard` et `Entreprises` Cessions.

**Prompt de discussion** :

```
Lis resources/js/pages/ModuleCessions/Dashboard.tsx,
resources/js/pages/ModuleCessions/Entreprises.tsx,
resources/js/pages/Dashboard.tsx (Module Reprise),
resources/js/pages/Entreprises.tsx (Module Reprise).

Analyse pour chaque page Cessions : est-ce que les données sont filtrables dynamiquement
côté client, ou est-ce un chargement one-shot ?
Propose un tableau : pour chaque page Cessions, recommande "Inertia props" ou
"fetch client-side" en justifiant par le comportement réel de la page.
Ne code rien — c'est une aide à la décision.
```

---

### LT-2 · Activer l'authentification multi-utilisateurs (Fortify/Breeze)

**Priorité** : 🔵 Décision produit  
**Statut** : `[ ]` Discussion requise

**Contexte** : Fortify installé mais toutes les features commentées (inscription, reset,
2FA). Les favoris tournent sur un cookie anonyme 90j. Dès qu'un 2ème utilisateur
veut accéder à la plateforme, le système actuel ne tient plus.

**Prompt de discussion** :

```
Lis config/fortify.php, routes/web.php, resources/js/pages/auth/,
app/Http/Controllers/OpportunitiesController.php (section favoris),
app/Http/Middleware/HandleInertiaRequests.php.

Produis une checklist de migration vers auth multi-users :
1. Quelles features Fortify activer et dans quel ordre ?
2. Quelles pages React auth existent déjà vs à créer ?
3. Comment migrer les favoris cookie vers une table user_favorites ?
4. Quels controllers ont des données "par visiteur" à isoler par user ?
5. Quelles routes sont actuellement publiques et doivent rester publiques ?
Ne code rien.
```

---

### LT-3 · BodaccScanner : chunking mémoire pour les scans volumétriques

**Priorité** : 🔵 Décision scaling  
**Statut** : `[ ]` Discussion requise

**Contexte** : Le scanner accumule les SIRENs en mémoire. Sur 10k annonces ça passe.
Pour un backfill annuel ou un passage à 50k+ records, c'est un risque OOM.
Trois approches possibles (chunking, table staging, queue-based).

**Prompt de discussion** :

```
Lis app/Services/Bodacc/BodaccScanner.php en entier.
Lis app/Console/Commands/BodaccScanCommand.php.
Lis app/Jobs/ProcessCsvImportJob.php pour voir comment le streaming est fait pour CSV.

Analyse la structure actuelle du scanner :
1. À quel moment les SIRENs s'accumulent-ils en mémoire ?
2. Quel est le pic mémoire estimé pour 10k, 30k, 50k annonces ?
3. Propose les 3 options de refactoring (chunking yield, table staging, queue jobs)
   avec pour chacune : complexité d'implémentation, changements nécessaires,
   impact sur les crons existants.
Ne code rien.
```

---

### LT-4 · Wayfinder : activer ou désinstaller

**Priorité** : 🔵 Décision DX  
**Effort si activation** : 2–3h | **Effort si suppression** : 30 min  
**Statut** : `[ ]` Décision requise

**Contexte** : Package `laravel/wayfinder` installé, plugin Vite commenté dans
`vite.config.ts`, ~50 fichiers générés stales dans `resources/js/wayfinder/`,
zéro usage dans le codebase. Crée de la confusion pour tout nouveau développeur.

**Prompt si activation** :

```
Lis vite.config.ts, resources/js/wayfinder/ (structure), resources/js/app.tsx.
Lis la doc Wayfinder dans composer.json / package.json pour la version installée.

1. Décommente le plugin Wayfinder dans vite.config.ts
2. Lance php artisan wayfinder:generate --with-form (ne pas exécuter toi-même,
   donne la commande à lancer)
3. Choisis 2 pages (une Module Reprise, une Module Cessions) et montre comment
   migrer leurs fetch/route() vers les bindings Wayfinder générés
4. Liste les controllers non encore couverts par les fichiers générés stales
```

**Prompt si suppression** :

```
1. Supprime resources/js/wayfinder/ (dossier entier)
2. Dans vite.config.ts, supprime le bloc commenté du plugin wayfinder (pas juste
   le décommenter — le supprimer complètement)
3. Dans package.json, supprime @laravel/vite-plugin-wayfinder
4. Dans composer.json, supprime laravel/wayfinder
5. Vérifie qu'aucun fichier dans resources/js/ n'importe depuis '@/wayfinder' ou
   'js/wayfinder'
6. Mets à jour resources/js/wayfinder/CLAUDE.md en conséquence
```
