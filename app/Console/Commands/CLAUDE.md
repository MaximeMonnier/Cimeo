# CLAUDE.md — `app/Console/Commands/` : Commandes Artisan

> 20 commandes réparties en 5 catégories. Point d'entrée des pipelines de données.
> La liste complète avec exemples d'usage est dans le `CLAUDE.md` racine (section 6).

## Catalogue par catégorie

| Catégorie | Commandes |
|-----------|-----------|
| **BODACC** | `bodacc:scan` `bodacc:scan-year` `bodacc:backfill` `bodacc:fix-naf` `bodacc:enrich-sirene` `bodacc:enrich-inpi` |
| **Enrichissement** | `enrich:annuaire` `enrich:legifrance` `enrich:boamp` `enrich:geocode` `enrich:infogreffe` `opportunities:enrich` |
| **Companies** | `companies:enrich-inpi` `companies:purge` |
| **Scoring / Valuation** | `scoring:calculate` `valuation:calculate` `scores:recalculate-with-financials` `analyze:financial-patterns` |
| **Module Cessions** | `cessions:classify` |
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

**`enrich:legifrance`** et **`enrich:boamp`** — aucun appel API externe. Source = `bodacc_announcements` en base. Rapides et sans coût.

**`valuation:calculate`** — contient un `$this->confirm('Continuer ?', true)` qui retourne `false` en mode non-interactif (`--no-interaction`), annulant silencieusement la commande. Contourné avec :
```php
if ($this->input->isInteractive() && !$this->confirm('Continuer ?', true)) {
    // annulation
}
```
⚠️ **Ne jamais utiliser `$this->confirm()` dans une commande appelée par un cron** sans cette garde. En mode non-interactif, `confirm()` ignore le défaut et retourne toujours `false`. Ne pas utiliser `$this->option('no-interaction')` — ce flag natif Laravel n'est pas accessible via `option()`, utiliser `$this->input->isInteractive()` à la place.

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

> Dernière mise à jour : 2026-04-10 — Ajout piège confirm() en mode non-interactif (valuation:calculate).
