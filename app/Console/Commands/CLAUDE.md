# CLAUDE.md — `app/Console/Commands/` : Commandes Artisan

> 21 commandes réparties en 5 catégories. Point d'entrée des pipelines de données.
> La liste complète avec exemples d'usage est dans le `CLAUDE.md` racine (section 6).

## Catalogue par catégorie

| Catégorie | Commandes |
|-----------|-----------|
| **BODACC** | `bodacc:scan` `bodacc:scan-year` `bodacc:backfill` `bodacc:fix-naf` `bodacc:enrich-sirene` `bodacc:enrich-inpi` |
| **Enrichissement** | `enrich:annuaire` `enrich:legifrance` `enrich:boamp` `enrich:geocode` `enrich:infogreffe` `opportunities:enrich` |
| **Companies** | `companies:enrich-inpi` `companies:purge` |
| **Scoring / Valuation** | `scoring:calculate` `valuation:calculate` `scores:recalculate-with-financials` `analyze:financial-patterns` |
| **Module Cessions** | `cessions:classify` `bodacc:backfill-fields` |
| **INPI Open Data** | `inpi:import-comptes` `inpi:import-formalites` |
| **DataInfogreffe** | `datainfogreffe:import-chiffres-cles` |
| **Logs** | `logs:purge` |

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

**`datainfogreffe:import-chiffres-cles`** — importe les Chiffres Clés DataInfogreffe (CSV) dans `financial_data`. Source : fichiers CSV téléchargés sur opendata.datainfogreffe.fr (Chiffres Clés 2020–2024), placés dans `storage/app/datainfogreffe/`. Lit 3 millesimes par ligne (CA 1/2/3, Résultat 1/2/3, Effectif 1/2/3). Ignore les valeurs "Confidentiel". Protège les exercices déjà enrichis par Pappers (upsert sur `(company_id, fiscal_year, source)` — source `datainfogreffe` ne peut pas écraser `pappers`). Normalise le code NAF DataInfogreffe ("6420Z" → "64.20Z" format SIRENE). SIREN HashMap en mémoire pour lookup O(1). Batch flush 500 (financial_data) + 1000 (companies). Options : `--dir=` (défaut `storage/app/datainfogreffe`), `--dry-run`, `--limit=N`, `--force`, `--update-companies` (met aussi à jour `naf_code` et `effectifs` dans `companies`). Après import : supprimer les fichiers CSV du serveur. Différent de `inpi:import-comptes` (JSON INPI) — les deux commandes coexistent, sources complémentaires.

**`inpi:import-comptes`** — importe les données comptables INPI open-data (stock RNE, fichiers JSON téléchargés) dans la table `financial_data`. Lit les fichiers `storage/app/inpi_comptes/stock_*.json`. Codes liasse fiscale utilisés : CA=`EE`, Résultat=`HN`, Total actif=`DL`, Capitaux=`DI`. Système de reprise via `storage/app/inpi_import_progress.txt` + `--resume`. Options : `--dir` (dossier source), `--limit=N`, `--force`, `--dry-run`, `--resume`. Ne consomme pas le quota API INPI (source = fichiers locaux).

**`inpi:import-formalites`** — importe les données dirigeants/capital depuis le stock RNE formalités INPI (ZIP ~15 Go compressé, ~117 Go décompressé). Source : FTP INPI → `storage/app/inpi_formalites/stock_RNE_formalites_*.zip`. Cibles : `bodacc_scan` (nom_dirigeant, fonction_dirigeant, date_naissance_dirigeant, capital_social, forme_juridique_inpi, nb_etablissements, nb_representants), `companies` (capital, forme_juridique_inpi, nb_etablissements, nb_representants), `company_officers` (upsert dirigeant principal avec birth_date). **Ne jamais extraire le ZIP entier sur disque** (117 Go). Technique : fichiers < 80 Mo → `getFromIndex()` + `json_decode` ; fichiers ≥ 80 Mo → `extractTo(/tmp)` + lecture ligne à ligne avec comptage d'accolades (`fgets` ne fonctionne pas sur les streams ZipArchive, uniquement sur fichiers réguliers). Auto-resume sans flag : le fichier `storage/app/inpi_formalites_progress.txt` enregistre l'index du dernier fichier ZIP traité — supprimez-le pour repartir de zéro. Options : `--zip=` (chemin ZIP explicite), `--sample=N` (inspecter N entrées brutes), `--limit=N`, `--force`, `--dry-run`, `--only-bodacc`, `--only-companies`. Mémoire requise : 2G minimum (`ini_set('memory_limit', '2G')`). Différent de `inpi:import-comptes` (comptes annuels → `financial_data`) — les deux coexistent, sources complémentaires.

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

---

## Enregistrement des crons (`routes/console.php`)

```bash
php artisan schedule:list   # vérifier les crons actifs
```
Ajouter tout nouveau cron dans `routes/console.php` — jamais dans `app/Console/Kernel.php` (Laravel 12 utilise `console.php`).

---

## Ce que Claude NE doit PAS faire ici

- Mettre de la logique métier dans une commande — déléguer au Service
- Oublier `set_time_limit(0)` sur les commandes qui traitent plus de 500 éléments
- Lancer `opportunities:enrich` sans `--dry-run` d'abord (~0.10€/appel Pappers)
- Créer une commande sans l'option `--dry-run` si elle modifie des données en masse

> Dernière mise à jour : 2026-04-28 — `inpi:import-formalites` ajouté (stock RNE formalités, ZIP 15 Go, dirigeants/capital → bodacc_scan + companies + company_officers). Technique : getFromIndex < 80 Mo, extractTo+fgets ≥ 80 Mo. Auto-resume via progress file. ⚠️ fgets ne fonctionne pas sur ZipArchive streams, uniquement sur fichiers réguliers extraits.
