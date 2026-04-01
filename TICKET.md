# TICKET.md — Backlog Technique (Audit 17 mars 2026)

> Résultat d'un audit complet du code après la v1.5.0.
> Chaque ticket inclut un prompt prêt à l'emploi pour le résoudre avec Claude Code.
> Statut : `[ ]` ouvert · `[x]` résolu · `[~]` en cours

---

## CRITIQUE

### T-C01 — CSV Injection dans l'export Module Cessions
**Fichier** : `app/Http/Controllers/ModuleCessions/EntreprisesController.php` ~L123-142
**Problème** : L'export CSV du Module Cessions n'applique aucune sanitization sur les champs `raison_sociale`, `dirigeant`, etc. Une valeur commençant par `=`, `+`, `-`, `@` sera interprétée comme formule Excel.
Le Module Reprise (`OpportunitiesController::sanitizeCsvField()`) est, lui, protégé.

**Prompt** :
```
Dans app/Http/Controllers/ModuleCessions/EntreprisesController.php, lis la méthode d'export CSV
et ajoute une méthode privée sanitizeCsvField() identique à celle de OpportunitiesController.php
(préfixe ' si le champ commence par =, +, -, @, TAB, CR).
Applique cette sanitization sur tous les champs de fputcsv() dans l'export.
```

---

## HAUTE PRIORITÉ

### T-H01 — N+1 dans AnalyticsController — carte des entreprises
**Fichier** : `app/Http/Controllers/AnalyticsController.php` ~L221-246
**Problème** : La requête pour la carte géographique fait `whereHas('opportunityScore')` puis itère sur les résultats sans sélectionner seulement les colonnes nécessaires. Requête SELECT * sur potentiellement 10 000+ entreprises.

**Prompt** :
```
Dans app/Http/Controllers/AnalyticsController.php, dans la méthode qui retourne les données
de carte (companiesMap ou similaire), ajoute ->select(['id','siren','name','city','postal_code',
'health_status','effectifs','latitude','longitude']) avant le with('opportunityScore:id,company_id,
score,level'). Vérifie que le with() est bien présent pour éviter le N+1 sur opportunityScore.
```

---

### T-H02 — N+1 dans MesDonneesController — page favoris
**Fichier** : `app/Http/Controllers/MesDonneesController.php` ~L45-55
**Problème** : `Company::whereIn('id', $favoriteIds)` sans `with(['opportunityScore', 'valuation'])`. Chaque accès à `$company->opportunityScore` et `$company->valuation` dans la vue génère une requête séparée.

**Prompt** :
```
Dans app/Http/Controllers/MesDonneesController.php, dans la méthode qui charge les favoris
(whereIn sur company ids), ajoute ->with(['opportunityScore', 'valuation']) à la requête
Company pour éviter les requêtes N+1 lors de l'affichage.
```

---

### T-H03 — Rate limiting manquant sur /api/companies/{company}/enrichment
**Fichier** : `routes/company.php` (ou `routes/web.php`)
**Problème** : La route GET `/api/companies/{company}/enrichment` n'a aucun rate limiting. Un bot peut scraper toutes les données d'enrichissement sans restriction.

**Prompt** :
```
Trouve la route GET /api/companies/{company}/enrichment dans les fichiers routes/.
Ajoute le middleware throttle:30,1 sur cette route (30 requêtes par minute par IP).
Vérifie que les autres routes /api/companies/* ont bien le throttle existant.
```

---

### T-H04 — CSRF token dupliqué dans Opportunites.tsx (n'utilise pas le hook)
**Fichier** : `resources/js/pages/Opportunites.tsx` ~L83-85 et L110-112
**Problème** : Le token CSRF est récupéré en inline via `document.querySelector('meta[name="csrf-token"]')` à deux endroits au lieu d'utiliser le hook `useCsrfToken` créé pour cet usage.

**Prompt** :
```
Dans resources/js/pages/Opportunites.tsx, remplace les deux occurrences d'accès inline au
CSRF token (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'))
par l'import et l'utilisation du hook useCsrfToken depuis @/hooks/useCsrfToken.
Vérifie que le hook est utilisé de la même façon que dans Dashboard.tsx ou EntrepriseDetails.tsx.
```

---

### T-H05 — Cookie visiteur incohérent : 365j dans MesDonneesController vs 90j partout ailleurs
**Fichier** : `app/Http/Controllers/MesDonneesController.php` ~L235
**Problème** : `cookie()->queue($cookieName, $visitorId, 60 * 24 * 365)` — 365 jours au lieu de 90 jours comme défini dans `OpportunitiesController` lors du T-08.

**Prompt** :
```
Dans app/Http/Controllers/MesDonneesController.php, trouve toutes les occurrences de
cookie()->queue() pour le cookie 'ma_visitor_id' et change la durée à 60 * 24 * 90 (90 jours)
pour être cohérent avec OpportunitiesController.php.
```

---

## MOYENNE PRIORITÉ

### T-M01 — Paramètre search non trimmé avant LIKE query
**Fichier** : `app/Http/Controllers/OpportunitiesController.php` ~L410
**Problème** : `$request->search` est utilisé directement dans `LIKE "%{$search}%"` sans `trim()`. Des espaces aux extrémités ("  SIREN  ") empêchent les matchs corrects.

**Prompt** :
```
Dans app/Http/Controllers/OpportunitiesController.php, dans la méthode applyFilters()
(ou là où le paramètre search est utilisé dans une clause LIKE), ajoute trim() :
$search = trim((string) $request->search);
Vérifie qu'il n'y a pas d'autres paramètres texte non trimmés dans les filtres.
```

---

### T-M02 — Taille des filtres array non bornée (risque DoS)
**Fichier** : `app/Http/Requests/OpportunityFilterRequest.php` (ou `OpportunitiesController.php`)
**Problème** : Les paramètres `sectors[]` et `departments[]` n'ont aucune limite de taille. Un attaquant peut envoyer un tableau de 10 000 valeurs et dégrader les performances.

**Prompt** :
```
Dans app/Http/Requests/OpportunityFilterRequest.php (ou là où les règles de validation des
filtres sont définies), ajoute les règles suivantes :
'sectors' => 'nullable|array|max:50',
'departments' => 'nullable|array|max:50',
'sectors.*' => 'string|max:10',
'departments.*' => 'string|max:5',
Si le fichier Request n'existe pas, crée-le et utilise-le dans OpportunitiesController.
```

---

### T-M03 — catch(\Exception) au lieu de catch(\Throwable) dans les services
**Fichiers** : `app/Services/AnnuaireEntreprisesService.php`, `app/Services/ProcedureTimelineService.php`, `app/Services/Company/CompanyQualifier.php`, `app/Services/PappersService.php` et ~15 autres
**Problème** : `catch (\Exception $e)` ne capture pas les `TypeError`, `ParseError`, `Error` etc. Ces erreurs crashent silencieusement les commandes batch (comme le bug InseeDto qu'on vient de corriger).

**Prompt** :
```
Dans tous les fichiers de app/Services/ et app/Console/Commands/, remplace les catch(\Exception $e)
par catch(\Throwable $e) dans les blocs try/catch qui entourent des traitements par lot
(enrichissement, scoring, sync). Ne pas changer les catch qui attrapent des exceptions métier
spécifiques (ex: catch(InpiAuthException $e)). Utilise grep pour trouver toutes les occurrences :
grep -rn "catch (\\\\Exception" app/Services/ app/Console/Commands/
```

---

### T-M04 — Types any dans EntrepriseDetails.tsx
**Fichier** : `resources/js/pages/EntrepriseDetails.tsx` ~L68-69
**Problème** : `documents: any[]` et `valuation: any` ne sont pas typés. Ça empêche la détection d'erreurs TypeScript et autocomplétion IDE.

**Prompt** :
```
Dans resources/js/pages/EntrepriseDetails.tsx, remplace les types any[] et any pour
documents et valuation par des interfaces TypeScript précises.
Crée les interfaces CompanyDocument et CompanyValuation en te basant sur les colonnes
réelles des tables company_documents et company_valuations (lis les migrations ou models).
Place ces interfaces dans resources/js/types/index.ts si ce fichier existe, sinon en haut du fichier.
```

---

### T-M05 — computeStats() sans cache dans OpportunitiesController
**Fichier** : `app/Http/Controllers/OpportunitiesController.php`
**Problème** : La méthode `computeStats()` exécute plusieurs COUNT(*) sur la table companies à chaque chargement de la page Opportunités. Ces données ne changent pas souvent et devraient être cachées 30min comme le dashboard.

**Prompt** :
```
Dans app/Http/Controllers/OpportunitiesController.php, entoure le contenu de computeStats()
(ou l'appel à cette méthode) avec Cache::remember('opportunities.stats', 1800, fn() => [...])
pour un cache de 30 minutes. Utilise Cache::forget('opportunities.stats') après chaque
scoring:calculate réussi si possible, sinon le TTL de 30min suffit.
```

---

### T-M06 — Incohérence format des réponses d'erreur API
**Fichiers** : Plusieurs controllers
**Problème** : Les réponses d'erreur JSON ne sont pas standardisées :
- `{ error: '...' }` dans certains controllers
- `{ success: false, message: '...' }` dans d'autres
- `{ message: '...' }` dans d'autres encore

**Prompt** :
```
Audite tous les return response()->json() dans app/Http/Controllers/ qui représentent des erreurs
(status 4xx/5xx ou success:false). Standardise toutes les réponses d'erreur sur le format :
{ "success": false, "message": "..." }
Et toutes les réponses de succès sur :
{ "success": true, "data": ... }
ou juste les données directement (pour les endpoints qui retournent des collections).
Utilise grep pour lister toutes les occurrences : grep -rn "response()->json" app/Http/Controllers/
```

---

### T-M07 — TODO non résolus dans CompanyEnrichmentController
**Fichier** : `app/Http/Controllers/Company/CompanyEnrichmentController.php` ~L39-40
**Problème** : `court_name => null` et `case_number => null` avec TODO depuis plusieurs mois. Ces champs existent dans les annonces BODACC (`tribunal`, `numeroJugement`) mais ne sont pas extraits.

**Prompt** :
```
Dans app/Http/Controllers/Company/CompanyEnrichmentController.php, lis les lignes avec les
TODO sur court_name et case_number. Puis lis le modèle BodaccAnnouncement pour voir les
colonnes disponibles (tribunal, numero_jugement ou similaires). Extrais ces valeurs depuis
les BodaccAnnouncements liées à l'entreprise au lieu de retourner null.
```

---

## FAIBLE PRIORITÉ

### T-F01 — Vérifier soft-delete sur DB::table('bodacc_scan') dans ModuleCessions
**Fichiers** : `app/Http/Controllers/ModuleCessions/EntreprisesController.php`, `app/Services/InpiEnrichmentService.php`
**Problème** : Des requêtes `DB::table('bodacc_scan')` sont utilisées sans vérifier si cette table a un champ `deleted_at`. Si soft-delete est activé, les données supprimées apparaîtraient.

**Prompt** :
```
Vérifie si la table bodacc_scan a une colonne deleted_at (lis la migration correspondante
dans database/migrations/). Si oui, ajoute ->whereNull('deleted_at') sur toutes les
requêtes DB::table('bodacc_scan') dans :
- app/Http/Controllers/ModuleCessions/EntreprisesController.php
- app/Services/InpiEnrichmentService.php
- Partout où DB::table('bodacc_scan') est utilisé (grep -rn pour trouver toutes occurrences)
```

---

### T-F02 — Supprimer la méthode schedule() vide dans Kernel.php
**Fichier** : `app/Console/Kernel.php`
**Problème** : La classe `Kernel` hérite de `ConsoleKernel` qui a sa propre méthode `schedule()`. Le commentaire actuel est suffisant mais le fichier pourrait être encore simplifié si Laravel 12 n'utilise plus Kernel du tout.

**Prompt** :
```
Vérifie si app/Console/Kernel.php est encore nécessaire en Laravel 12 (lis bootstrap/app.php
pour voir comment les commandes sont chargées). Si la méthode commands() avec $this->load()
est l'unique raison de garder ce fichier, documente-le clairement. Sinon, si les commandes
sont auto-découvertes en Laravel 12, supprime le fichier et vérifie que php artisan list
affiche toujours toutes les commandes.
```

---

### T-F03 — Taille enrichment_logs — purge des anciens logs
**Table** : `enrichment_logs` (311 247 lignes actuellement)
**Problème** : La table grossit sans limite. Les logs anciens (> 30 jours) par company/source ne servent plus à rien puisque seul le dernier log par entreprise est utilisé pour décider de re-enrichir ou non.

**Prompt** :
```
Crée une commande Artisan logs:purge qui supprime les anciens enrichment_logs en gardant
uniquement le dernier log par (company_id, source_type). La commande doit :
1. Accepter --days=30 (ne purger que les logs plus vieux que N jours)
2. Afficher combien de lignes seront supprimées avant (dry-run par défaut)
3. Utiliser --execute pour confirmer la suppression
4. Planifie cette commande dans bootstrap/app.php (ex: hebdomadaire le dimanche à 04:30)
La requête SQL de base :
DELETE el FROM enrichment_logs el
INNER JOIN (SELECT source_type, company_id, MAX(id) as max_id FROM enrichment_logs GROUP BY source_type, company_id) latest
ON el.source_type = latest.source_type AND el.company_id = latest.company_id AND el.id < latest.max_id
WHERE el.created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)
```

---

### T-F04 — Ajouter index sur enrichment_logs(company_id, source_type)
**Table** : `enrichment_logs`
**Problème** : Les requêtes `WHERE company_id = X AND source_type = 'boamp'` dans `EnrichFromBoampCommand` font un full scan si pas d'index composite.

**Prompt** :
```
Crée une migration qui ajoute un index composite sur enrichment_logs(company_id, source_type)
si cet index n'existe pas déjà. Vérifie d'abord avec :
SHOW INDEX FROM enrichment_logs WHERE Key_name LIKE '%company%';
Si absent, crée la migration :
Schema::table('enrichment_logs', function(Blueprint $table) {
    $table->index(['company_id', 'source_type'], 'idx_enrichment_company_source');
});
```

---

---

## MODULE NAF — Centralisation (v1.6.0)

### [x] T-NAF01 — config/naf.php + NafService (source de vérité unique)
**Réalisé :** `config/naf.php` (88 divisions, familles, couleurs, scores), `app/Services/NafService.php` (singleton, génère CASE WHEN depuis config), `AppServiceProvider` mis à jour.

### [x] T-NAF02 — Migrer SectorCriterion + OpportunityScorer
**Réalisé :** `SectorCriterion` injecte `NafService`, suppression de `SECTOR_SCORES` et `getSectorName()` hardcodés. `OpportunityScorer` résout `SectorCriterion` via le container Laravel.

### [x] T-NAF03 — Migrer AnalyseSectorielleController (supprimer CASE WHEN SQL)
**Réalisé :** Les deux constantes `FAMILLE_SQL` / `COMPANY_FAMILLE_SQL` et `FAMILLE_TO_NAF_FILTER` supprimées. Remplacées par `NafService::buildFamilleSQL()` et `familleToNafFilter()`.

### [x] T-NAF04 — Enrichir topSectors avec labels dans AnalyticsController
**Réalisé :** Champ `label` ajouté dans `topSectors` via `config('naf.divisions')`.

### [x] T-NAF05 — nafUtils.ts (miroir frontend) + patch SectorChart + SecteurBarChart
**Réalisé :** `resources/js/utils/nafUtils.ts` (88 divisions, familles, couleurs, fonctions utilitaires). `SectorChart` utilise le `label` backend + fallback `nafShortLabel`. `SecteurBarChart` importe depuis `nafUtils` au lieu d'avoir ses couleurs hardcodées.

### [ ] T-NAF06 — Label NAF dans la fiche entreprise (CompanyInfoCard)
**Fichier :** `resources/js/components/entreprise-details/CompanyInfoCard.tsx`
**Problème :** `ape_label` absent si enrichissement non lancé → affiche le code brut "47.11Z".
**Prompt :**
```
Dans CompanyInfoCard.tsx, importe nafLabel depuis @/utils/nafUtils.
Pour l'affichage du secteur, utilise : nafLabel(company.naf_code, company.ape_label)
au lieu d'afficher company.ape_label ou company.naf_code directement.
```

### [ ] T-NAF07 — Label NAF dans CompanyTable (liste Entreprises)
**Fichier :** `resources/js/components/entreprises/CompanyTable.tsx`
**Problème :** Colonne "Secteur" affiche `naf_code` ou `ape_label` tronqué sans fallback.
**Prompt :**
```
Dans CompanyTable.tsx, importe nafLabel depuis @/utils/nafUtils.
Remplace l'affichage du secteur par : nafLabel(company.naf_code, company.ape_label)
```

### [ ] T-NAF08 — getDistinctSectors() utilise ape_label d'une entreprise au hasard
**Fichier :** `app/Repository/CompanyRepository.php` méthode `getDistinctSectors()`
**Problème :** Le label varie selon l'entreprise sélectionnée par GROUP BY (non déterministe).
**Prompt :**
```
Dans CompanyRepository::getDistinctSectors(), remplace le label par config('naf.divisions')[$div]
pour un label stable issu du référentiel NAF plutôt que de l'ape_label d'une entreprise aléatoire.
```

### [ ] T-NAF09 — Supprimer config/naf_familles.php
**Action :** Vérifier qu'aucun appel `config('naf_familles.*')` ne subsiste, puis supprimer le fichier.
```bash
grep -r "naf_familles" app/ resources/ config/ --include="*.php" --include="*.ts" --include="*.tsx"
```

### [ ] T-NAF10 — Tests unitaires NafService
**Fichier à créer :** `tests/Unit/Services/NafServiceTest.php`
**Couvrir :** `normalize`, `divisionCode`, `famille`, `scoreValue`, `buildFamilleSQL` (comparaison avec l'ancien CASE WHEN).

---

## RÉSUMÉ

| Ticket | Catégorie | Sévérité | Statut |
|--------|-----------|----------|--------|
| T-C01 | Sécurité — CSV Injection | Critique | [x] |
| T-H01 | Performance — N+1 AnalyticsController | Haute | [x] |
| T-H02 | Performance — N+1 MesDonneesController | Haute | [x] |
| T-H03 | Sécurité — Rate limiting enrichment | Haute | [x] |
| T-H04 | Code — CSRF hook non utilisé | Haute | [x] |
| T-H05 | Bug — Cookie 365j au lieu de 90j | Haute | [x] |
| T-M01 | Bug — Search non trimmé | Moyenne | [x] |
| T-M02 | Sécurité — Filtres array non bornés | Moyenne | [x] |
| T-M03 | Robustesse — catch Exception → Throwable | Moyenne | [x] |
| T-M04 | TypeScript — Types any | Moyenne | [x] |
| T-M05 | Performance — Stats sans cache | Moyenne | [x] |
| T-M06 | API — Réponses erreur incohérentes | Moyenne | [x] |
| T-M07 | Dette — TODO court_name/case_number | Moyenne | [x] |
| T-F01 | Bug — Soft-delete bodacc_scan | Faible | [x] |
| T-F02 | Nettoyage — Kernel.php | Faible | [x] |
| T-F03 | Maintenance — Purge enrichment_logs | Faible | [x] |
| T-F04 | Performance — Index enrichment_logs | Faible | [x] |
| T-NAF01 | NAF — config/naf.php + NafService | Refactor | [x] |
| T-NAF02 | NAF — SectorCriterion + OpportunityScorer | Refactor | [x] |
| T-NAF03 | NAF — AnalyseSectorielleController | Refactor | [x] |
| T-NAF04 | NAF — Labels topSectors AnalyticsController | Refactor | [x] |
| T-NAF05 | NAF — nafUtils.ts + SectorChart + SecteurBarChart | Refactor | [x] |
| T-NAF06 | NAF — Label dans CompanyInfoCard | Faible | [x] |
| T-NAF07 | NAF — Label dans CompanyTable | Faible | [x] |
| T-NAF08 | NAF — getDistinctSectors() label stable | Faible | [x] |
| T-NAF09 | NAF — Supprimer naf_familles.php | Faible | [x] |
| T-NAF10 | NAF — Tests unitaires NafService | Faible | [x] |
