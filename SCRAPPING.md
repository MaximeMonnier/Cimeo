# SCRAPPING.md — Annonces de cession : état des lieux & plan d'enrichissement

> Feuille de route du **scraping des annonces de cession** (table `listings`) : ce qui est déjà
> en place, comment ajouter de nouvelles sources, et les bonnes pratiques de code à respecter.
> Complète [`VENTE.md`](VENTE.md) (feuille de route enrichissement Module Vendeur).
>
> ⚠️ Ce document concerne **uniquement** les **ventes volontaires** (annonces légales de cession de
> fonds, bourses d'entreprises). Les **plans de cession judiciaires** (entreprises en procédure) sont
> déjà couverts par le pipeline BODACC → Module Reprise, pas par le scraping.

---

## 1. Objectif

Alimenter la table `listings` avec un maximum d'**annonces de cession d'entreprises / fonds de
commerce** publiées publiquement, en y résolvant le **SIREN du cédant** pour pouvoir :
- croiser l'annonce avec les autres couches (Reprises, Vendeurs) ;
- alimenter le `ListingDetectedCriterion` (+20 pts) du scoring vendeur ;
- afficher un feed lisible (Module Vendeur → Annonces) + la couche carte d'accueil.

**Métrique au 2026-06 :** 333 annonces (100 JAL + 149 Greffe + 84 Transentreprise) / 226 SIREN résolus.
C'est **peu** — l'enjeu n°1 est d'**élargir les sources** (section 5).

---

## 2. Ce qui est déjà fait

### 2.1 Pipeline

```
Cron / CLI : listings:scrape --source=…
    │
    ▼
{Source}ScraperService.watch()      ← fetch HTTP/RSS + parse + extraction SIREN direct
    │   (JalScraperService | GreffeScraperService | RssWatcherService)
    ▼
ScrapedListingDto                   ← DTO immuable (app/DTO/Listing/) — PAS de champ siren
    │
    ▼
ListingRepository                   ← persistence partagée
    │   upsertListing()           → insert/update sur (source, external_id)
    │   upsertListingWithSiren()  → + siren (confiance 100) si trouvé dans le texte
    │   tryResolveSiren()         → fallback Annuaire Entreprises (confiance ≥ 70)
    │   updateCompanyListing()    → propage listing_* sur companies (si SIREN connu)
    ▼
table `listings`  (+ colonnes listing_* sur companies)
    │
    ▼  (cron séparé, différé)
listings:resolve-sirens             ← résout les listings sans SIREN + recalcule le score vendeur
```

### 2.2 Sources actives

| Source | Service | Portail | SIREN direct | Résolution | `listings.source` |
|--------|---------|---------|-------------|-----------|-------------------|
| **JAL** | [`JalScraperService`](app/Services/JalScraperService.php) | annonces-legales.fr (~70 JAL agrégés) | regex `"sous le numéro \d{9}"` | **~81 %** | `jal` |
| **Greffe** | [`GreffeScraperService`](app/Services/GreffeScraperService.php) | lelegaliste.fr (JAL habilité) | SIREN du cédant dans l'acte | **~97 %** | `greffe` |
| **Transentreprise** | [`RssWatcherService`](app/Services/RssWatcherService.php) | RSS CCI/CMA | ❌ (titre = secteur+région) | **0 %** | `transentreprise` |

### 2.3 Tables, DTO, Repository

- Table `listings` — migration [`2026_05_24_000001`](database/migrations/2026_05_24_000001_create_listings_table.php). Clé unique `(source, external_id)`. Colonnes utiles : `titre`, `secteur_raw` (texte brut, **pas** NAF), `commune`, `departement` (char 3, DOM-TOM), `prix_demande`, `motif_cession`, `date_publication`, `siren` (nullable), `siren_confidence`, `is_active`.
- DTO [`ScrapedListingDto`](app/DTO/Listing/ScrapedListingDto.php) — `readonly`, immuable. **Ne contient pas le SIREN** (résolu séparément côté repository).
- [`ListingRepository`](app/Repository/ListingRepository.php) — persistence **partagée** par les 3 sources. Tout nouveau scraper passe par lui (jamais de `DB::table('listings')->insert` dans un service).

### 2.4 Commandes & crons

| Commande | Fichier | Rôle | Cron |
|----------|---------|------|------|
| `listings:scrape --source=jal\|greffe\|transentreprise\|all` | [`ScrapeListingsCommand`](app/Console/Commands/ScrapeListingsCommand.php) | Scrape + insert + résolution SIREN directe | **07h00** |
| `listings:resolve-sirens --source=… --limit=200` | [`ResolveListingSirensCommand`](app/Console/Commands/ResolveListingSirensCommand.php) | Résolution **différée** des listings sans SIREN (Annuaire) + recalcul score vendeur (max 200/run) | **08h00** |
| `listings:cleanup --source=… --limit=500` | [`CleanupListingsCommand`](app/Console/Commands/CleanupListingsCommand.php) | HTTP HEAD → `is_active=false` si 404 | **dim. 09h00** |

Toutes acceptent `--dry-run`. Crons définis dans `bootstrap/app.php` (pas `routes/console.php`).

### 2.5 Résolution SIREN

[`SirenResolverService`](app/Services/SirenResolverService.php) — `resolve(nom, commune, departement): ?array` via
l'Annuaire Entreprises (`SearchByNameRequest`). Score de confiance 0–100 = **60** similarité nom
(`similar_text`) + **30** commune + **10** statut actif. Seuil de persistance **≥ 70**. Rate limit **300 ms**.

> ⚠️ L'IP prod a déjà été bannie une fois par data.gouv (Annuaire) — surveiller les 429/ban lors d'un
> gros run de résolution. Respecter strictement les 300 ms.

---

## 3. Bonnes pratiques de code (à respecter sur tout nouveau scraper)

Le modèle de référence est [`GreffeScraperService`](app/Services/GreffeScraperService.php) — le plus complet.

1. **`curl` plutôt que `file_get_contents`** — timeout fiable. Toujours : `CURLOPT_TIMEOUT=15`,
   `CURLOPT_CONNECTTIMEOUT=8`, `CURLOPT_FOLLOWLOCATION` (max 3), `CURLOPT_ENCODING='gzip, deflate'`,
   `CURLOPT_SSL_VERIFYPEER=true`.
2. **User-Agent identifiable avec contact** — `'M&A-Platform/1.0 (recherche cessions PME; contact: admin@cimeo.fr)'`.
   La transparence réduit le risque de ban et c'est correct vis-à-vis du site.
3. **Politesse réseau** — `usleep()` entre chaque requête (≥ 800 ms ; 1 s sur les sites prudents),
   `usleep(300_000)` (300 ms) entre résolutions SIREN. Jamais de rafale.
4. **Anti-boucle** — constante `MAX_PAGES` sur la pagination ; arrêt dès qu'une page liste est vide.
5. **Ne refetch pas l'existant** — tester `DB::table('listings')->where('source',…)->where('external_id',…)->exists()`
   **avant** de fetcher la page détail (économise des requêtes + du temps).
6. **Espaces insécables** — normaliser `str_replace("\xc2\xa0", ' ', $text)` **avant toute regex**.
   Sur lelegaliste.fr, l'oublier faisait passer la résolution SIREN de 97 % à **0 %**.
7. **DOM-TOM** — département depuis code postal : `97x`/`98x` → 3 caractères, sinon 2.
   Ne jamais `substr($cp, 0, 2)` aveuglément.
8. **SIREN direct > fallback** — extraire le SIREN du texte de l'annonce (confiance **100**) chaque fois
   que possible ; ne tomber sur `tryResolveSiren()` (Annuaire, confiance ≥ 70) qu'en dernier recours.
   Patterns connus : `(\d{3}[\s.]\d{3}[\s.]\d{3})\s+au\s+RCS`, `\bSIREN\s+(\d[\d\s]{6,10}\d)`,
   `sous\s+le\s+num[eé]ro\s+(\d{9})`.
9. **Persistence via `ListingRepository` uniquement** — `upsertListingWithSiren()` si SIREN trouvé,
   sinon `upsertListing()` + `tryResolveSiren()`. Jamais d'INSERT direct dans le service.
10. **Erreur par item = non bloquante** — `try/catch` autour de chaque ligne, `Log::warning` + `stats['errors']++`,
    on continue. Un 404 sur une page détail ne doit pas tuer le run.
11. **Code de sortie anti-faux-positif** — `Command::FAILURE` **seulement** si `inserted + updated == 0`
    **ET** `errors > 0` (= toutes les sources injoignables). Sinon `SUCCESS` (warning loggé). Évite que
    `monitor:cron-digest` passe en rouge sur du bruit.
12. **`set_time_limit(0)`** dans la commande (run potentiellement long).
13. **Retour `watch()` normalisé** — `['inserted' => int, 'updated' => int, 'resolved' => int, 'errors' => int]`
    pour que `ScrapeListingsCommand` agrège les totaux.

---

## 4. Ajouter une nouvelle source — recette pas à pas

1. **Investiguer le portail** (1 j) : structure des URLs liste/détail, présence d'un `external_id` stable,
   où se trouve le nom du cédant, le SIREN, la commune, le prix, le motif. Vérifier la **pagination**.
   Tester quelques pages à la main (`curl`) avant d'écrire du code.
2. **Créer `app/Services/{Nom}ScraperService.php`** sur le modèle de `GreffeScraperService` :
   `watch(bool $dryRun): array`, méthodes privées `fetchPage`/`parseListPage`/`fetchDetail`/`parseDetailPage`,
   extraction SIREN/prix/motif/activité/commune/département par regex (réutiliser les patterns existants).
3. **Mapper vers `ScrapedListingDto`** (mêmes champs que les autres sources, `source: '{nom}'`).
4. **Brancher la commande** : ajouter `'{nom}'` à `$validSources` + un bloc `if` dans
   [`ScrapeListingsCommand::handle()`](app/Console/Commands/ScrapeListingsCommand.php) (injection du service).
5. **Étendre `--source`** aussi dans `listings:resolve-sirens` et `listings:cleanup`.
6. **`tryResolveSiren()`** : si le titre = nom réel du cédant, l'ajouter à la liste `in_array($dto->source, ['jal','greffe',…])`
   de [`ListingRepository::tryResolveSiren()`](app/Repository/ListingRepository.php) (sinon il utilisera `secteur_raw`).
7. **Tester en `--dry-run`** d'abord, vérifier le taux de résolution SIREN sur un échantillon.
8. **Front** (`Annonces.tsx` Module Vendeur) : ajouter le badge source + la pill de filtre `sub_source`.
9. **Cron** : `listings:scrape --source=all` couvre automatiquement la nouvelle source.
10. **Doc** : mettre à jour `app/Services/CLAUDE.md` (§ scrapers), `app/Console/Commands/CLAUDE.md`,
    le `CLAUDE.md` racine (métriques) et **ce fichier** (sections 2.2 + 5).

---

## 5. Sources candidates à intégrer (backlog priorisé)

> ⚠️ **Vérifier les CGU de chaque portail avant tout scraping.** Les annonces légales JAL/Greffe sont
> des **publications légales obligatoires** (art. L141-12 du Code de commerce) → données publiques, statut
> clair. Les **marketplaces privées** ont des CGU qui interdisent souvent l'extraction automatisée — à
> traiter au cas par cas (et idéalement via API/partenariat plutôt que scraping). Transentreprise = **usage
> personnel uniquement** (déjà documenté).

| Source | Type | Volume estimé | SIREN dispo ? | Risque CGU | Priorité |
|--------|------|--------------|---------------|-----------|----------|
| **+ de JAL** (autres journaux habilités régionaux) | Annonce légale | moyen | oui (texte acte) | ✅ faible (publication légale) | **Haute** |
| **CRA** (cra-asso.fr — Cédants & Repreneurs d'Affaires) | Bourse d'opportunités | moyen | rare | ⚠️ à vérifier | Moyenne |
| **Fusacq** | Marketplace M&A | élevé | non (anonymisé) | 🔴 CGU strictes | Basse |
| **Bpifrance — Bourse de la transmission** | Annuaire public | moyen | partiel | ⚠️ à vérifier | Moyenne |
| **Place des Commerces / Cession-commerce** | Marketplace fonds | moyen | non | ⚠️ à vérifier | Basse |
| **Leboncoin — rubrique fonds de commerce** | Petites annonces | élevé | non | 🔴 anti-bot | Basse |

**Réalisme attendu** : même en intégrant agressivement, on plafonnerait à **quelques milliers** d'annonces
actives (le marché des entreprises listées à la vente n'est pas massif, et beaucoup passe par des brokers
hors-ligne). C'est normal : une annonce de vente volontaire est un signal **rare et à forte intention** —
moins nombreux mais plus « chaud » que les signaux pré-cession. **Le gain se mesure en qualité de signal,
pas en volume cartographique.**

---

## 6. Points de vigilance

- **CGU / légal** — section 5. Les JAL/Greffe sont sûrs ; les marketplaces privées non.
- **Maintenance** — un scraper casse dès que le site change de HTML. Surveiller via le code de sortie de
  `listings:scrape` (déjà branché sur `monitor:cron-digest`) ; un passage soudain à 0 annonce = parsing cassé.
- **Ban IP Annuaire** — la résolution SIREN tape data.gouv (300 ms/appel). L'IP prod a déjà été bannie une
  fois. Plafonner les runs (`--limit`), surveiller les 429.
- **Déduplication** — un même cédant peut apparaître sur plusieurs sources. `getListings()` dédoublonne déjà
  par SIREN (priorité Greffe > JAL > Transentreprise). Une nouvelle source s'insère dans cet ordre de priorité.

---

## 7. Liens

- [`VENTE.md`](VENTE.md) — feuille de route enrichissement Module Vendeur (englobe le scraping listings).
- `app/Services/CLAUDE.md` §11–14 — doc détaillée des 3 scrapers existants.
- `app/Console/Commands/CLAUDE.md` — `listings:scrape` / `resolve-sirens` / `cleanup`.

> Dernière mise à jour : 2026-06-07 — Création. État des lieux des 3 sources (JAL/Greffe/Transentreprise),
> pipeline complet, 13 bonnes pratiques de code, recette d'ajout de source, backlog priorisé des portails candidats.
