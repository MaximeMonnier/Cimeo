# CLAUDE.md — `app/Console/Commands/` : Commandes Artisan

> 49 commandes réparties en 14 catégories. Point d'entrée des pipelines de données.
> **Ce fichier est la référence complète** (options, pièges, procédures d'import). Le `CLAUDE.md`
> racine §7 ne garde que l'usage courant et le tableau des crons.

## Catalogue par catégorie

| Catégorie | Commandes |
|-----------|-----------|
| **BODACC** | `bodacc:scan` `bodacc:scan-year` `bodacc:backfill` `bodacc:fix-naf` `bodacc:reenrich-cession-naf` `bodacc:enrich-sirene` `bodacc:enrich-inpi` |
| **NAF** | `naf:recompute-familles` |
| **Enrichissement** | `enrich:annuaire` `enrich:legifrance` `enrich:boamp` `enrich:geocode` `enrich:infogreffe` `opportunities:enrich` |
| **Companies** | `companies:enrich-inpi` `companies:purge` `companies:backfill-effectifs` |
| **Scoring / Valuation** | `scoring:calculate` `scoring:recompute-levels` `valuation:calculate` `scores:recalculate-with-financials` `analyze:financial-patterns` |
| **Module Cessions** | `cessions:classify` `bodacc:backfill-fields` `decp:import` `cessions:warm-analyse` `cessions:warm-marche` |
| **Admin / Perf** | `admin:warm-status` `dashboard:warm` `analytics:warm` `carte:warm` |
| **Module Vendeur** | `vendeur:calculate-scores` `vendeur:rebuild-potentiels` `vendeur:warm-acquereurs` `bodacc:sync-vendeurs` `listings:scrape` `listings:resolve-sirens` `listings:cleanup` `listings:geocode` `ma:watch-rss` `ma:reprocess-enrichment` |
| **INPI Open Data** | `inpi:import-comptes` `inpi:import-formalites` |
| **DataInfogreffe** | `datainfogreffe:import-chiffres-cles` |
| **Carte d'accueil** | `saved-searches:expand-familles` |
| **SIRENE (Module Entreprises actives)** | `sirene:import-etablissements` `sirene:import-unites-legales` |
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

Deux options anti-blocage IP (avr 2026) — l'INPI bloque les IPs datacenter :
- `--session-size=200` : nombre de SIRENs par session avant une pause
- `--session-pause=600` : durée de pause **en secondes** entre chaque session

⚠️ **Le seuil de blocage a été re-mesuré le 19/08/2026 et il est bien plus bas qu'annoncé :
coupure nette après 45 SIREN (~90 requêtes, 2 appels par SIREN), pas 230.** Le réglage
`--session-size=200` n'atteint donc **jamais** sa pause : le run est banni avant. Symptôme
en base : 7 jours de suite `bodacc:enrich-inpi` en `failed` dans `cron_runs`, 0 succès.

Le bannissement se lit dans `storage/logs/laravel.log` sous la forme `cURL error 7 ... after
6 ms: Could not connect` — un refus TCP instantané, à ne pas confondre avec une panne de l'API
(elle répond parfaitement depuis la même machine hors fenêtre de blocage). Le message du
circuit-breaker disait « API INPI probablement hors ligne » : corrigé.

⏳ **Cadence à recaler** — tant que `--session-size` reste au-dessus du seuil, le cron de 05h00
ne produit rien. La durée du bannissement n'est pas mesurée : sans elle, impossible de
dimensionner la pause. À ~45 SIREN par fenêtre, l'objectif de 5 000/jour est hors d'atteinte
(quelques centaines au mieux) — c'est un arbitrage produit, pas un réglage.

⚠️ **Quota INPI = 10 000 appels/jour**. Chaque SIREN = 2 appels (`/api/companies/{siren}` + `/attachments`). Max **5 000 SIRENs/jour**. Ne jamais passer `--limit` > 5000 sans second compte INPI.

**`datainfogreffe:import-chiffres-cles`** — importe les Chiffres Clés DataInfogreffe (CSV) dans `financial_data`. Source : fichiers CSV téléchargés sur opendata.datainfogreffe.fr (Chiffres Clés 2020–2024), placés dans `storage/app/datainfogreffe/`. Lit 3 millesimes par ligne (CA 1/2/3, Résultat 1/2/3, Effectif 1/2/3). Ignore les valeurs "Confidentiel". Normalise le code NAF DataInfogreffe ("6420Z" → "64.20Z" format SIRENE). SIREN HashMap en mémoire pour lookup O(1). Batch flush 500 (financial_data) + 1000 (companies). Options : `--dir=` (défaut `storage/app/datainfogreffe`), `--dry-run`, `--limit=N`, `--force`, `--update-companies` (met aussi à jour `naf_code` et `effectifs` dans `companies`). ⚠️ **`Effectif 1` est un champ LIBRE du CSV, pas une tranche INSEE** : sans garde, il a écrit 250 001 salariés sur 24 sociétés, dont une boulangerie — la seule origine mesurée de ces valeurs. Au-dessus de `TrancheEffectif::maxPlausible()` la commande n'écrit plus rien, plutôt qu'une valeur que l'affichage devra masquer (`CLAUDE.md` §8.5). Après import : supprimer les fichiers CSV du serveur. Différent de `inpi:import-comptes` (JSON INPI) — les deux commandes coexistent, sources complémentaires.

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

**`bodacc:reenrich-cession-naf`** — rattrape via SIRENE les annonces `cession_fonds` restées **sans `code_naf`** (famille « Autres / Non classé » sur l'Analyse Sectorielle). Cause : un ancien bug d'`BodaccScanService::enrichWithSirene()` posait `enriched_at` même sur une réponse **HTTP 429** (rate-limit) de SIRENE, figeant ~72k cessions hors du périmètre de `bodacc:enrich-sirene` (qui ne retraite que `enriched_at IS NULL`). Le bug est corrigé (garde `if ($httpStatus !== 200 && $httpStatus !== 404) return;` avant l'écriture). La commande est **auto-bornée et sans contention** : par run, elle sélectionne `--limit` SIREN cession sans NAF, et pour chacun **reset `enriched_at` PUIS re-enrichit immédiatement** (toutes années) — les lignes ne restent jamais exposées en masse aux crons `bodacc:enrich-sirene --year=...` de 02h/03h. Pacing strict : `enrichWithSirene` fait **2 appels INSEE/SIREN** (structuré + raw), donc `--delay ≥ 4000` (défaut 4500) pour rester sous **30 req/min**. Options : `--limit=3000`, `--delay=4500`, `--dry-run`. **Cron quotidien à 16h** (fenêtre libre). ~3 000 SIREN/run (~3,75h) → stock ~62k vidé en ~21 nuits. ⚠️ Ne JAMAIS baisser `--delay` sous 4000 ni lancer en parallèle des crons SIRENE 02h/03h (quota INSEE 30/min partagé).

**`enrich:annuaire`** — enrichit adresse/effectifs/NAF via l'API Annuaire Entreprises. Modes mutuellement exclusifs : `--siren=`, `--missing-officers`, `--missing-naf`, `--missing-address` (sinon défaut = non encore enrichies, sauf `--force`). Option **`--targets-only`** (juin 2026) : filtre **composable** avec tous les modes → ajoute `->where('is_target', true)`. Cas d'usage : `enrich:annuaire --missing-address --targets-only` récupère le code postal des **reprises** non localisées sur la carte d'accueil (~3 400 sur prod, taux succès Annuaire ~65 %) sans traiter les ~184k vendeurs sans adresse. Enchaîner `enrich:geocode` (lat/lng) + `carte:warm` (rafraîchir le cache carte). ⚠️ `--missing-address` sans `--targets-only` cible TOUTES les companies sans adresse (très long en prod). **Automatisé** : cron **hebdomadaire dimanche 23h** (`enrich:annuaire --missing-address --targets-only`, sous le garde `SCHEDULE_ENABLE_ANNUAIRE_TASKS`) retente les reprises sans adresse — hebdo (pas quotidien) pour ne pas re-taper chaque jour les SIREN définitivement sans adresse publique (radiés/ND). `enrich:geocode` (quotidien) + `carte:warm` (30 min) propagent ensuite lat/lng + cache automatiquement.

**`bodacc:scan-year`** — scan BODACC A (cessions) + B (modifications, radiations) d'une **année entière** → table `bodacc_scan`. Checkpoints dans `bodacc_scan_jobs` : `--resume` (défaut) reprend où le run précédent s'est arrêté ; une année déjà complète se termine en quelques secondes. Options : `{year?}`, `--type=`, `--month=`, **`--refresh=`**, `--from-year=`/`--to-year=`, `--force`, `--dry-run`, `--batch-size=100`.

⚠️ **`--resume` seul ne ramène plus rien dès que l'année est marquée `done` — d'où `--refresh` (août 2026).**
Le service saute tout job en `status = 'done'` (`BodaccScanService::scanYear()`), et seul `--force` les
rouvre — mais il remet `last_page_processed` à 0, donc rescanne l'année entière (~44 h). Un cron
`--resume` sur l'année courante devient donc un **no-op silencieux** le jour où elle se termine :
il remonte « success » en ayant scanné zéro page. Constaté le 17/08/2026 — jobs 2026 passés `done`
le 14/08 à 10h31, `bodacc_scan` figée au 13/08, couche Vendeurs de la carte et Module Cessions gelés
avec elle. **Même panne que le gel au 31/12/2025 ci-dessous, un cran plus bas** : le cron existait et
tournait, il ne servait simplement plus à rien.

`--refresh=N` (N seul = 2) ajoute, **après** la passe normale, un repassage sur les N derniers mois,
que l'année soit `done` ou non. La passe normale reste donc chargée de finir le backlog d'une année
incomplète. **Vide sur une année CLOSE** : `--refresh` sert à rattraper les publications récentes, or
une année passée n'en reçoit plus — y renvoyer novembre-décembre n'aurait rescanné que deux mois au
hasard. Retour vide plutôt qu'erreur, pour que `--from-year=2022 --to-year=2026 --refresh=2` reste
valide et ne rafraîchisse que l'année en cours.

ℹ️ **L'option prend un NOMBRE de mois, pas un mois** — c'est ce qui lui permet de couvrir la bascule
de mois (le 1er août, `--refresh=2` rattrape les publications tardives de juillet). Un `--month=`
calculé dans la chaîne du cron ne saurait pas le faire.

**Coût nocturne mesuré** (`--resume --refresh=2`, les 3 types, année déjà `done`) : **11 min 32 s**
— 82 s de passe normale + 325 s (juillet) + 285 s (août), très loin du verrou de 3 h. Le run a
récupéré **3 560 annonces** que le cron gelé n'aurait jamais vues (443 en juillet, 3 117 en août),
et `bodacc_scan` est passée du 13/08 au 16/08. Les 3 jobs sont ressortis `done`/13000, inchangés.

ℹ️ **`date('Y')` / `date('n')` dans `bootstrap/app.php` ne sont PAS figés au démarrage du conteneur.**
`schedule:work` est bien un processus long, mais il relance un **sous-processus `schedule:run` neuf
chaque minute** (`Process::fromShellCommandline()`) : le fichier est donc ré-évalué à la minute. Le
passage à l'année suivante est automatique **pour cette raison** — pas « parce que l'année est résolue
au boot », formulation qui traînait ici et se contredisait elle-même.

⚠️ **L'enrichissement SIRENE par page (`enrichLastBatch`, 50 SIREN) ne tourne QUE sur la passe
intégrale.** C'est ce qui rend le cron quotidien viable. Une passe mensuelle existe pour capter les
**nouvelles annonces**, pas pour enrichir : l'enrichissement de l'année courante a son propre cron à
23h30, correctement cadencé (`--delay=2000`, 10 000 SIREN/jour).

Le lot de 50 SIREN coûte **~27 s** (mesuré : 82,31 s pour la passe normale sur les 3 types, qui en
déclenche un chacune). Or juillet + août représentent 45 801 lignes, soit **~459 pages** : sans le
garde-fou, le refresh aurait payé ce lot à chaque page ⇒ **~3,5 h par nuit**, au-delà du verrou
`withoutOverlapping(180)` de **3 h** (en minutes — §9 Infra de la racine), et en débordant sur la chaîne vendeur de 00h30 / 00h45 que ce
cron alimente. Sans rien produire, qui plus est : avec 165 524 SIREN 2026 en attente, l'INSEE répond
**429 en rafale** (le garde-fou d'`enrichWithSirene` laisse alors `enriched_at` à NULL, donc à
retenter — cf. `app/Services/CLAUDE.md` §17). Avec le garde-fou, le même mois passe en **22 s**.

⚠️ **`--force` est neutralisé sur une passe mensuelle** (`if ($force && $onlyMonth === null)`). Il y
est sans objet — la garde `done` est déjà contournée par `$onlyMonth`, le reset n'ouvre donc rien —
**et destructeur** : il s'applique AVANT la photo du job, qui fige alors l'état réinitialisé.
`--force --refresh=2` laissait le job en `pending`/0, faisant oublier le scan complet de l'année
(~44 h) qui venait de se terminer. Vérifié à l'exécution : `done`/13000 → `pending`/0 avant correctif,
`done`/13000 après. ⚠️ **Une seule garde, dans `runYear`** — ne pas ajouter de test parallèle au point
d'appel de la boucle de refresh.

⚠️ **`--refresh` sans valeur ne se détecte PAS avec `option()`.** Laravel mappe `{--refresh=}` sur
`VALUE_OPTIONAL`, dont le défaut est `null` : option **absente** et option **présente sans valeur**
renvoient toutes deux `null`. Seul `$this->input->hasParameterOption('--refresh')` les distingue (il
reconnaît `--refresh` comme `--refresh=2`). Sans cette garde, `--refresh` seul était un **no-op
silencieux** alors que l'aide de la commande annonçait un défaut à 2 mois. Le défaut vit dans
`REFRESH_DEFAULT_MONTHS`.

⚠️ **Un scan ciblé sur un mois (`--month` / `--refresh`) ne laisse RIEN dans le job** : statut,
checkpoint, compteurs cumulés et `completed_at` sont photographiés puis restaurés en `finally`. Sans
ça, repasser sur août rembobinait le checkpoint de l'année à septembre (`saveCheckpoint()`) et
laissait le job en `running` — vérifié à l'exécution : `done`/13000 → `running`/9000.

⚠️ **La restauration passe par le QUERY BUILDER, pas par `$job->update()`.** `saveCheckpoint()` écrit
`last_page_processed` en base **sans passer par le modèle** : l'attribut Eloquent vaut donc toujours
l'ancienne valeur, et `update()` — qui ne persiste que les attributs *dirty* — n'émet aucun UPDATE sur
cette colonne. Le statut, lui, transitait bien par le modèle et était restauré : d'où une restauration
**à moitié silencieuse** (job `done`, checkpoint rembobiné à 9000) qui n'a été vue qu'en relisant la
table après le test.

⚠️ **`bodacc:scan` et `bodacc:scan-year` alimentent DEUX tables différentes — ne pas les confondre :**

| Commande | Table alimentée | Modules servis | Cron |
|----------|-----------------|----------------|------|
| `bodacc:scan` | `companies` + `bodacc_announcements` | Module **Reprise** | quotidien 11:00 |
| `bodacc:scan-year` | `bodacc_scan` | Modules **Vendeur** + **Cessions** | quotidien 21:00, `--resume --refresh=2` |

> Jusqu'en août 2026, `bodacc:scan-year` n'était **planifié nulle part** — il fallait le lancer à la main pour chaque année. Conséquence : `bodacc_scan` s'était figée au **31/12/2025** (l'année 2026 n'avait jamais été scannée), gelant la couche Vendeurs de la carte d'accueil et l'intégralité du Module Cessions, pendant que le Module Reprise restait à jour. Le cron utilise `date('Y')`, ré-évalué à chaque minute (cf. ci-dessus) : le passage à l'année suivante est automatique, sans redémarrage de conteneur.

**`bodacc:enrich-sirene`** — enrichit `bodacc_scan` via l'API SIRENE. Options : `--year=`, `--all-years`, `--offset=`, `--limit=`, `--delay=`, `--siren=`, **`--priority`**, **`--reset-errors`**, **`--dry-run`**.

⚠️ **`--delay=2000`, et c'est une valeur MESURÉE.** `enrichWithSirene()` fait deux appels INSEE par SIREN, mais le second est le plus souvent servi par le cache 24 h d'`InseeService` : le débit réel est proche d'un appel par SIREN, soit 30/min à 2 000 ms. Calibré le 20/08/2026 sur des lots réels :

| `--delay` | Échantillon | Rejets 429 | Succès | Débit utile |
|---|---|---|---|---|
| 500 | 300 SIREN / 172 s | **239** | 92 | 1 926/h — **69 % gaspillés** |
| **2 000** | 150 SIREN / 322 s | **0** | 150 | **1 677/h — 0 %** |
| 4 500 | 100 SIREN / 476 s | 4 | 96 | 726/h |

2 000 garde 87 % du débit du réglage agressif sans rejeter un seul appel. ⚠️ **4 500 (la valeur de `bodacc:reenrich-cession-naf`) divise le débit par 2,6 sans rien gagner ici** — cette commande-là ne bénéficie pas du cache, elle reset puis ré-enrichit. ⚠️ Descendre sous 2 000 consomme 8× les appels pour 15 % de débit en plus, et expose l'IP à un blocage (déjà subi sur l'API INPI).

⚠️ **`--priority` RESTREINT, il ne réordonne pas.** Il limite la sélection aux SIREN qui alimentent réellement un écran — `type_annonce='cession_fonds'` **ou** présence dans `vendeur_potentiels`. L'ordre naturel de la commande étant `orderBy('siren')` (alphabétique), sur un backfill d'année entière les SIREN utiles arrivent au hasard ; le débit étant plafonné par l'INSEE, la priorisation est le seul levier disponible. Mesuré sur 2026 : **111 176 prioritaires sur 188 751** non enrichis. À réserver aux rattrapages manuels — le laisser dans un cron laisserait les 40 % restants non enrichis indéfiniment. Figé par `EnrichSirenePriorityTest`.

⚠️ **Piège corrigé (août 2026) — réponses d'erreur stockées comme des succès.** `BodaccScanService::enrichWithSirene()` écrivait `$rawResponse->json()` dans `sirene_raw` **sans vérifier le statut HTTP**, et posait `enriched_at` quand même. Sur un 429 (`{"message":"Rate limit exceeded! You reached the limit of 30 requests per 1 minutes","http_status_code":429}`), la ligne était donc marquée « enrichie » sans données — et n'était **jamais retentée**. Résultat : **480 076 lignes** empoisonnées sur 2022-2023 (85 % des deux années), d'où un NAF à 16,6 % malgré 100 % d'`enriched_at`.

- **Correctif permanent** : garde-fou `if ($rawResponse->failed()) { return; }` + contrôle de présence de `uniteLegale` — la ligne reste `enriched_at = NULL` et repassera au prochain run.
- **Correctif du stock** : `--reset-errors` remet `enriched_at`/`sirene_raw` à NULL sur les lignes dont `JSON_EXTRACT(sirene_raw, '$.http_status_code')` n'est pas NULL, **par lots de 5 000** (un UPDATE unique sur 240k lignes tient le verrou trop longtemps), puis **s'arrête** (action autonome — les crons normaux reprennent le stock). Combinable avec `--dry-run` pour compter d'abord. Exécuté le 12/08/2026 sur 2022 et 2023 → 480 076 lignes remises en file, 433 672 SIREN à rejouer.
- ⚠️ L'appel raw passe par `$this->inseeConnector->send()` **directement**, court-circuitant la gestion 429 d'`InseeService` (pause 60 s). Si des 429 réapparaissent, monter `--delay` (l'API a annoncé 30 req/min lors de l'incident, soit 2 000 ms).

**`scoring:recompute-levels`** — réécrit le **niveau** stocké (`opportunity_scores.level` et
`vendeur_potentiels.opportunity_level`) à partir du score, après un changement des bornes de
`App\Support\NiveauOpportunite`. Option : `--dry-run`.

⚠️ **Ce n'est PAS `scoring:calculate --force`.** Le niveau est DÉRIVÉ du score mais STOCKÉ, et tous
les écrans lisent la colonne : déplacer une borne ne touche rien de ce qui est déjà écrit. Mesuré
après le passage à 75/65/55 : **16 977 lignes sur 42 752 (39,7 %)** portaient un niveau faux, et le
filtre « Faible » rendait **5** entreprises au lieu de **8 757**. Les scores, eux, restent justes —
les recalculer coûterait 3 requêtes par entreprise (les critères `Difficulty` et `Timeline`
interrogent la base) pour reconstruire une valeur déjà connue.

⚠️ **Le `CASE` SQL est GÉNÉRÉ par `NiveauOpportunite::sqlCase()`, jamais recopié** — c'est un palier
recopié ailleurs qui a produit le bug. `NiveauSqlParityTest` vérifie que les formes PHP et SQL
classent pareil, et qu'aucun niveau déclaré n'est inatteignable sur l'échelle réelle du scorer
(36-100).

⚠️ Comparaison en `<=>` et non `<>` : en SQL, `NULL <> 'x'` vaut NULL, donc FAUX —
`vendeur_potentiels.opportunity_level` étant nullable, un `<>` aurait annoncé « 0 ligne » en toute
confiance. Purge `ALL_SCORE_DEPENDENT` **plus** `vendeurTop(10)` — seule clé vendeur à porter
`opportunity_level` — et `VENDEUR_STATS`, que le rebuild traite en paire avec elle (TTL 26 h). Idempotente : un second run annonce 0.

⏳ **Pas de cron** — c'est une passe corrective, à lancer après un changement de bornes. Action
prod en attente : `CLAUDE.md` racine §9.

**`naf:recompute-familles`** — réécrit les colonnes `famille` de `sirene_entreprises` et
`vendeur_potentiels` **à partir du code NAF**, après un changement de la règle de classement
(éclatement d'une famille, futur millésime NAF 2025). Options : `--table=`, `--dry-run`.

⚠️ **Ce n'est PAS une traduction.** Éclater une famille rend l'ancienne valeur ambiguë — une ligne
`restauration_chr` peut être un hôtel (55) ou un restaurant (56). Seul le code NAF tranche. C'est ce
qui distingue cette commande de la migration `2026_08_17_000002`, qui mappait 19 libellés vers
19 slugs.

⚠️ **À lancer après TOUT split**, sinon les filtres portant les nouvelles familles renvoient **0
résultat** alors que les entreprises sont bien là : la famille est calculée une fois puis STOCKÉE
(recalculer à chaque affichage coûterait trop cher sur 4,3 M de lignes), donc changer la règle dans
le code ne met pas à jour ce qui est déjà écrit. Constaté : 997 846 lignes périmées après les
5 éclatements d'août 2026, et trois filtres muets. Éclatement de la division 56 (août 2026) :
284 796 lignes en 2 min 24.

Trois précautions intégrées :
- ne réécrit que ce qui **change** (`WHERE famille <> (nouveau calcul)`) — 799 986 lignes traitées
  au lieu de 997 846, réécrire une valeur identique coûtant le même prix qu'une correction ;
- **retire les 3 index** de `sirene_entreprises.famille` avant, les recrée après — mesuré
  **2 h 23 → 1 min 52** (99,3 s / 50 000 lignes avec les index, 1,87 s sans) ;
  ⚠️ **la restauration se fait depuis la constante `INDEXES`, jamais depuis ce qui était présent
  avant le DROP.** Un `finally` ne protège pas d'un SIGKILL (OOM, redémarrage, SSH coupé) : les
  index restaient alors absents, et une relance — ne trouvant rien à dropper — n'en recréait
  aucun. La panne ne se réparait donc jamais, en silence. Depuis août 2026, **relancer la commande
  répare l'état**, et un index encore manquant en sortie fait échouer la commande au lieu de
  laisser la page ralentir sans rien signaler ;
  ⚠️ **cette réparation n'a d'abord été vraie que s'il RESTAIT des lignes à reclasser** (`dbc56ed`).
  `traiter()` sortait avant la restauration dès « 0 ligne » — c'est-à-dire exactement dans l'état
  que laisse une coupure pendant `ADD INDEX` (~53 s, lignes déjà toutes réécrites) : retour SUCCESS,
  trois index absents sur 4,3 M de lignes. Corrigé en `a1b47bc`, et `--dry-run` les signale
  désormais sans rien écrire. ⚠️ Pour tester ce chemin, reproduire la panne **sans corrompre de
  lignes** — c'est en injectant 50 lignes fausses que le premier correctif s'était cru vérifié ;
- **purge les caches** (`ENTREPRISES_ACTIVES_FAMILLES`, `CARTE_*`, `vendeur.familles`) — sinon les
  listes déroulantes et les cercles de la carte afficheraient l'ancien découpage jusqu'à 24 h : la
  donnée serait juste, l'écran non.

ℹ️ `vendeur_potentiels` est de toute façon reconstruite chaque nuit par `vendeur:rebuild-potentiels` ;
la traiter ici évite seulement d'attendre 00h45.

**`bodacc:sync-vendeurs`** — crée les `companies` manquantes depuis `bodacc_scan`. Utilise les données SIRENE déjà présentes dans `bodacc_scan` (enriched_at) — **aucun appel API**. INSERT IGNORE en lots de 10k. Options : **`--type=modification|cession_fonds`**, `--months=24` (fenêtre temporelle, **`0` = pas de borne de date**), `--batch=10000`, `--dry-run`.

**Deux populations (`--type`, août 2026)** — réglages figés dans la constante `TYPES` :

| `--type` | Population | `health_status` | `source` | Scoring vendeur après sync |
|----------|-----------|-----------------|----------|----------------------------|
| `modification` (défaut) | Vendeurs potentiels (24 mois) | `healthy` | `bodacc_sync` | ✅ oui (max 500) |
| `cession_fonds` | **Acquéreurs / repreneurs** (tout l'historique) | `unknown` | `bodacc_sync_cession` | ❌ non |

> ⚠️ **Le SIREN d'une annonce de cession est celui de l'ACHETEUR, pas du vendeur.** Mesuré en base : `siren = siren_acheteur` sur **171 360 / 171 360 annonces (100 %)**. Le BODACC publie l'annonce au nom de l'acquéreur ; le cédant n'apparaît que dans le texte libre (`origineFonds`) et **n'est pas exploitable de façon structurée**. Toute lecture « profil des vendeurs » à partir de `bodacc_scan.type_annonce='cession_fonds'` est donc fausse — c'est le profil des **repreneurs**.
>
> **Pourquoi `cession_fonds`** : `financial_data` est rattachée à `companies` via `company_id`. Or seulement 7,5 % des 155 446 SIREN d'acquéreurs existaient dans `companies` → le CA était inaccessible sur les cessions (0,3 %) **alors que la donnée existait**. Créer leur ligne `companies` **puis** relancer `datainfogreffe:import-chiffres-cles` rattache le CA. Exécuté le 12/08/2026 : 144 062 companies créées → **repreneurs avec CA : 528 → 33 581**. Voir `CLAUDE.md` §8.3.
>
> ⚠️ `health_status = 'unknown'` et non `'healthy'` : on ignore l'état d'un acquéreur, l'affirmer fausserait les stats. La `source` distincte rend la passe identifiable et réversible (`DELETE FROM companies WHERE source = 'bodacc_sync_cession'`).
>
> ⚠️ **Ce n'était vrai qu'à partir du 20/08/2026.** L'ENUM valait `enum('bodacc','manual')` et refusait les deux valeurs de `TYPES` : sous `INSERT IGNORE`, MySQL rangeait la **valeur d'erreur `''`**, et toute comparaison à un littéral hors énumération la matchait — `source='xxxxx'` rendait les mêmes lignes que `source='bodacc_sync_cession'`. Le `DELETE` ci-dessus aurait donc supprimé les deux passes indistinctement. Migration `2026_08_20_000001`, garde-fou `CompaniesSourceEnumTest`, piège documenté au `CLAUDE.md` racine §8.5.
>
> ⚠️ Le scoring vendeur est **désactivé** pour `cession_fonds` : ces SIREN sont explicitement exclus du périmètre vendeur (`VendeurRepository` les retire via `LEFT JOIN IS NULL`) — les scorer produirait des lignes `vendeur_scores` orphelines. *(À noter : cette exclusion historique retire en réalité des acquéreurs, pas des cédants — comportement préexistant, non modifié.)* Après exécution, lancer `enrich:annuaire` pour combler les noms manquants. ⚠️ Pagination sans OFFSET — le filtre `c.siren IS NULL` sert de pagination naturelle : ne jamais ajouter OFFSET dans la requête principale (les SIRENs insérés disparaissent du résultat au tour suivant, OFFSET ferait sauter des lots).

**Auto-scoring après sync (2026-05-26) :** à la fin de `handle()`, tous les SIRENs nouvellement créés sont collectés dans `$newSirens`, puis `recalculateVendeurScores(array_slice($newSirens, 0, 500), $vendeurScorer)` est appelé — max 500 recalculs/run pour éviter un timeout sur un gros backfill. Les SIRENs au-delà de 500 seront couverts par le cron `vendeur:calculate-scores` (00h30). Implémentation : `handle(VendeurScorer $vendeurScorer): int` (méthode injection Laravel). `recalculateVendeurScores()` privée : même pattern que `ResolveListingSirensCommand` — requête `bodacc_scan LEFT JOIN companies`, filtre `scan_year IN [Y, Y-1, Y-2]` + 24 mois, `VendeurScorer::score()`, `updateOrInsert` sur `vendeur_scores`.

**`vendeur:calculate-scores`** — calcule les scores de probabilité de cession (`VendeurScorer`) pour tous les vendeurs potentiels (SIREN avec `type_annonce='modification'` sur 24 mois, excluant les cédants). Persiste dans `vendeur_scores`. Options : `--limit=N`, `--force`. Invalide les caches du Module Vendeur à la fin (clés lues dans `CacheKeys`, **jamais recopiées ici** — c'est ce doublon qui avait laissé la doc citer `vendeur.stats.v3`/`vendeur.analyse.v1` quand le code lisait déjà v5/v4).

⚠️ **Deux crons, et ils ne font PAS la même chose** :

| Cron | Commande | Effet réel |
|------|----------|-----------|
| quotidien 00h30 | `vendeur:calculate-scores` | **incrémental** — `whereNull('vs.siren')` : ne traite QUE les SIREN dépourvus de score. **N'entretient rien.** |
| hebdo dimanche 22h | `vendeur:calculate-scores --force` | recalcul **complet**, **~1 h 07 en prod** (226 155 SIREN, ~56/s le 19/08/2026). ⚠️ Le « ~15 min / 250 SIREN/s » qui figurait ici venait d'une mesure locale — la prod est 4,5× plus lente |

⚠️ Sans la passe hebdomadaire, un SIREN déjà scoré n'est **jamais** repris — aucun changement de
barème, de seuil, de classement NAF, ni aucune donnée arrivée depuis (une annonce `listings` vaut
+20 pts via `ListingDetectedCriterion`, un bilan déposé, une dissolution) n'atteint un score
existant. Ampleur mesurée et action prod en attente : `CLAUDE.md` racine §9.
Le créneau du dimanche soir n'est pas arbitraire : l'heure et des poussières ne tient pas dans la fenêtre
00h30 → 00h45 du rebuild.

**`vendeur:rebuild-potentiels`** (OPT-V1/V2, OPTIMISATION.md §10/§11) — reconstruit la table de stats précalculées `vendeur_potentiels` (1 ligne/SIREN, 169 374 = population `modification` 24 mois hors cédants, tous scorés) qui alimente les pages **Vendeurs** et **Analyse**. Une seule requête `INSERT … SELECT` **server-side** (aucune mémoire PHP, ~39 s) construite dans une table jumelle `vendeur_potentiels_new` puis **swap atomique** (`RENAME TABLE` → `_old` droppée) : aucune fenêtre de table vide. `set_time_limit(0)`, `SET group_concat_max_len/sort_buffer_size`. Figé au rebuild : famille NafService, **`ville`** (août 2026 — `MAX(NULLIF(c.city, ''))`, `companies` étant déjà jointe pour le CP et les scores : aucune jointure supplémentaire ; couverture **99,4 %**. Sans elle, la colonne « Localisation » du tableau de la carte d'accueil affichait le code département, `code_postal` étant un `char(2)`), `code_postal`/`departement_carte` (DOM-TOM — **`COALESCE(CP modification BODACC, companies.postal_code)`** depuis juin 2026 : repli sur l'adresse de la company quand les annonces `modification` n'ont pas de CP → +~27,7k vendeurs localisables sur la carte d'accueil, écart carte↔Module réduit de 28k à ~356), `age_dirigeant` (entier dérivé), `types_signaux` + flags `signal_direction/capital/siege/en_dissolution`, `has_active_listing`/`has_official_listing`, scores + valorisation. En fin de `handle()`, réchauffe les caches des vues par défaut : **Dashboard** (`vendeur.stats.v5` + `vendeur.top_10.v3` — OPT-V3) + Vendeurs/Analyse (familles, départements, analyse, carte, signaux mensuels 6/12/24). Options : `--dry-run` (compte sans remplacer). **Cron quotidien à 00h45**, chaîné **après** `vendeur:calculate-scores` (00h30) pour figer les scores frais. MySQL-only (JSON/GROUP_CONCAT).
- ⚠️ **`is_patrimonial` (août 2026, ADR-006)** : drapeau « société de détention » calculé ici, via
  `App\Support\SocietePatrimoniale::sqlFlag()`. Ses deux entrées viennent de l'agrégation —
  `MAX(m.forme_juridique)` (code juridique INSEE, **pas** un libellé) et un **`LEFT JOIN` dérivé**
  sur `financial_data` pour le dernier CA. ⚠️ La dérivée n'est pas cosmétique : une sous-requête
  corrélée s'exécuterait une fois par SIREN sur 152 000 lignes (`PATTERNS.md` §6 Technique 2).
  Coût mesuré de l'ajout : **nul** (rebuild ~14 s, inchangé).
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

**`decp:import`** — importe les marchés publics DECP (Données Essentielles de la Commande Publique) dans la table `public_contracts`. Sans `--file`, télécharge le CSV consolidé de data.gouv.fr (**2,5 Go, 3 240 022 lignes**). Clé d'unicité : `uid`. Jointure avec `companies` via `siren`. Options : `--file=`, `--limit=N`, `--dry-run`, `--force`. Cron hebdomadaire lundi 07h30. Après import : les marchés alimentent le bonus de valorisation et `PublicContractsCard.tsx`.

⚠️ **L'import ne garde que les titulaires DÉJÀ présents dans `companies`** — son rendement dépend donc de ce qui a été synchronisé avant lui. Mesuré le 20/08/2026 : 3 240 020 lignes lues → **406 674 matchées**, 487 899 contrats en base.

⚠️ **20 identifiants corrompus arrêtaient l'import à 83 % du fichier.** La source publie des `uid` où `1.7976931348623157` (`DBL_MAX`) est déroulé en entier, jusqu'à 332 caractères pour un `varchar(100)` : l'upsert levait `SQLSTATE[22001] 1406 Data too long` et les ~547 000 lignes restantes n'étaient jamais lues. La colonne **n'a pas été élargie** — ce ne sont pas des identifiants longs, ce sont des identifiants cassés : la ligne est écartée et comptée (`UID_MAX_LENGTH`), comme le sont déjà les lignes malformées. Figé par `DecpImportUidGuardTest`. ⚠️ Le bilan annonce **2** écartées et non 20 : la garde est en aval du filtre SIREN, les 18 autres portaient un titulaire absent de `companies`.

⚠️ **Le CSV temporaire est supprimé par `register_shutdown_function`, pas par un `finally`.** Trois sorties le laissaient sur le disque (colonnes non reconnues, `fopen` en échec, exception de l'upsert) — 2,5 Go abandonnés à chaque échec. Un `finally` ne suffirait pas : le mode de panne observé sur ce projet est le dépassement mémoire, et un fatal PHP ne déroule pas les blocs `finally`. ⚠️ Un fichier passé par `--file` n'est **jamais** supprimé (la fonction n'est enregistrée que sur le chemin de téléchargement).

**`admin:warm-status`** (OPT-A1, OPTIMISATION.md §15) — réchauffe le cache des stats `/admin` hors requête HTTP. `Cache::forget(CacheKeys::ADMIN_STATUS_AGGREGATES)` + `AdminStatusService::getStatus()` (repeuple le cache via le `Cache::remember` interne). ~8,8 s en CLI. **Cron toutes les 4 min** (`everyFourMinutes()`) — le TTL des agrégats est porté à 600 s (`AdminStatusService::AGGREGATES_TTL`, ≥ 2× l'intervalle) pour que le cold path (~9,5 s d'agrégation) ne s'exécute jamais dans une requête utilisateur. Aucune option. Ne change aucune valeur affichée (fingerprint identique) — déplace seulement le moment du calcul.

**`dashboard:warm`** (OPT-R1, OPTIMISATION.md §16) — réchauffe le cache du Dashboard (`/tableau-de-bord`) hors requête HTTP. `Cache::forget` des 2 clés (`DASHBOARD_STATS` + `DASHBOARD_TOP_OPPORTUNITIES`) + `CompanyRepository::getDashboardStats()` / `getDashboardTopOpportunities()` (repeuplent via le `Cache::remember` interne). ~0,9 s en CLI. **Cron toutes les 30 min** (`everyThirtyMinutes()`) — le TTL des caches est porté à 90 min (`CacheKeys::DASHBOARD_TTL`, ≥ 3× l'intervalle) pour que le cold path (~1,4 s d'agrégation companies 230k + scores) ne s'exécute jamais dans une requête utilisateur. Aucune option. Ne change aucune valeur affichée (fingerprint identique). Cold ~1,4 s → ~26 ms warm.

**`analytics:warm`** (OPT-R2, OPTIMISATION.md §17) — réchauffe le cache de la page Analytics (`/analytics`) hors requête HTTP. `Cache::forget` des 5 clés (`ANALYTICS_INDEX`, `ANALYTICS_TOP_OPPORTUNITIES`, `analytics.top_naf_codes.v1`, `analytics.timeline.v1.{6,12,24}`) + `AnalyticsRepository::getAnalyticsIndexData()` / `getTopOpportunitiesData()` / `getTimelineData(6|12|24)` (repeuplent via `Cache::remember` interne). ~1,8 s en CLI. **Cron toutes les 30 min** (`everyThirtyMinutes()`) — TTL caches porté à 90 min (`CacheKeys::ANALYTICS_TTL`, ≥ 3× l'intervalle). S'appuie sur l'index `bodacc_announcements.date` (migration `2026_06_01_000004`) qui rend `getTimelineData` index-only (780 ms → 47 ms). Aucune option. Ne change aucune valeur affichée (fingerprint identique). Cold ~2,3 s → ~3–17 ms warm.

**`carte:warm`** (OPT-Carte, OPTIMISATION.md §21) — réchauffe le cache de la carte d'accueil (`/`, page Inertia `Carte`) hors requête HTTP. `Cache::forget` des **4 clés** (`CARTE_OPPORTUNITES` + `CARTE_VENDEURS` + **`CARTE_FRESHNESS_REPRISES`** + **`CARTE_FRESHNESS_VENDEUR`**) + `AnalyticsRepository::getCarteOpportunites()` / `VendeurRepository::getVendeursByDeptFamille()` (agrégations `dept × famille`) + `getCarteOpportunitesMaxDate()` / `getCarteMaxDates()` (dates de fraîcheur affichées sous le filtre « Fraîcheur », ajoutées août 2026 — ~31 ms au total, dominés par le `MAX(procedure_date)` non indexé des reprises). ~1,1 s en CLI. **Cron toutes les 30 min** (`everyThirtyMinutes()`) — TTL caches porté à 90 min (`CacheKeys::CARTE_TTL`, ≥ 3× l'intervalle). La 3e couche **annonces** (~9 ms) n'est pas réchauffée (négligeable). Aucune option. Ne change aucune valeur affichée (fingerprint identique). Cold ~500 ms → ~16 ms warm.

**`vendeur:warm-acquereurs`** (OPT-V4, OPTIMISATION.md §19) — réchauffe le cache du jeu de base de la page Acquereurs (Module Vendeur) hors requête HTTP. `VendeurRepository::warmAcquereurs()` = `Cache::forget` + recalcul des **vues par défaut** (`famille=''`) pour 2024 + 2025. ~18,7 s en CLI (9,2 s + 9,3 s). **Cron toutes les 30 min** (`everyThirtyMinutes()`) — le cache a été migré du driver `file` → `database` (blob 9,57 Mo < MEDIUMTEXT 16 Mo) ; le store partagé scheduler↔web élimine le piège permissions `root`/`www-data` (dette §9 Infra). TTL porté à 90 min (`VendeurRepository::ACQUEREURS_TTL`, ≥ 3× l'intervalle) → le cold path (~12 s/an : scan JSON `bodacc_raw` de ~44k annonces `cession_fonds` + `json_decode` PHP, non-indexable) ne s'exécute jamais dans une requête utilisateur. Aucune option. Ne change aucune valeur affichée (fingerprint identique). Limite : seules les vues `famille=''` sont réchauffées (vues filtrées par famille gardent leur cold, cf. OPT-C1/V2). Cold ~12 s/an → ~150–220 ms warm.

**`cessions:warm-analyse`** (OPT-C1, OPTIMISATION.md §14) — réchauffe les panneaux de la page Analyse Sectorielle (`year=0` + `2022..année courante`) hors requête HTTP. Cron quotidien à 11h45. ~167 s mesurées.

⚠️ **Purge DEUX clés par année** (OPT-C3, §24) : `analyseCacheKey()` **et** `CacheKeys::cessionsSecteurs()`. Le panneau « Top secteurs » a son propre cache, partagé par les 25 familles parce qu'il n'en dépend pas. N'oublier que la première ferait servir un « Top secteurs » **périmé jusqu'à 26 h** pendant que le reste de la page serait frais — et le cron dirait « OK » chaque nuit. Effet de bord heureux : ce réchauffage, qui ne couvre que les vues **sans** filtre, sert désormais le panneau le plus lourd des vues **filtrées**.

**`cessions:warm-marche`** (OPT-C2, OPTIMISATION.md §20) — réchauffe les caches des pages **Synthèse Marché** + **Comparaison** hors requête HTTP. `Cache::forget` + recalcul de `CessionsRepository::getSyntheseData()` (`year=0` + `2022..2025` : stats + carte + acquéreurs) + `getComparaisonAllYearsData()`/`getComparaisonPairData()` (vue globale + paire des 2 années récentes). ~71 s en CLI. **Cron quotidien à 11h50** (après `cessions:warm-analyse` 11:45, `bodacc:scan` 11:00, `valuation` 01:00) — TTL caches porté à 26 h (`CessionsRepository::MARCHE_CACHE_TTL`). Le calcul + `Cache::remember` ont été déplacés des contrôleurs `SyntheseController`/`ComparaisonController` vers le repo (PATTERNS.md §1/§2). `getCarte` (non caché, ~12 s/req pour year=0) enveloppé dans `getSyntheseCarte` ; Comparaison était entièrement non cachée (~13 s/req). Aucune option. Ne change aucune valeur affichée (fingerprint byte-identique). Synthèse cold ~26 s → ~4–80 ms warm ; Comparaison ~13 s/req → ~2 ms warm.

**`enrich:legifrance`** et **`enrich:boamp`** — aucun appel API externe. Source = `bodacc_announcements` en base. Rapides et sans coût.

**`valuation:calculate` — `--force` obligatoire dans le cron.** Sans lui, la commande applique `doesntHave('valuation')` : elle ne valorise que les cibles NEUVES, et une entreprise déjà valorisée n'est **jamais** reprise. Ni un marché public importé, ni un bilan déposé, ni un changement de barème ne l'atteignait. Mesuré le 20/08/2026 : **652 cibles** portaient une valorisation privée du bonus marchés publics, dont 303 au palier ×1,30 — vérifié en recalculant six d'entre elles, le rapport stocké/recalculé valait **1,3000 exactement**. Le cron de 01:00 passe désormais `--force` : **1 min 40** pour 42 944 cibles, il tient dans le créneau quotidien.
⚠️ **Ne pas dimensionner cette passe au `--dry-run`** : 6,5 s pour 10 000 entreprises contre 1 min 40 pour 42 944 réelles — le dry-run saute les écritures, qui sont l'essentiel du coût. Même famille de défaut que `vendeur:calculate-scores` : `CLAUDE.md` racine §9.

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

**`saved-searches:expand-familles`** — traduit le filtre secteur des recherches enregistrées de la carte d'accueil vers les familles nées d'un éclatement. Contrepartie **obligatoire** d'ADR-008 : `NafService::expandFamille()` n'étend plus un slug encore déclaré, donc une recherche « Restauration » d'avant l'éclatement de la division 56 cesserait de rendre la restauration rapide. La passe réécrit `saved_searches.query` (une query string, jamais une URL) en substituant à chaque slug sa filiation complète (`descendantsDe()`), les autres paramètres et leur ordre étant conservés.

Options : `--before=YYYY-MM-DD` (**obligatoire**, aucune valeur par défaut), `--dry-run`.

⚠️ **`--before` vaut la date du DÉPLOIEMENT.** Après elle, cocher « Restauration collective & traiteur » est un choix délibéré : rejouée sans coupure, la commande rouvrirait des recherches que l'utilisateur a voulues étroites. La passe est idempotente à coupure constante (figé par `SavedSearchFamillesMigrationTest`), mais l'idempotence ne protège pas d'une coupure trop récente.

⚠️ **À lancer une fois, au déploiement d'ADR-008**, avant de rendre la main aux utilisateurs. `--dry-run` affiche chaque réécriture, avant/après.

## Module « Entreprises actives » — import du stock SIRENE

Deux commandes, **à lancer dans cet ordre**, qui construisent la table de référence
`sirene_entreprises` (le marché actif publié par l'INSEE). Source : les fichiers stock
SIRENE de data.gouv.fr, republiés **mensuellement**, en Licence Ouverte 2.0.

### Procédure complète (locale ou production)

```bash
# 1. Récupérer les deux archives depuis data.gouv.fr et les déposer dans storage/app/sirene/
#    (les URL changent à chaque millésime — passer par l'API du dataset pour les résoudre)
#    - StockEtablissement  : ~2,7 Go   → adresses des sièges
#    - StockUniteLegale    : ~0,9 Go   → identité des entreprises

# 2. Passe 1 — sièges (obligatoirement en premier)
php artisan sirene:import-etablissements --dry-run    # contrôle sans écriture
php artisan sirene:import-etablissements

# 3. Passe 2 — entreprises
php artisan sirene:import-unites-legales --dry-run
php artisan sirene:import-unites-legales
```

### Prérequis à vérifier avant de lancer en production

| Prérequis | Valeur | Pourquoi |
|-----------|--------|----------|
| Espace disque | ~9 Go | 3,6 Go d'archives + ~1,4 Go (`sirene_sieges`) + staging + table finale |
| `unzip` | présent | Déclaré dans les deux Dockerfiles. Les commandes le vérifient au démarrage et s'arrêtent avec un message clair |
| `innodb_buffer_pool_size` | ≥ 1 Go | Le défaut MySQL (128 Mo) rend toute requête sur `sirene_sieges` (1,4 Go) disque-bound. Réglable par `DB_BUFFER_POOL` en prod |
| Fenêtre d'exécution | quelques dizaines de minutes | À lancer hors des crons de nuit (02h-06h) qui sollicitent déjà MySQL |

### Options

| Option | Effet |
|--------|-------|
| `--dry-run` | Compte et contrôle les colonnes sans rien écrire |
| `--limit=N` | S'arrête après N entités retenues (test) |
| `--resume` | Reprend au dernier lot écrit, sans vider les tables |
| `--zip=` | Chemin explicite de l'archive (sinon glob sur `storage/app/sirene/`) |
| `--perimetre=` | `sirene:import-unites-legales` uniquement — `commerciales` (défaut) / `morales` / `tout` |

⚠️ **`--perimetre` est le seul réglage qui change le contenu du module.** Mesuré sur le
stock du 01/08/2026 : `commerciales` = 4 323 200 sociétés (SARL, SAS, SA, SNC…),
`morales` = 8 937 306 (ajoute 1,9 M de **SCI** et 1,2 M d'**associations**, qui noient
toute recherche sectorielle), `tout` = 16 638 954 (ajoute 7,7 M d'entrepreneurs
individuels — des personnes physiques). Élargir le périmètre ne demande aucune migration.

### Pièges connus — ne pas les réintroduire

⚠️ **Ne PAS rattacher l'adresse depuis PHP, lot par lot.** C'était la première version :
un `WHERE siren IN (…)` par millier de lignes, soit ~4 300 requêtes. Sur `sirene_sieges`
(15 M de lignes, 1,4 Go, buffer pool 128 Mo), **une seule de ces requêtes dépassait
50 secondes** — débit global 2 000 lignes/min, soit plus de 30 heures. La donnée est
donc chargée telle quelle dans `sirene_unites_stage` (aucun index secondaire), puis
`sirene_entreprises` est construite par **un unique `INSERT … SELECT … LEFT JOIN`
côté serveur**. Débit obtenu : **192 000 lignes/min**. Même principe que
`vendeur:rebuild-potentiels`.

⚠️ **`ANALYZE TABLE` après chaque chargement massif — ne pas supprimer.** InnoDB n'a
aucune statistique à jour sur une table fraîchement remplie, et le plan de la jointure
en dépend directement. Mesuré : une même requête passait de **246 s à 6 ms** après
`ANALYZE`. Les deux commandes le font (`sirene_sieges`, `sirene_unites_stage`, puis
`sirene_entreprises`).

⚠️ **Le vidage de `sirene_entreprises` a lieu dans `buildFinalTable()`, pas au début.**
La table dérive intégralement du staging : la reconstruire est idempotente, ce qui rend
`--resume` sûr même relancé deux fois. Vider au début ferait échouer un second `--resume`
sur la contrainte d'unicité du SIREN.

⚠️ **Le dessin de fichier SIRENE change d'un millésime à l'autre.** Les deux commandes
contrôlent la présence des colonnes attendues (`ensureColumns()` du trait
`Concerns\StreamsZippedCsv`) et s'arrêtent avec un message explicite plutôt que de
remplir la base de colonnes vides.

⚠️ **Ne PAS filtrer les sièges sur `etatAdministratifEtablissement`.** C'est l'état de
l'**unité légale** qui détermine qu'une entreprise est active, et il est filtré dans la
passe 2. Un établissement siège marqué « fermé » porte toujours la dernière adresse connue —
l'INSEE la publie lui-même. Mesuré en écartant les sièges fermés : **943 876 entreprises
actives (21,9 %) se retrouvaient sans département**, donc absentes du filtre géographique.
Vérifié sur la source pour le SIREN `005750187` : unité légale active, siège fermé, adresse
bien publiée (04 — MISON). Conséquence de la correction : `sirene_sieges` passe d'environ
15 M à ~30 M de lignes (un siège par SIREN, tous états confondus).

⚠️ **Le département vient du CODE COMMUNE INSEE, pas du code postal.** Plus fiable :
pas de rustine Corse (`2A`/`2B`) ni DOM (3 caractères) à écrire, contrairement à
`VendeurRepository` qui doit le faire depuis `postal_code`.

⚠️ **Les deux tables de staging sont conservées après l'import** — volontairement.
Elles coûtent ~2 Go (`sirene_sieges` 1,4 Go + `sirene_unites_stage` ~0,6 Go), mais permettent
de reconstruire `sirene_entreprises` sur un autre `--perimetre` en quelques minutes, sans
relire les 44 M de lignes d'établissements. Ne les purger qu'entre deux millésimes :
`TRUNCATE TABLE sirene_sieges, sirene_unites_stage`.

⚠️ **Les unités non diffusibles sont exclues** (`statutDiffusionUniteLegale != 'O'`,
19 985 lignes) — l'INSEE en interdit la rediffusion. Ce filtre n'est pas optionnel.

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
- Ajouter une colonne à `vendeur:rebuild-potentiels` sans aligner **les deux listes** : l'ordre des colonnes de `INSERT INTO vendeur_potentiels_new (…)` doit correspondre exactement à celui du `SELECT`. Un décalage ne lève aucune erreur — il écrit les bonnes valeurs dans les mauvaises colonnes

---

> Historique des modifications : voir `git log`.

> Dernière mise à jour : 2026-08-20
