# CLAUDE.md — `app/Jobs/` : Jobs Asynchrones

> 3 jobs. Tous implémentent `ShouldQueue`. Utilisés pour les opérations longues ou bloquantes.

## Catalogue

| Job | Déclencheur | Timeout | Tries | Usage |
|-----|-------------|---------|-------|-------|
| `ProcessCsvImportJob` | `CsvImportController` | 0 (illimité) | 1 | Import CSV DataInfogreffe (100k+ lignes, streaming fgetcsv) |
| `SyncCompanyJob` | `CompanyController` | défaut | défaut | Sync SIRENE d'une entreprise à la demande |
| `ScanBodaccProceduresJob` | Cron | défaut | défaut | Scan BODACC asynchrone |

---

## Configuration queue

Le projet utilise le driver queue configuré dans `.env` (`QUEUE_CONNECTION`).

```bash
php artisan queue:work          # Lancer le worker en dev
php artisan queue:listen        # Alternative (recharge à chaque job)
php artisan queue:failed        # Lister les jobs en échec
```

⚠️ En développement local, si `QUEUE_CONNECTION=sync`, les jobs s'exécutent de façon synchrone (pas de queue réelle). Les erreurs seront immédiates et visibles.

---

## Pattern `ProcessCsvImportJob`

- `$timeout = 0` — nécessaire pour les gros fichiers
- `$tries = 1` — pas de retry (l'import est idempotent via upsert sur `(siren, date_changement, type_changement)`)
- Met à jour `CsvImport->status` : `processing` → `completed` / `failed`
- Utilise `fgetcsv()` en streaming — ne jamais charger tout le fichier en mémoire

---

## Pattern `SyncCompanyJob` — Exception handling

`SyncCompanyJob` wrape l'appel au service dans un try/catch qui logue l'erreur puis **re-throw** :

```php
public function handle(CompanySynchronizer $syncer): void
{
    try {
        $syncer->sync($this->siren);
    } catch (\Throwable $e) {
        Log::error("SyncCompanyJob: erreur sync SIREN {$this->siren}", ['exception' => $e]);
        throw $e;  // re-throw → mécanisme de retry/failed_jobs Laravel préservé
    }
}
```

Le `throw $e` est intentionnel : il permet à Laravel de gérer les retries selon `$tries` et de placer le job dans `failed_jobs` si tous les essais échouent. Ne pas avaler l'exception silencieusement.

---

## Ce que Claude NE doit PAS faire ici

- Injecter `Request` dans un Job (pas de contexte HTTP dans la queue)
- Appeler des Services qui font des appels API **sans** gérer les exceptions — toujours wraper dans try/catch + `Log::error` + re-throw
- Mettre de la logique de présentation (Inertia, response()) dans un Job

> Dernière mise à jour : 2026-04-08 — Ajout pattern exception handling sur `SyncCompanyJob` (try/catch + Log::error + re-throw). Snippet corrigé : `['exception' => $e]` au lieu de `['error' => $e->getMessage()]` pour logguer le stack trace complet.
