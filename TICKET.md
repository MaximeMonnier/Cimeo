## 🟠 P-3 · ApiResponds — 7 réponses directes à unifier

**Priorité** : Moyenne — shapes de réponse incohérentes  
**Effort** : 2h  
**Fichiers** : `OpportunitiesController.php`, `CompanyController.php`, `BodaccController.php`, `AdminController.php`, `AnalyticsController.php`  
**Modèle à suivre** : `AnalyseSectorielleController.php`

> ⚠️ **Faire après P-2** — P-2 modifie OpportunitiesController

> ⚠️ **Attention frontend** — certaines de ces réponses sont consommées
> directement côté React. Vérifier avant de changer le format.

**Prompt** :

```
Corrige les 7 response()->json() directs qui court-circuitent
le trait ApiResponds (ticket P-3).

Violations identifiées :
- OpportunitiesController.php ligne 96 — Paginator brut
- CompanyController.php lignes 67, 104, 110 — Paginator + tableaux bruts
- BodaccController.php ligne 14 — DTO brut
- AdminController.php ligne 19 — tableau brut
- AnalyticsController.php lignes 118, 127 — tableaux bruts

Pour CHAQUE violation, avant de modifier :
1. Montre la réponse actuelle
2. Identifie comment le frontend consomme cette réponse
   (cherche le fetch/router.visit correspondant dans resources/js)
3. Si le frontend attend response.data → migration transparente
   Si le frontend attend response directement → mettre à jour
   le frontend en même temps

Traite les violations une par une.
Modèle : AnalyseSectorielleController — apiSuccess() / apiError().
Format cible : { success: bool, data: ..., message?: string }
```

---

## 🟡 P-4 · CompanyLookupController — appel HTTP direct

**Priorité** : Faible — chemin de fallback, impact limité  
**Effort** : 1h  
**Fichier** : `app/Http/Controllers/Company/CompanyLookupController.php`  
**Modèle à suivre** : `MesDonneesController.php` → `AnnuaireEntreprisesService`

**Prompt** :

```
Corrige la violation Service layer dans CompanyLookupController (ticket P-4).

La méthode privée fetchFromAnnuaire() (lignes 172-213) fait un appel
Http::timeout(8)->get(...) directement au lieu d'utiliser
AnnuaireEntreprisesConnector.

1. Montre-moi fetchFromAnnuaire() complète
2. Montre-moi comment AnnuaireEntreprisesConnector expose ses méthodes
3. Remplace l'appel Http:: par le connecteur Saloon approprié
4. Si la méthode nécessaire n'existe pas dans le connecteur,
   crée-la d'abord dans AnnuaireEntreprisesConnector
5. Montre le diff final

Ne pas changer le comportement — juste remplacer Http:: par le connecteur.
```

---

## 📋 Tableau de suivi

| Ticket        | Statut     | Session | Date |
| ------------- | ---------- | ------- | ---- |
| P-1 session 1 | ⬜ À faire | —       | —    |
| P-1 session 2 | ⬜ À faire | —       | —    |
| P-2 session 1 | ⬜ À faire | —       | —    |
| P-2 session 2 | ⬜ À faire | —       | —    |
| P-2 session 3 | ⬜ À faire | —       | —    |
| P-3           | ⬜ À faire | —       | —    |
| P-4           | ⬜ À faire | —       | —    |

**Ordre recommandé** : P-1 → P-2 (sessions 1+2+3) → P-3 → P-4

**Statuts** : ⬜ À faire · 🔄 En cours · ✅ Terminé · ⏸️ Bloqué

---

## 🔄 Après chaque session

```
/update-claude-docs
```

Et mets à jour PATTERNS.md si un pattern évolue pendant le refacto.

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
