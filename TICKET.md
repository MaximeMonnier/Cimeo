## Long terme — Décisions d'architecture

> Ces tickets ne peuvent pas être exécutés sans une décision préalable.
> Chaque prompt est un prompt de **discussion** pour aligner sur l'approche avant de coder.

### LT-2 · Activer l'authentification multi-utilisateurs (Fortify/Breeze)

**Priorité** : 🔵 Décision produit  
**Statut** : `[x]` Analyse complète — décision produit requise (voir ADR-002 dans DECISIONS.md)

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

### LT-4 · Wayfinder : activer ou désinstaller

**Priorité** : 🔵 Décision DX  
**Statut** : `[x]` ✅ Décidé et implémenté — **Wayfinder supprimé**

**Décision** : suppression choisie. `laravel/wayfinder`, `@laravel/vite-plugin-wayfinder`
et le dossier `resources/js/wayfinder/` ont été retirés du projet. Voir ADR-004 dans
`DECISIONS.md` pour le raisonnement complet.

