# CLAUDE.md — `app/Console/Commands/` : Commandes Artisan

> 22 commandes réparties en 6 catégories. Point d'entrée des pipelines de données.
> La liste complète avec exemples d'usage est dans le `CLAUDE.md` racine (section 6).

## Catalogue par catégorie

| Catégorie | Commandes |
|-----------|-----------|
| **BODACC** | `bodacc:scan` `bodacc:scan-year` `bodacc:backfill` `bodacc:fix-naf` `bodacc:enrich-sirene` `bodacc:enrich-inpi` |
| **Enrichissement** | `enrich:annuaire` `enrich:legifrance` `enrich:boamp` `enrich:geocode` `enrich:infogreffe` `opportunities:enrich` |
| **Companies** | `companies:enrich-inpi` `companies:purge` |
| **Scoring / Valuation** | `scoring:calculate` `valuation:calculate` `scores:recalculate-with-financials` `analyze:financial-patterns` |
| **Module Cessions** | `cessions:classify` `bodacc:backfill-fields` `decp:import` `cessions:warm-analyse` `cessions:warm-marche` |
| **Admin / Perf** | `admin:warm-status` `dashboard:warm` `analytics:warm` `carte:warm` |
| **Module Vendeur** | `vendeur:calculate-scores` `vendeur:rebuild-potentiels` `vendeur:warm-acquereurs` `bodacc:sync-vendeurs` `listings:scrape` `listings:resolve-sirens` `listings:cleanup` `listings:geocode` `ma:watch-rss` `ma:reprocess-enrichment` |
| **INPI Open Data** | `inpi:import-comptes` `inpi:import-formalites` |
| **DataInfogreffe** | `datainfogreffe:import-chiffres-cles` |
| **Logs** | `logs:purge` |
| **Monitoring** | `monitor:cron-digest` |

---

## Pattern standard d'une commande batch

```php
public function handle(MonService $service): int
{
    set_time_limit(0);               // obligatoire pour les batchs longs
    ini_set('memory_limit', '512M'); // obligatoire pour les batchs longs

    $bar = $this->output->createProgressBar($total);
    foreach ($companies->chunk(200) as $chunk) {
        DB::reconnect(); // évite les timeouts MySQL après 28 800s
        foreach ($chunk as $company) {
            try {
                $service->process($company);
                $bar->advance();
            } catch (\Exception $e) {
                $this->warn("Erreur {$company->siren}: {$e->getMessage()}");
            }
        }
    }
    $bar->finish();
    return Command::SUCCESS; // ou Command::FAILURE
}
```

---

## Options communes à respecter

| Option | Usage |
|--------|-------|
| `--dry-run` | Affiche ce qui serait fait sans modifier la BDD |
| `--limit=N` | Limite le nombre d'éléments traités (utile en test) |
| `--force` | Re-traite les éléments déjà traités |
| `--days=N` | Fenêtre temporelle (scan BODACC) |

---

## Comportements spéciaux

**`bodacc:scan`** — enregistre un `ScanHistory` au début et le met à jour à la fin. Ne pas supprimer cet enregistrement.

**`opportunities:enrich`** (Pappers — payant) — système de reprise via `storage/app/enrich_progress.txt`. Utiliser `--resume` si le batch a été interrompu pour ne pas repayer des appels déjà faits.

**`companies:purge`** — purge définitive des soft-deleted. Toujours tester avec `--dry-run` avant. Planifié mensuellement (1er du mois à 2h).

**`bodacc:enrich-inpi`** — circuit-breaker intégré : après `CIRCUIT_BREAKER = 15` erreurs consécutives, la commande stoppe (`$this->warn(...)` + `return Command::FAILURE`). Pensé pour éviter de bruler le quota INPI (10k appels/jour) sur un problème d'API persistant. Le compteur se reset à 0 à chaque succès.

Deux options anti-blocage IP ajoutées (avr 2026) — l'INPI bloque temporairement (~10 min) les IPs datacenter après ~230 requêtes consécutives :
- `--session-size=200` : nombre de SIRENs par session avant une pause (défaut 200, seuil sûr sous les ~230)
- `--session-pause=600` : durée de pause en secondes entre chaque session (défaut 600s = 10 min)

Le cron de nuit tourne avec `--session-size=200 --session-pause=600` → 25 sessions × (60s traitement + 600s pause) ≈ **4h35** pour 5 000 SIRENs (05h00→09h35).

⚠️ **Quota INPI = 10 000 appels/jour**. Chaque SIREN = 2 appels (`/api/companies/{siren}` + `/attachments`). Max **5 000 SIRENs/jour**. Ne jamais passer `--limit` > 5000 sans second compte INPI.

**`datainfogreffe:import-chiffres-cles`** — importe les Chiffres Clés DataInfogreffe (CSV) dans `financial_data`. Source : fichiers CSV téléchargés sur opendata.datainfogreffe.fr (Chiffres Clés 2020–2024), placés dans `storage/app/datainfogreffe/`. Lit 3 millesimes par ligne (CA 1/2/3, Résultat 1/2/3, Effectif 1/2/3). Ignore les valeurs "Confidentiel". Normalise le code NAF DataInfogreffe ("6420Z" → "64.20Z" format SIRENE). SIREN HashMap en mémoire pour lookup O(1). Batch flush 500 (financial_data) + 1000 (companies). Options : `--dir=` (défaut `storage/app/datainfogreffe`), `--dry-run`, `--limit=N`, `--force`, `--update-companies` (met aussi à jour `naf_code` et `effectifs` dans `companies`). Après import : supprimer les fichiers CSV du serveur. Différent de `inpi:import-comptes` (JSON INPI) — les deux commandes coexistent, sources complémentaires.

⚠️ **Contrainte unique `financial_data` — comportement réel** : la clé unique est sur `(company_id, fiscal_year_end)`, **pas** sur `(company_id, fiscal_year, source)`. Conséquence : si un enregistrement INPI existe déjà pour le même `fiscal_year_end`, le `ON DUPLICATE KEY UPDATE` de DataInfogreffe met à jour `revenue`, `profit`, `employees` — mais `source` reste `'inpi'` et `total_assets`/`equity` (non fournis par DataInfogreffe) sont préservés. En pratique : 8 131 nouveaux records créés + ~41 000 records INPI mis à jour lors du re-import avr 2026. Les records Pappers ne sont pas écrasés car la contrainte PHP-level vérifie la source existante avant upsert.

**`inpi:import-comptes`** — importe les données comptables INPI open-data (stock RNE, fichiers JSON téléchargés) dans la table `financial_data`. Lit les fichiers `storage/app/inpi_comptes/stock_*.json`. Codes liasse fiscale utilisés : CA=`EE`, Résultat=`HN`, Total actif=`DL`, Capitaux=`DI`. Système de reprise via `storage/app/inpi_import_progress.txt` + `--resume`. Options : `--dir` (dossier source), `--limit=N`, `--force`, `--dry-run`, `--resume`. Ne consomme pas le quota API INPI (source = fichiers locaux).

⚠️ **Pièges connus `inpi:import-comptes`** :
- **Fichiers JSON tronqués** : les fichiers téléchargés via Windows/SFTP se terminent parfois par une virgule `,` au lieu du crochet fermant `]` (téléchargement partiel). Symptôme : `json_decode()` retourne `null` + `JSON_ERROR_SYNTAX` à partir du fichier n°50 environ. Fix appliqué dans `processFile()` : détecte `str_ends_with($trimmed, ',')` et remplace la virgule finale par `]` avant de décoder. Si ce piège se reproduit, vérifier d'abord `json_decode(file_get_contents($path))` + `json_last_error_msg()` sur le fichier incriminé.
- **Nouveau scope au redémarrage** : la commande charge la liste des SIRENs `companies` une seule fois au démarrage. Si des entreprises ont été ajoutées à `companies` après un premier import (ex : backfill BODACC 2022/2023), relancer `inpi:import-comptes --resume` ne couvrira **pas** les nouveaux SIRENs — il faudra supprimer le fichier de progress et relancer sans `--resume`.
- **Contrainte unique `financial_data`** : la clé unique est sur `(company_id, fiscal_year_end)`, **pas** sur `(company_id, fiscal_year, source)`. Un import DataInfogreffe ultérieur peut donc mettre à jour les colonnes `revenue`/`profit`/`employees` d'un enregistrement INPI existant (même `fiscal_year_end`). La colonne `source` reste `'inpi'` et `total_assets`/`equity` sont préservés par le `ON DUPLICATE KEY UPDATE` de DataInfogreffe (qui ne touche pas ces colonnes).

**`inpi:import-formalites`** — importe les données dirigeants/capital depuis le stock RNE formalités INPI (ZIP ~15 Go compressé, ~117 Go décompressé). Source : FTP INPI → `storage/app/inpi_formalites/stock_RNE_formalites_*.zip`. Cibles : `bodacc_scan` (nom_dirigeant, fonction_dirigeant, date_naissance_dirigeant, capital_social, forme_juridique_inpi, nb_etablissements, nb_representants), `companies` (capital, forme_juridique_inpi, nb_etablissements, nb_representants), `company_officers` (upsert dirigeant principal avec birth_date). **Ne jamais extraire le ZIP entier sur disque** (117 Go). Technique : `readFileFromZip()` utilise `proc_open` + `timeout unzip -p` avec stdin explicitement fermé (`/dev/null`) — `ZipArchive::getFromIndex()` bloque indéfiniment sur certaines entrées ZIP (bug libzip). Auto-resume sans flag : le fichier `storage/app/inpi_formalites_progress.txt` enregistre l'index du dernier fichier ZIP traité — supprimez-le pour repartir de zéro. Options : `--zip=` (chemin ZIP explicite), `--sample=N` (inspecter N entrées brutes), `--limit=N`, `--force`, `--dry-run`, `--only-bodacc`, `--only-companies`. Mémoire requise : 2G minimum (`ini_set('memory_limit', '2G')`). Différent de `inpi:import-comptes` (comptes annuels → `financial_data`) — les deux coexistent, sources complémentaires.

⚠️ **Pièges connus `inpi:import-formalites`** :
- **Collation MySQL** : la table temporaire `_inpi_tmp` (ENGINE=MEMORY) doit être créée avec `COLLATE utf8mb4_unicode_ci` explicite sur toutes les colonnes VARCHAR + `DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci` — sinon erreur 1267 "Illegal mix of collations" sur le `JOIN` avec `bodacc_scan` (qui est en `utf8mb4_unicode_ci`).
- **`birth_date` format** : l'INPI fournit `YYYY-MM` (sans jour), MySQL `DATE` attend `YYYY-MM-DD`. Normaliser dans `flushOfficers()` : `1969-08` → `1969-08-01`, valeurs `?`/vide/invalides → `NULL`.
- **Binary logs MySQL** : un import massif (1M+ lignes) génère 20-25 Go de binlogs si `--skip-log-bin` n'est pas configuré. Ajouter `--skip-log-bin` à la commande MySQL dans `docker-compose.prod.yml`. Purger les binlogs existants : `PURGE BINARY LOGS BEFORE NOW()` (nécessite SUPER/BINLOG_ADMIN), ou supprimer les fichiers `binlog.*` directement dans le volume sauf le dernier actif.
- **stdin unzip** : `docker exec -it` connecte le terminal à stdin du processus PHP, que `unzip` hérite et attend — toujours fermer stdin avec `0 => ['file', '/dev/null', 'r']` dans `proc_open`.

**`bodacc:sync-vendeurs`** — crée les `companies` manquantes pour les vendeurs potentiels (bodacc_scan type=modification → companies). Utilise les données SIRENE déjà présentes dans `bodacc_scan` (enriched_at) — **aucun appel API**. INSERT IGNORE en lots de 10k. Options : `--months=24` (fenêtre temporelle), `--batch=10000`, `--dry-run`. Après exécution, lancer `enrich:annuaire` pour combler les noms manquants. ⚠️ Pagination sans OFFSET — le filtre `c.siren IS NULL` sert de pagination naturelle : ne jamais ajouter OFFSET dans la requête principale (les SIRENs insérés disparaissent du résultat au tour suivant, OFFSET ferait sauter des lots).

**Auto-scoring après sync (2026-05-26) :** à la fin de `handle()`, tous les SIRENs nouvellement créés sont collectés dans `$newSirens`, puis `recalculateVendeurScores(array_slice($newSirens, 0, 500), $vendeurScorer)` est appelé — max 500 recalculs/run pour éviter un timeout sur un gros backfill. Les SIRENs au-delà de 500 seront couverts par le cron `vendeur:calculate-scores` (00h30). Implémentation : `handle(VendeurScorer $vendeurScorer): int` (méthode injection Laravel). `recalculateVendeurScores()` privée : même pattern que `ResolveListingSirensCommand` — requête `bodacc_scan LEFT JOIN companies`, filtre `scan_year IN [Y, Y-1, Y-2]` + 24 mois, `VendeurScorer::score()`, `updateOrInsert` sur `vendeur_scores`.

**`vendeur:calculate-scores`** — calcule les scores de probabilité de cession (`VendeurScorer`) pour tous les vendeurs potentiels (SIREN avec `type_annonce='modification'` sur 24 mois, excluant les cédants). Persiste dans `vendeur_scores`. Options : `--limit=N`, `--force` (recalcule même si le score existe). Invalide les caches `vendeur.stats.v3` + `vendeur.analyse.v1` à la fin. Cron : quotidien à 00h30.

**`vendeur:rebuild-potentiels`** (OPT-V1/V2, OPTIMISATION.md §10/§11) — reconstruit la table de stats précalculées `vendeur_potentiels` (1 ligne/SIREN, 169 374 = population `modification` 24 mois hors cédants, tous scorés) qui alimente les pages **Vendeurs** et **Analyse**. Une seule requête `INSERT … SELECT` **server-side** (aucune mémoire PHP, ~39 s) construite dans une table jumelle `vendeur_potentiels_new` puis **swap atomique** (`RENAME TABLE` → `_old` droppée) : aucune fenêtre de table vide. `set_time_limit(0)`, `SET group_concat_max_len/sort_buffer_size`. Figé au rebuild : famille NafService, `code_postal`/`departement_carte` (DOM-TOM), `age_dirigeant` (entier dérivé), `types_signaux` + flags `signal_direction/capital/siege/en_dissolution`, `has_active_listing`/`has_official_listing`, scores + valorisation. En fin de `handle()`, réchauffe les caches des vues par défaut : **Dashboard** (`vendeur.stats.v5` + `vendeur.top_10.v3` — OPT-V3) + Vendeurs/Analyse (familles, départements, analyse, carte, signaux mensuels 6/12/24). Options : `--dry-run` (compte sans remplacer). **Cron quotidien à 00h45**, chaîné **après** `vendeur:calculate-scores` (00h30) pour figer les scores frais. MySQL-only (JSON/GROUP_CONCAT).
- ⚠️ **Date stricte requise** : le calcul `age_dirigeant` n'accepte que `date_naissance_dirigeant` au format `YYYY-MM` avec année 1900–2029 et mois 01–12 (REGEXP), sinon NULL — évite l'erreur MySQL strict mode 1411 (`STR_TO_DATE` sur `0000-00`) qui ferait échouer l'`INSERT … SELECT`.

⚠️ **Pièges connus `vendeur:calculate-scores`** :
- **`count()` sur GROUP BY retourne toujours 1** dans Laravel : la requête principale utilise `GROUP BY m.siren`. Un `(clone $query)->count()` ou `->count(DB::raw('DISTINCT m.siren'))` sur ce builder retourne le nombre de groupes (= 1). Fix : construire un `$countQuery` séparé **sans GROUP BY**, avec les mêmes filtres WHERE, puis `->distinct()->count('m.siren')`.
- **`types_signaux` obligatoire dans le SELECT** : le critère `TypeSignauxCriterion` (20pts) lit `$data['types_signaux']`. Si ce champ est absent du SELECT, il retourne toujours `''` → toujours 0pts, tous les scores sont sous-estimés de ~20pts. Le SELECT doit inclure un `GROUP_CONCAT(DISTINCT CASE WHEN … END ORDER BY … SEPARATOR ',') AS types_signaux` basé sur `JSON_EXTRACT(bodacc_raw, '$.fields.modificationsgenerales')`. Toujours activer `SET SESSION group_concat_max_len = 65536` avant la requête (guard `DB::getDriverName() === 'mysql'`).
- **`sous_type` inutilisable pour classifier les signaux** : les valeurs de `bodacc_scan.sous_type` sont uniquement `"annonce"` / `"rectificatif"` / `"annulation"` — elles ne distinguent pas `direction`/`capital`/`siege`/`activite`. Toujours lire `bodacc_raw.fields.modificationsgenerales` (JSON) pour la classification.

**`listings:scrape`** — scrape trois sources d'annonces de cession vers la table `listings`. Options : `--source=jal|greffe|transentreprise|all` (défaut `all`), `--dry-run`. Cron quotidien à **07h00**.
- **JAL** (`JalScraperService`) : scrape annonces-legales.fr (~70 JAL agrégés). Pour chaque **nouvelle** annonce, fetch la page détail et extrait le SIREN par regex (`"sous le numéro \d{9}"`). Taux résolution **~81%** (68% direct confiance 100%, 13% via Annuaire Entreprises confiance 70%). Données publiques (obligation légale JAL).
- **Greffe** (`GreffeScraperService`) : scrape lelegaliste.fr (JAL habilité, actes de cession de fonds de commerce). SIREN du **cédant** extrait directement depuis le texte de l'acte. Taux résolution **~97%** (145/149 — mai 2026). ⚠️ Fix obligatoire : lelegaliste.fr utilise des espaces insécables `\xc2\xa0` — `str_replace("\xc2\xa0", ' ', $text)` avant toute regex, sinon 0% résolution. Données publiques (art. L141-12 Code de commerce).
- **Transentreprise** (`RssWatcherService`) : flux RSS CCI/CMA. Titre = secteur + région → **0% SIREN résolu** (limitation structurelle du flux). ⚠️ CGU : usage personnel uniquement.
- La persistence est déléguée à `ListingRepository` (partagée entre les trois sources).
- ⚠️ **Code de sortie (anti faux-positif monitoring)** : la commande renvoie `Command::FAILURE` **uniquement** en cas de panne réelle — aucun travail produit (`inserted + updated == 0`) **ET** `errors > 0` (toutes les sources vraisemblablement injoignables/bloquées). Les **erreurs d'items isolés** (un 404 / timeout sur une page détail) sur un run par ailleurs productif → `Command::SUCCESS` (warning loggé seulement). Évite que le cron passe en rouge sur du bruit et désensibilise au signal (`monitor:cron-digest`).

**`listings:resolve-sirens`** — résolution différée des listings sans SIREN via Annuaire Entreprises. Options : `--source=jal|greffe|transentreprise|all`, `--limit=200`, `--dry-run`. Rate limit : 300ms entre appels. Cron quotidien à **08h00** (après le scrape de 07h00). Pour JAL et Greffe : utilise `titre` (nom réel du cédant) ; pour Transentreprise : utilise `secteur_raw` (moins fiable).

**Auto-recalcul des scores vendeur (2026-05-26) :** à la fin de `handle()`, pour chaque SIREN nouvellement résolu, `VendeurScorer::score()` est appelé et le résultat persisté via `updateOrInsert` sur `vendeur_scores` — max 200 recalculs/run. Cela évite le délai ~18h entre résolution SIREN et application du `ListingDetectedCriterion` (+20pts). Implémentation : `handle(ListingRepository $repository, VendeurScorer $vendeurScorer)` (méthode injection Laravel), SIREN rechargé depuis `DB::table('listings')` après `tryResolveSiren()` (le DTO `ScrapedListingDto` n'a pas de champ `siren`).

**`listings:cleanup`** — vérification HTTP HEAD sur toutes les URLs actives ; marque `is_active=false` si 404. Options : `--source=jal|greffe|transentreprise|all`, `--limit=500`, `--dry-run`. Rate limit : 500ms entre vérifications. Cron hebdomadaire **dimanche à 09h00**.

**`ma:reprocess-enrichment`** — commande **one-shot** pour rétro-alimenter les 3 champs Phase B (`secteur`, `is_pme`, `pays_acheteur`) sur les articles `ma_news` traités par Claude avant Phase B (`claude_processed=1`, `is_relevant=1`, `secteur IS NULL`). Options : `--limit=100`, `--dry-run`. Injection : `handle(MaNewsRepository $repository, MaNewsExtractor $extractor)`. Coût estimé : ~0.07€ pour 68 articles. Résultat exécuté mai 2026 : 68 articles → 66 avec secteur (97%), 0 erreur. Pas de cron — ne ré-exécuter que si de nouveaux articles pertinents sans secteur apparaissent (ex : après import massif rétroactif).

**`ma:watch-rss`** — veille presse M&A : fetch 5 flux RSS → persist `ma_news` → extraction entités via Claude Haiku 4.5 (Phase B : secteur/is_pme/pays_acheteur) → résolution SIREN. Cron quotidien à **06h30**. Nécessite `ANTHROPIC_API_KEY`.
- **Sources** : `latribune` (La Tribune), `google_news_ma` (Google News M&A — 42% pertinents), `google_news_opa` (Google News OPA/Bourse — 74% pertinents), `google_news_pme` (PME/ETI régionales), `maddyness` (startups françaises — WordPress RSS 2.0)
- **Options** : `--source=latribune|google_news_ma|google_news_opa|google_news_pme|maddyness|all` (défaut `all`), `--dry-run` (log sans BDD), `--skip-claude` (persist sans appeler Claude), `--limit=N` (max articles par source)
- **Claude** : batch de 10 articles, 500ms entre batches, strip markdown avant `json_decode` (Claude entoure parfois de ` ```json...``` `), résultats neutres si erreur API (sans désynchroniser les index)
- **Résolution SIREN** : si `is_relevant=true` et `cible` non null → `SirenResolverService::resolve()` — persiste si confiance ≥ 70
- ⚠️ **Google News RSS** : `<link>` = URL de redirection Google (stable pour `external_id = md5($link)`). `<description>` HTML à strip_tags. `<source>` tag = nom de la publication (fallback `resume`)

**`decp:import`** — importe les marchés publics DECP (Données Essentielles de la Commande Publique) dans la table `public_contracts`. Source : fichiers CSV DECP téléchargés et placés dans `storage/app/decp/`. Clé d'unicité : `uid` (identifiant marché). Jointure avec `companies` via `siren`. Données stockées : uid, montant, duree_mois, date_notification, date_fin_estimee, objet, acheteur_siret, modification_id. Après import : les marchés sont accessibles via `PublicContractsCard.tsx` sur la fiche entreprise.

**`admin:warm-status`** (OPT-A1, OPTIMISATION.md §15) — réchauffe le cache des stats `/admin` hors requête HTTP. `Cache::forget(CacheKeys::ADMIN_STATUS_AGGREGATES)` + `AdminStatusService::getStatus()` (repeuple le cache via le `Cache::remember` interne). ~8,8 s en CLI. **Cron toutes les 4 min** (`everyFourMinutes()`) — le TTL des agrégats est porté à 600 s (`AdminStatusService::AGGREGATES_TTL`, ≥ 2× l'intervalle) pour que le cold path (~9,5 s d'agrégation) ne s'exécute jamais dans une requête utilisateur. Aucune option. Ne change aucune valeur affichée (fingerprint identique) — déplace seulement le moment du calcul.

**`dashboard:warm`** (OPT-R1, OPTIMISATION.md §16) — réchauffe le cache du Dashboard (`/tableau-de-bord`) hors requête HTTP. `Cache::forget` des 2 clés (`DASHBOARD_STATS` + `DASHBOARD_TOP_OPPORTUNITIES`) + `CompanyRepository::getDashboardStats()` / `getDashboardTopOpportunities()` (repeuplent via le `Cache::remember` interne). ~0,9 s en CLI. **Cron toutes les 30 min** (`everyThirtyMinutes()`) — le TTL des caches est porté à 90 min (`CacheKeys::DASHBOARD_TTL`, ≥ 3× l'intervalle) pour que le cold path (~1,4 s d'agrégation companies 230k + scores) ne s'exécute jamais dans une requête utilisateur. Aucune option. Ne change aucune valeur affichée (fingerprint identique). Cold ~1,4 s → ~26 ms warm.

**`analytics:warm`** (OPT-R2, OPTIMISATION.md §17) — réchauffe le cache de la page Analytics (`/analytics`) hors requête HTTP. `Cache::forget` des 5 clés (`ANALYTICS_INDEX`, `ANALYTICS_TOP_OPPORTUNITIES`, `analytics.top_naf_codes.v1`, `analytics.timeline.v1.{6,12,24}`) + `AnalyticsRepository::getAnalyticsIndexData()` / `getTopOpportunitiesData()` / `getTimelineData(6|12|24)` (repeuplent via `Cache::remember` interne). ~1,8 s en CLI. **Cron toutes les 30 min** (`everyThirtyMinutes()`) — TTL caches porté à 90 min (`CacheKeys::ANALYTICS_TTL`, ≥ 3× l'intervalle). S'appuie sur l'index `bodacc_announcements.date` (migration `2026_06_01_000004`) qui rend `getTimelineData` index-only (780 ms → 47 ms). Aucune option. Ne change aucune valeur affichée (fingerprint identique). Cold ~2,3 s → ~3–17 ms warm.

**`carte:warm`** (OPT-Carte, OPTIMISATION.md §21) — réchauffe le cache de la carte d'accueil (`/`, page Inertia `Carte`) hors requête HTTP. `Cache::forget` des 2 clés lourdes (`CARTE_OPPORTUNITES` + `CARTE_VENDEURS`) + `AnalyticsRepository::getCarteOpportunites()` / `VendeurRepository::getVendeursByDeptFamille()` (repeuplent via `Cache::remember` interne — agrégations `dept × famille`). ~0,5 s en CLI. **Cron toutes les 30 min** (`everyThirtyMinutes()`) — TTL caches porté à 90 min (`CacheKeys::CARTE_TTL`, ≥ 3× l'intervalle). La 3e couche **annonces** (~9 ms) n'est pas réchauffée (négligeable). Aucune option. Ne change aucune valeur affichée (fingerprint identique). Cold ~500 ms → ~16 ms warm.

**`vendeur:warm-acquereurs`** (OPT-V4, OPTIMISATION.md §19) — réchauffe le cache du jeu de base de la page Acquereurs (Module Vendeur) hors requête HTTP. `VendeurRepository::warmAcquereurs()` = `Cache::forget` + recalcul des **vues par défaut** (`famille=''`) pour 2024 + 2025. ~18,7 s en CLI (9,2 s + 9,3 s). **Cron toutes les 30 min** (`everyThirtyMinutes()`) — le cache a été migré du driver `file` → `database` (blob 9,57 Mo < MEDIUMTEXT 16 Mo) ; le store partagé scheduler↔web élimine le piège permissions `root`/`www-data` (dette §9 Infra). TTL porté à 90 min (`VendeurRepository::ACQUEREURS_TTL`, ≥ 3× l'intervalle) → le cold path (~12 s/an : scan JSON `bodacc_raw` de ~44k annonces `cession_fonds` + `json_decode` PHP, non-indexable) ne s'exécute jamais dans une requête utilisateur. Aucune option. Ne change aucune valeur affichée (fingerprint identique). Limite : seules les vues `famille=''` sont réchauffées (vues filtrées par famille gardent leur cold, cf. OPT-C1/V2). Cold ~12 s/an → ~150–220 ms warm.

**`cessions:warm-analyse`** (OPT-C1, OPTIMISATION.md §14) — réchauffe les 6 panels de la page Analyse Sectorielle (`year=0` + `2022..2025`) hors requête HTTP. Cron quotidien à 11h45.

**`cessions:warm-marche`** (OPT-C2, OPTIMISATION.md §20) — réchauffe les caches des pages **Synthèse Marché** + **Comparaison** hors requête HTTP. `Cache::forget` + recalcul de `CessionsRepository::getSyntheseData()` (`year=0` + `2022..2025` : stats + carte + acquéreurs) + `getComparaisonAllYearsData()`/`getComparaisonPairData()` (vue globale + paire des 2 années récentes). ~71 s en CLI. **Cron quotidien à 11h50** (après `cessions:warm-analyse` 11:45, `bodacc:scan` 11:00, `valuation` 01:00) — TTL caches porté à 26 h (`CessionsRepository::MARCHE_CACHE_TTL`). Le calcul + `Cache::remember` ont été déplacés des contrôleurs `SyntheseController`/`ComparaisonController` vers le repo (PATTERNS.md §1/§2). `getCarte` (non caché, ~12 s/req pour year=0) enveloppé dans `getSyntheseCarte` ; Comparaison était entièrement non cachée (~13 s/req). Aucune option. Ne change aucune valeur affichée (fingerprint byte-identique). Synthèse cold ~26 s → ~4–80 ms warm ; Comparaison ~13 s/req → ~2 ms warm.

**`enrich:legifrance`** et **`enrich:boamp`** — aucun appel API externe. Source = `bodacc_announcements` en base. Rapides et sans coût.

**`valuation:calculate`** — contient un `$this->confirm('Continuer ?', true)` qui retourne `false` en mode non-interactif (`--no-interaction`), annulant silencieusement la commande. Contourné avec :
```php
if ($this->input->isInteractive() && !$this->confirm('Continuer ?', true)) {
    // annulation
}
```
⚠️ **Ne jamais utiliser `$this->confirm()` dans une commande appelée par un cron** sans cette garde. En mode non-interactif, `confirm()` ignore le défaut et retourne toujours `false`. Ne pas utiliser `$this->option('no-interaction')` — ce flag natif Laravel n'est pas accessible via `option()`, utiliser `$this->input->isInteractive()` à la place.

**`valuation:calculate` — `--limit` incompatible avec `chunk()`** — `->limit(N)` sur un Builder Eloquent est incompatible avec `->chunk()` : le LIMIT s'applique sur la première fenêtre et interrompt le chunking après `N` lignes (comportement indéfini). Fix : stocker `$limit` séparément et l'appliquer comme condition d'arrêt à l'intérieur de la closure :
```php
// ❌ Ne pas faire — ->limit() casse chunk()
$query->limit($limit)->chunk(200, fn ($companies) => ...);

// ✅ Pattern correct — early-exit dans la closure
$limit = $this->option('limit') ? (int) $this->option('limit') : null;
$totalCompanies = (clone $query)->count();
if ($limit !== null) {
    $totalCompanies = min($totalCompanies, $limit);
}

$query->chunk(200, function ($companies) use (&$stats, $limit) {
    foreach ($companies as $company) {
        if ($limit !== null && ($stats['valued'] + $stats['skipped'] + $stats['errors']) >= $limit) {
            return false; // arrête le chunking
        }
        // ... traitement
    }
});
```
Appliquer ce pattern à **toute commande batch** qui expose `--limit` et utilise `chunk()`.

**`monitor:cron-digest`** (Monitoring) — récap quotidien de l'état des crons, envoyé via **ntfy** (notification push gratuite). Cron à **20h**. Ne dépend PAS des logs (en prod ils partent en stderr) : il lit la table `cron_runs`, alimentée automatiquement par le listener `App\Listeners\RecordCronRun` (écoute `ScheduledTaskFinished` / `ScheduledBackgroundTaskFinished` / `ScheduledTaskFailed` — enregistré dans `AppServiceProvider::boot()`).
- Agrège les 24h par commande : ✅ réussis, 🔴 échoués, ⚠️ **non exécutés** (comparaison avec le planning via `Cron\CronExpression::getPreviousRunDate()` pour ne flagger que les tâches réellement dues dans la fenêtre — gère quotidien/hebdo/mensuel).
- Envoi via `NtfyService` (topic `NTFY_TOPIC` ; **no-op** si vide). Option `--dry-run` pour afficher sans envoyer.
- ⚠️ Le listener ignore l'event `ScheduledTaskFinished` pour les tâches `runInBackground` (il se déclenche au *démarrage*) et attend `ScheduledBackgroundTaskFinished` (fin réelle) — évite de compter un faux succès. Statut déduit de `exitCode === 0`.

---

## Enregistrement des crons (`bootstrap/app.php`)

```bash
php artisan schedule:list   # vérifier les crons actifs
```
Dans **ce projet**, tous les crons sont définis dans **`bootstrap/app.php`** via `->withSchedule(function (Schedule $schedule) { $schedule->command(...)->everyThirtyMinutes()->timezone('Europe/Paris')->withoutOverlapping()->runInBackground()...; })` — **pas** dans `routes/console.php` ni dans `app/Console/Kernel.php` (qui n'existe pas en Laravel 12). Ajouter tout nouveau cron dans `bootstrap/app.php`, à la suite des crons existants.

---

## Ce que Claude NE doit PAS faire ici

- Mettre de la logique métier dans une commande — déléguer au Service
- Oublier `set_time_limit(0)` sur les commandes qui traitent plus de 500 éléments
- Lancer `opportunities:enrich` sans `--dry-run` d'abord (~0.10€/appel Pappers)
- Créer une commande sans l'option `--dry-run` si elle modifie des données en masse

> Dernière mise à jour : 2026-06-07 — `listings:geocode` ajouté (catégorie Module Vendeur). Géocode la commune des annonces (`listings`) via la BAN → `latitude`/`longitude` (`BanGeocoderService::geocodeCommune()`) pour les markers individuels de la carte d'accueil (zoom ≥ 8 ; coords précises de la commune sinon fallback préfecture côté front). 300 ms/appel, max 300/run, `--limit`/`--force`/`--dry-run`. **Cron quotidien 08h30** (après `listings:resolve-sirens` 08h00). Seules les annonces avec commune sont concernées (Transentreprise n'en a pas). ⚠️ Tape la BAN (data.gouv) — surveiller le ban IP (l'IP prod a déjà été bannie).
>
> 2026-06-06 — `listings:scrape` : code de sortie revu (anti faux-positif monitoring). `Command::FAILURE` **uniquement** si aucun travail produit (`inserted + updated == 0`) **et** `errors > 0` (sources injoignables) ; les erreurs d'items isolés sur un run productif → `Command::SUCCESS`. Documenté dans la section « Comportements spéciaux » de `listings:scrape`.
>
> 2026-06-02 — `carte:warm` ajouté (catégorie **Admin / Perf** — réchauffage des 2 caches lourds de la carte d'accueil `/` hors requête HTTP : `CARTE_OPPORTUNITES` ~357 ms + `CARTE_VENDEURS` ~133 ms, agrégations `dept × famille`). `Cache::forget` des 2 clés + recalcul (`AnalyticsRepository::getCarteOpportunites()` + `VendeurRepository::getVendeursByDeptFamille()`), ~0,5 s CLI. Cron `everyThirtyMinutes()`, TTL caches 90 min (`CacheKeys::CARTE_TTL`). Couche annonces (~9 ms) non réchauffée. Aucune option. Cold ~500 ms → ~16 ms warm. **Section « Enregistrement des crons » corrigée** : les crons de ce projet sont définis dans `bootstrap/app.php` (`->withSchedule(...)`), **pas** dans `routes/console.php` ni `app/Console/Kernel.php`. Voir OPTIMISATION.md §21.
>
> 2026-06-01 — `monitor:cron-digest` ajouté (catégorie **Monitoring**) : récap quotidien (ntfy) de l'état des crons, lit la table `cron_runs` (alimentée par le listener `RecordCronRun`), détecte réussis/échoués/non-exécutés via `CronExpression`. Cron à 20h. Piège `runInBackground` documenté.
>
> 2026-06-01 (v14 — OPT-C2) — `cessions:warm-marche` ajouté (catégorie Module Cessions — réchauffage caches pages **Synthèse Marché** + **Comparaison** hors requête HTTP, cron 11:50). Calcul + cache déplacés des contrôleurs vers `CessionsRepository` (`getSyntheseData`/`getComparaison*`). `getCarte` non caché (~12 s/req) enveloppé ; Comparaison entièrement non cachée (~13 s/req). TTL caches 26 h. Index couvrant `getCarte` testé → rejeté (0 gain). Synthèse cold ~26 s → ~4–80 ms warm ; Comparaison → ~2 ms warm. Voir OPTIMISATION.md §20.
>
> 2026-06-01 (v13 — OPT-V4) — `vendeur:warm-acquereurs` ajouté (catégorie Module Vendeur — réchauffage cache page Acquereurs hors requête HTTP, cron toutes les 30 min). Cache migré driver `file` → `database` (blob 9,57 Mo < MEDIUMTEXT 16 Mo), TTL 1800 s → 90 min (`VendeurRepository::ACQUEREURS_TTL`). Comportement spécial documenté (réchauffe les vues par défaut `famille=''` 2024+2025 ; cold path scan JSON `bodacc_raw` non-indexable). Cold ~12 s/an → ~150–220 ms warm. Voir OPTIMISATION.md §19.
>
> 2026-06-01 (v12 — OPT-V3) — `vendeur:rebuild-potentiels` : `warmCaches()` réchauffe désormais aussi les 2 caches du **Dashboard** Module Vendeur (`vendeur.stats.v5` + `vendeur.top_10.v3`) en plus des vues Vendeurs/Analyse. `getStats`/`getTopVendeurs` lisent la table `vendeur_potentiels` (cold ~37 s → ~25 ms warm). Pas de nouvelle commande/cron. Voir OPTIMISATION.md §18.
>
> 2026-06-01 (v11 — OPT-R2) — `analytics:warm` ajouté (catégorie Admin / Perf — réchauffage cache page `/analytics` hors requête HTTP, cron toutes les 30 min, TTL caches 1 h → 90 min `CacheKeys::ANALYTICS_TTL`). Comportement spécial documenté (réchauffe les 3 vues timeline 6/12/24 + bloc agrégé + top opps ; s'appuie sur l'index `bodacc_announcements.date`). Cold ~2,3 s → ~3–17 ms warm. Voir OPTIMISATION.md §17.
>
> 2026-06-01 (v10 — OPT-R1) — `dashboard:warm` ajouté (catégorie Admin / Perf — réchauffage cache Dashboard `/tableau-de-bord` hors requête HTTP, cron toutes les 30 min, TTL caches 1800 s → 90 min `CacheKeys::DASHBOARD_TTL`). Comportement spécial documenté. Cold ~1,4 s → ~26 ms warm. Voir OPTIMISATION.md §16.
>
> 2026-06-01 (v9 — OPT-A1) — `admin:warm-status` ajouté (catégorie Admin / Perf — réchauffage cache `/admin` hors requête HTTP, cron toutes les 4 min, TTL agrégats 300 s → 600 s). `cessions:warm-analyse` ajouté au catalogue (catégorie Module Cessions, était manquant). Comportement spécial documenté pour les deux. Cold `getStatus()` 9 504 ms → ~10–39 ms warm. Voir OPTIMISATION.md §15.
>
> 2026-06-01 (v8 — OPT-V1/V2) — `vendeur:rebuild-potentiels` ajouté (catégorie Module Vendeur, table précalculée `vendeur_potentiels` pour pages Vendeurs + Analyse, INSERT…SELECT + swap atomique + réchauffage caches, cron 00h45 chaîné après `vendeur:calculate-scores`). Piège date stricte `age_dirigeant` documenté. Voir OPTIMISATION.md §10/§11.
>
> 2026-05-26 (v7) — `bodacc:sync-vendeurs` : auto-scoring des nouveaux SIRENs créés — `VendeurScorer` injecté (méthode injection), `$newSirens` collectés en boucle, `recalculateVendeurScores(array_slice($newSirens, 0, 500))` en fin de `handle()`, méthode privée identique au pattern `ResolveListingSirensCommand`.
>
> 2026-05-26 (v6) — `ma:watch-rss` : description mise à jour 3→5 sources (+`google_news_pme` PME/ETI, +`maddyness` startups), option `--source` étendue.
>
> 2026-05-26 (v5) — `ma:reprocess-enrichment` ajouté (one-shot Phase C.1, ré-enrichissement rétroactif `secteur/is_pme/pays_acheteur` sur 68 articles pré-Phase B). Catalogue : 26e commande.
>
> 2026-05-26 (v4) — `ma:watch-rss` ajouté au catalogue (catégorie Module Vendeur, 25e commande). Documentation : sources Google News RSS (latribune/google_news_ma/google_news_opa), options --skip-claude/--dry-run/--limit, piège markdown JSON Claude, résolution SIREN conditionnelle (confiance ≥ 70).
>
> 2026-05-25 (v3) — `listings:scrape` étendu (`--source=greffe` ajouté — `GreffeScraperService`, lelegaliste.fr, 97% SIREN, fix `\xc2\xa0`). `listings:resolve-sirens` + `listings:cleanup` : option `greffe` ajoutée. Piège `\xc2\xa0` documenté.
>
> 2026-05-24 (v2) — `listings:scrape` étendu (`--source=jal|transentreprise|all`, `JalScraperService` + extraction SIREN directe ~81%). `listings:resolve-sirens` + `listings:cleanup` ajoutés (crons 08h00 + dim. 09h00). Catalogue : 22 → 24 commandes.
>
> 2026-05-21 (v2) — `vendeur:calculate-scores` ajouté (calcul probabilité de cession → `vendeur_scores`, cron 00h30). 3 pièges documentés : count() sur GROUP BY = 1 (→ countQuery séparé), `types_signaux` absent du SELECT = TypeSignauxCriterion 0pts, `sous_type` inutilisable pour classifier les signaux.
>
> 2026-05-21 — `decp:import` ajouté (import CSV marchés publics DECP → `public_contracts`).
>
> 2026-04-30 — `inpi:import-comptes` : 3 pièges documentés (JSON tronqué fin `,` → fix `str_ends_with`; scope SIRENs chargé au démarrage → relancer sans `--resume` après ajout companies; contrainte unique `(company_id, fiscal_year_end)` — DataInfogreffe met à jour revenue/profit sur records INPI existants). `datainfogreffe:import-chiffres-cles` : correction documentation contrainte unique (clé réelle = `(company_id, fiscal_year_end)`, pas `(company_id, fiscal_year, source)`).
>
> 2026-04-29 — `inpi:import-formalites` : technique de lecture ZIP remplacée par `proc_open` + `timeout unzip -p` + stdin `/dev/null` (abandon de `ZipArchive::getFromIndex()` qui bloque sur certaines entrées). 3 pièges documentés : collation `utf8mb4_unicode_ci` sur table temporaire MEMORY, `birth_date` INPI format `YYYY-MM` → normaliser en `YYYY-MM-01`, binary logs MySQL à désactiver avec `--skip-log-bin`.
