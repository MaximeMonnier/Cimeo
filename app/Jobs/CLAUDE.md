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

## Ce que Claude NE doit PAS faire ici

- Injecter `Request` dans un Job (pas de contexte HTTP dans la queue)
- Appeler des Services qui font des appels API sans gérer les exceptions (un job raté = retry ou `failed_jobs`)
- Mettre de la logique de présentation (Inertia, response()) dans un Job
