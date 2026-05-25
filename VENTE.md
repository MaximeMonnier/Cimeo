# VENTE.md — Module Vendeur : Enrichissement et Veille Cession

> Plan d'enrichissement du Module Vendeur (~200k entreprises avec signaux pré-cession volontaire).
> Trois niveaux complémentaires : signaux prédictifs, annonces officielles PME, veille grandes opérations.
> À mettre à jour au fur et à mesure des intégrations.
>
> ⚠️ Ce fichier couvre uniquement le **Module Vendeur** (184 583 SIRENs avec signaux pré-cession volontaire).
> Pour le Module Reprise (47k entreprises en procédure judiciaire) → voir [`REPRISE.md`](REPRISE.md).

---

## Vision du module

Le Module Vendeur surveille **184 583 SIRENs distincts** ayant émis des signaux de modification BODACC (direction, capital, siège) dans les 24 derniers mois (177 849 scores calculés). L'objectif est de détecter les cessions volontaires **avant** qu'elles soient officielles, et de compléter avec de vraies annonces légales et une veille presse M&A.

```
┌─────────────────────────────────────────────────────────────────┐
│                    MODULE VEILLE CESSION                         │
├───────────────────┬──────────────────────┬──────────────────────┤
│  SIGNAUX FAIBLES  │  ANNONCES OFFICIELLES │  GRANDES OPÉRATIONS  │
│  (prédictif)      │  (PME explicite)      │  (veille presse)     │
├───────────────────┼──────────────────────┼──────────────────────┤
│ Module Vendeur ✅  │ JAL cessions ✅       │ RSS presse ✅         │
│ DilaConnector ❌  │ Greffes ✅            │ NLP Claude ✅ (Haiku) │
│ RNCS retard ✅    │ BODACC plans ✅       │                      │
│ Nantissements ❌  │ Transentreprise ✅    │                      │
├───────────────────┼──────────────────────┼──────────────────────┤
│ Horizon : 12–24m  │ Horizon : 0–6m       │ Horizon : 0          │
│ avant cession     │ avant/pendant        │ (rétrospectif J-0)   │
│ SIREN natif 100%  │ SIREN 60–95%         │ SIREN 40–50%         │
│ Fiabilité : ★★★★★ │ Fiabilité : ★★★★     │ Fiabilité : ★★★      │
└───────────────────┴──────────────────────┴──────────────────────┘
```

**Interface utilisateur cible — 3 onglets sur une même page :**

- **"Signaux"** — PMEs qui accumulent des signaux pré-cession. Score probabilité, type de signaux, horizon estimé.
- **"Annonces officielles"** — Feed chronologique des cessions JAL + BODACC. Filtres département/secteur/prix.
- **"Grandes opérations"** — Veille presse M&A du jour. Titre, source, montant, lien article.

---

## Statut global

| Niveau | Description | Statut | Fiabilité |
|--------|-------------|--------|-----------|
| 1a | Signaux prédictifs BODACC passifs | ✅ Opérationnel (Module Vendeur + RetardDepotCriterion + DissolutionAmiableCriterion) | ★★★★★ |
| 1b | Signaux intentionnels explicites (CCI/Transentreprise ✅ — JO DILA ❌ impasse confirmée) | ✅ Opérationnel (ListingDetectedCriterion — JAL + Greffe → 226 SIRENs boostés) | ★★★★★ |
| 2 | Annonces officielles PME (BODACC plans ✅ — JAL ✅ — Greffes ✅) | ✅ Opérationnel | ★★★★ |
| 3 | Veille grandes opérations (RSS presse) | ✅ Opérationnel (La Tribune + Challenges — 70 articles) | ★★★ |

---

## Étape 1 — Signaux prédictifs (compléter ce qui est en place)

> **Objectif :** Module signaux opérationnel à 100%. Détecter les entreprises susceptibles de vendre 12–24 mois à l'avance.
> **Horizon :** Semaines 1–2

### 1.1 DilaConnector JO (Journal Officiel)
**Statut : ❌ IMPASSE CONFIRMÉE (2026-05-25) — remplacée par 1.1a + 1.1b ci-dessous**

**Investigation menée (2026-05-25) :**
- `fond: 'JORF'` via l'API Legifrance/PISTE fonctionne mais retourne **uniquement des textes gouvernementaux** (DECRET, ARRETE ministériel). Les AGE et dissolutions de PME ne sont **jamais** dans le JORF.
- `fond: 'BODACC'` via Legifrance → **HTTP 400** (fond invalide dans cette API — le BODACC est sur `bodacc-datadila.opendatasoft.com`, notre `BodaccConnector` l'utilise déjà).
- Les AGE de PME sont publiées en **JAL** (déjà couvert par `JalScraperService`) puis au BODACC (déjà couvert par le scanner).
- Les dissolutions amiables apparaissent dans le BODACC-B comme `modification` avec `modificationsgenerales: "dissolution"` — **49 211 enregistrements** de ce type dans la base.

**Alternative implémentée : deux nouveaux critères du VendeurScorer**

---

### 1.1a Boucle de feedback listings → vendeur_score (`ListingDetectedCriterion`)
**Statut : ✅ Implémenté (2026-05-25)**

Un SIREN dans `listings` (JAL ou Greffe) est une **confirmation explicite de mise en vente** — signal le plus fort possible.

**Ce qui a été fait :**
- [x] `ListingDetectedCriterion` créé (`app/Services/Scoring/Criteria/Vendeur/`) — 7e critère, max 20 pts
  - Source officielle JAL/Greffe, confiance ≥ 70% → 20 pts
  - Autre source → 10 pts
  - Priorité : `greffe` > `jal` > autres, puis confiance descendante
- [x] `VendeurScorer` mis à jour — `ListingDetectedCriterion` injecté (total max : 147 pts, score normalisé sur 100)
- [x] `VendeurRepository::getVendeurDetail()` mis à jour — méthode `getListingDetected()` retourne source, titre, date, prix, url
- [x] `VendeurDetail.tsx` — badge rouge "Annonce de cession (JAL/Greffe)" cliquable (lien vers l'annonce originale)
- [x] `vendeur:calculate-scores --force` relancé sur tous les scores

**Impact mesuré :** ~226 SIRENs boostés (JAL 81 + Greffe 145)

---

### 1.1b Détection dissolution amiable BODACC (`DissolutionAmiableCriterion`)
**Statut : ✅ Implémenté (2026-05-25)**

Détecte les entreprises ayant publié une dissolution amiable dans les modifications BODACC — signal fort de liquidation volontaire avec actifs potentiellement cessibles.

**Ce qui a été fait :**
- [x] `DissolutionAmiableCriterion` créé (`app/Services/Scoring/Criteria/Vendeur/`) — 8e critère, max 12 pts
  - Détecte `modification` avec `bodacc_raw LIKE '%dissolution%'` ou `'%liquidation amiable%'` dans les 36 derniers mois
  - Extrait le libellé exact depuis `bodacc_raw.fields.modificationsgenerales.descriptif` (double décodage JSON)
  - Toujours 12 pts si signal présent (signal binaire — soit la dissolution est déclarée, soit non)
- [x] `VendeurScorer` mis à jour — `DissolutionAmiableCriterion` injecté
- [x] `VendeurRepository::getDissolutionDetail()` — retourne `{date_publication, descriptif}|null` (remplace `checkHasDissolution(): bool`)
- [x] `VendeurDetail.tsx` — badge orange "Dissolution amiable déclarée" + card orange dédiée avec date et motif
- [x] `vendeur:calculate-scores --force` relancé sur tous les scores

**Couverture mesurée :** 49 211 enregistrements `modification` contenant des mots-clés dissolution dans la base (mai 2026)

---

### 1.5 VendeurDetail — Fiche enrichie et boutons d'enrichissement
**Statut : ✅ Implémenté (2026-05-25)**

Amélioration complète de la fiche détail vendeur pour afficher toutes les nouvelles données et permettre l'enrichissement à la demande.

**Cards affichées conditionnellement :**
- [x] **Card "Annonce de cession officielle"** (rouge) — si `listing_detected` non null : titre, source (JAL/Greffe), date, prix demandé, confiance SIREN, bouton "Voir l'annonce originale"
- [x] **Card "Dissolution amiable déclarée"** (orange) — si `dissolution_detail` non null : date BODACC, motif extrait (`bodacc_raw.fields.modificationsgenerales.descriptif`), note explicative
- [x] **Card "Données financières"** — si `financial_history.length > 0` : CA + résultat net dernier exercice en grand format, flèche tendance % vs année précédente, historique compact 2 années antérieures, source (INPI / DataInfogreffe). **50k entreprises vendeurs concernées.**

**Nouveaux boutons d'enrichissement (4 total, contre 2 avant) :**

| Bouton | Route | Service | Indicateur |
|--------|-------|---------|-----------|
| Annuaire | `/enrich/annuaire` | AnnuaireEntreprisesService | ville connue |
| INPI | `/enrich/inpi` | InpiEnrichmentService | `inpi_enriched_at` non null |
| **Infogreffe** | `/enrich/infogreffe` | InfogreffeService | source `'infogreffe'` dans `financial_history` |
| **Recalcul score** | `/recalculate-score` | VendeurScorer | toujours actif |

- [x] `VendeurEnrichmentController::enrichVendeurInfogreffe()` — auto-crée company si absente, appelle `InfogreffeService::enrichCompany()`. Alimente directement la card "Données financières".
- [x] `VendeurEnrichmentController::recalculateVendeurScore()` — recharge données fraîches depuis `bodacc_scan`, appelle `VendeurScorer::score()`, persiste dans `vendeur_scores` via `updateOrInsert`.
- [x] 2 nouvelles routes POST ajoutées dans `module_vendeur.php`

**Section "Vérification manuelle" (bas de page, si `listing_detected` est null) :**
- [x] 4 liens externes : annonces-legales.fr (nom), lelegaliste.fr (nom), BODACC (SIREN), Transentreprise (nom)
- [x] N'apparaît que si aucune annonce officielle n'est déjà détectée (pas de doublon)

**Connexion bidirectionnelle Annonces ↔ VendeurDetail (existait déjà) :**
- `Annonces.tsx` → ligne cliquable → `/module-vendeur/vendeurs/{siren}` (lignes 426 + 514)
- `VendeurDetail.tsx` → card rouge → lien "Voir l'annonce originale" (URL source JAL/Greffe)

**Backend — `VendeurRepository::getVendeurDetail()` étendu :**
- `dissolution_detail` : `getDissolutionDetail()` retourne `{date_publication, descriptif}|null` (double décodage JSON pour `modificationsgenerales`)
- `financial_history` : `getFinancialHistory(?int $companyId)` retourne 3 derniers exercices `[{fiscal_year, revenue, profit, source}]` depuis `financial_data`

**Sources :**
- API PISTE (investigation) : https://api.piste.gouv.fr — `fond: 'JORF'` uniquement pour textes réglementaires
- Documentation DilaConnector : `app/Http/Integrations/Dila/DilaConnector.php`

---

### 1.2 RNCS — Retard de dépôt de comptes
**Statut : ✅ Implémenté (2026-05-22)**
**Source utilisée : `financial_data` (déjà importée — INPI Open Data + DataInfogreffe)**

Pas d'import CSV supplémentaire nécessaire : les 52 840 enregistrements de `financial_data` (sources `inpi` + `datainfogreffe`, exercices 2012–2025) permettent de calculer le retard directement. 7 712 entreprises ont leur dernier exercice connu avant 2023.

**Ce qui a été fait :**
- [x] `RetardDepotCriterion` créé (`app/Services/Scoring/Criteria/Vendeur/RetardDepotCriterion.php`) — 6e critère du `VendeurScorer`, max 15 pts
  - Retard ≥ 24 mois → +15 pts / ≥ 18 mois → +10 pts / ≥ 12 mois → +5 pts / à jour → 0 pt
  - Requête `MAX(fiscal_year)` sur `financial_data` via `company_id`
- [x] `VendeurScorer` mis à jour — `RetardDepotCriterion` injecté (total max : 115 pts, score normalisé sur 100)
- [x] `CalculateVendeurScoresCommand` mis à jour — `MAX(c.id) AS company_id` ajouté via LEFT JOIN companies
- [x] `VendeurRepository::getVendeurDetail()` mis à jour — LEFT JOIN `financial_data` + `dernier_exercice` retourné
- [x] `VendeurDetail.tsx` mis à jour — champ "Dernier exercice connu" + badge ambre "Retard comptable (N+ ans)" si délai ≥ 2 ans

---

### 1.3 Transentreprise — Annonces RSS CCI/CMA
**Statut : ✅ Implémenté (2026-05-24)**
**Source : Transentreprise (portail national CCI/CMA — remplace bourse-opportunites.cci.fr défunt)**

⚠️ **`bourse-opportunites.cci.fr` est mort** (ERR_NAME_NOT_RESOLVED). Transentreprise est le portail de remplacement national qui agrège les annonces CCI/CMA. Il expose un flux RSS public (`https://www.transentreprise.com/rss/offre`). **CGU : usage strictement personnel et privé** — pas de redistribution commerciale.

**Ce qui a été fait :**
- [x] `SirenResolverService` créé — rapprochement nom + département → SIREN via Annuaire Entreprises, score de confiance 0–100, seuil ≥ 70
- [x] `SearchByNameRequest` ajoutée dans `AnnuaireEntreprises` integration
- [x] `ScrapedListingDto` créé (`app/DTO/Listing/ScrapedListingDto.php`)
- [x] `RssWatcherService` créé — fetch flux RSS, parse XML, extraction URL/description, upsert dans `listings`
- [x] Table `listings` créée (migration `2026_05_24_000001`) + colonnes `listing_*` sur `companies` (migration `2026_05_24_000002`)
- [x] Commande `listings:scrape --source=all --dry-run` créée
- [x] Cron quotidien à **07h00** dans `bootstrap/app.php`
- [x] Toggle BODACC / Transentreprise RSS dans `Annonces.tsx` — toggle tabs, `ListingCard`, filtre département
- [x] `VendeurRepository::getListings()` + `getListingsDepartements()` ajoutés
- [x] CGU Transentreprise mentionnée dans `Guide.tsx` (bandeau amber)
- [x] **84 annonces importées** — 48 départements couverts, 0 SIREN résolu (limitation : le titre RSS contient le secteur + département, pas le nom de l'entreprise)

**Limitation connue — résolution SIREN à 0% :**
Le flux RSS Transentreprise expose le secteur d'activité + la région dans le titre (ex : "MENUISERIE / AGENCEMENT - ALPES DE HAUTE PROVENCE"), pas le nom de l'entreprise. `SirenResolverService` ne peut pas résoudre un secteur en SIREN. La commune est aussi systématiquement absente des descriptions. Le SIREN sera résolu uniquement si Transentreprise enrichit ses annonces avec le nom réel — peu probable. Chaque annonce affiche un lien "Voir l'annonce originale" vers Transentreprise.

**Ce qui reste à faire — intentionnellement reporté en dernier :**
- [ ] Bonus `vendeur_score` si le SIREN d'un vendeur potentiel est trouvé dans `listings` (cross-check via `listing_detected_at`) — **voir section 4 : à implémenter après toutes les sources**

---

### 1.4 Vérifier extraction BODACC plans de cession
**Statut : ✅ Implémenté (2026-05-22)**

Les plans de cession sont dans `bodacc_announcements.content` (LIKE `%plan de cession%`) — ~486 annonces en base. `type_annonce` dans `bodacc_scan` ne contient pas de valeur dédiée (seulement `modification`, `cession_fonds`, `radiation`).

**Ce qui a été fait :**
- [x] Page `Annonces.tsx` créée (`/module-vendeur/annonces`) — feed paginé en cards (grille 3 colonnes), filtres recherche/département/famille, badge procédure coloré, score cession si SIREN résolu, CTA "Voir la fiche vendeur"
- [x] `VendeurRepository::getAnnonces()` + `getAnnoncesDepartements()` ajoutés
- [x] `VendeurController::annonces()` ajouté
- [x] Badge "Repreneur recherché" (vert) ajouté dans `VendeurDetail.tsx` si plan de cession BODACC détecté
- [x] `VendeurRepository::checkHasPlanCession()` + `has_plan_cession` dans `getVendeurDetail()`
- [x] Route `GET /module-vendeur/annonces` + entrée sidebar avec séparateur visuel

---

## Étape 2 — Annonces officielles PME (nouveau)

> **Objectif :** Feed d'annonces légales de cession. PMEs en vente explicitement, avec prix et secteur.
> **Horizon :** Semaines 3–4

### 2.1 JAL — Journaux d'Annonces Légales
**Statut : ✅ Implémenté (2026-05-24)**
**Source : annonces-legales.fr (~70 JAL agrégés, données de droit public)**

En France, toute cession de fonds de commerce doit être publiée dans un JAL **avant** la transaction — obligation légale. Ces données sont de droit public (librement réutilisables selon le Conseil d'État).

**Résultats mesurés (2026-05-24) :**

| Métrique | Valeur |
|---|---|
| Annonces JAL importées | **100** (types cession-de-fonds + dissolution-amiable) |
| SIREN extraits directement du texte | **68** (confiance 100%) |
| SIREN résolus via Annuaire Entreprises | **13** (confiance 70%) |
| **Taux de résolution total** | **81%** |
| Annonces Transentreprise (existantes) | 84 |
| **Total table `listings`** | **184** |

Le texte JAL contient systématiquement le SIREN : `"immatriculée au RCS de PARIS sous le numéro 843674185"` → regex directe, aucun quota API utilisé pour 68% des annonces.

**Ce qui a été fait :**
- [x] `ListingRepository` créé — persistence partagée entre JAL et Transentreprise (`upsertListing`, `tryResolveSiren`, `markInactive`, `getUnresolved`, `getActiveUrls`)
- [x] `JalScraperService` créé — scraping HTML annonces-legales.fr, extraction SIREN directe par regex + fallback Annuaire Entreprises
- [x] `RssWatcherService` refactorisé — injecte `ListingRepository` (suppression méthodes doublonnées)
- [x] `ScrapeListingsCommand` étendu — `--source=jal|transentreprise|all`
- [x] `listings:resolve-sirens` créé — résolution différée des listings sans SIREN (cron quotidien 08h00)
- [x] `listings:cleanup` créé — vérification HTTP 404 des URLs actives (cron hebdomadaire dim. 09h00)
- [x] `VendeurRepository::getListings()` — filtre `sub_source` + colonne `source` dans SELECT
- [x] `VendeurController::annonces()` — source `annonces-legales` (remplace `transentreprise`)
- [x] `Annonces.tsx` — onglet "Annonces légales" (JAL + Transentreprise combinés), badge source dynamique (bleu JAL / vert Transentreprise), pills filtre sous-source (Toutes / JAL / Transentreprise)
- [x] `bootstrap/app.php` — +2 crons : `listings:resolve-sirens` (08h00) + `listings:cleanup` (dim. 09h00)
- [x] `Guide.tsx` + `AdminStatusService` + `CLAUDE.md` mis à jour

---

### 2.2 Greffes des tribunaux de commerce
**Statut : ✅ Implémenté (2026-05-25)**
**Source retenue : lelegaliste.fr** (JAL habilité par l'État — `annonces.greffes-business.fr` n'existe pas)

**Investigation préalable (2026-05-25) :**
- `annonces.greffes-business.fr` : domaine inexistant (DNS NXDOMAIN, introuvable sur Google)
- `cessiongreffe.com` : authentification requise pour voir les détails — inutilisable
- `infogreffe.fr` : HTTP 403 sur les endpoints d'annonces
- **`lelegaliste.fr`** ✅ : JAL habilité, HTML statique, SIREN du cédant directement dans le texte, prix, commune, pagination simple (`/annonces-publiees/cession-de-fonds-de-commerce/2`)

**Résultats mesurés (2026-05-25) :**

| Métrique | Valeur |
|---|---|
| Annonces Greffe importées | **149** (type `cession-de-fonds-de-commerce`) |
| SIREN extraits directement du texte | **145** (97%) |
| SIREN résolus via Annuaire Entreprises | 0 (fallback non nécessaire à 97%) |
| **Taux de résolution total** | **97%** |
| **Total table `listings`** après import | **333** (JAL 100 + Greffe 149 + Transentreprise 84) |

- Source : `lelegaliste.fr` — actes de cession de fonds de commerce (type `dissolution-amiable` supprimé — URL 404 sur ce site)
- Deux formats SIREN extraits : `"900 824 178 au RCS de PARIS"` (société) et `"SIREN 927 946 145"` (EI)
- Fix clé : normalisation `\xc2\xa0` (espaces insécables) avant les regex — sans ce fix, 0% résolution

**Ce qui a été fait :**
- [x] `GreffeScraperService` créé — scraping HTML lelegaliste.fr, extraction SIREN cédant par regex, fallback `SirenResolverService`
- [x] `ScrapeListingsCommand` étendu — `--source=greffe` ajouté (`--source=all` inclut automatiquement Greffe)
- [x] `ListingRepository::tryResolveSiren()` — étendu : `in_array(['jal', 'greffe'])` → utilise le titre comme nom (cédant, pas secteur)
- [x] `VendeurController::annonces()` — `'greffe'` ajouté dans la validation de `sub_source`
- [x] `Annonces.tsx` — badge violet "Greffe" dans `SOURCE_BADGE` + pill filtre (après JAL, avant Transentreprise)
- [x] `AdminStatusService` — description cron `listings:scrape` mise à jour
- [x] `bootstrap/app.php` — aucun changement (cron `--source=all` couvre automatiquement Greffe)

---

## Étape 3 — Veille grandes opérations (RSS presse)

> **Objectif :** Feed de veille M&A des ETI et grandes PME via presse économique.
> **Horizon :** Semaine 4–5
> **Note :** Données indicatives, pas de SIREN garanti. C'est de la veille marché, pas de la donnée.

### 3.1 Flux RSS presse économique
**Statut : ❌ À construire**
**Effort : faible — RSS est public et légal, NLP basique suffisant**

Les flux RSS sont conçus pour être consommés par des machines. Aucune CGU ne les interdit — contrairement au scraping d'articles complets.

**Flux RSS à intégrer :**

| Source | URL RSS | Segment couvert |
|--------|---------|----------------|
| Les Échos | https://www.lesechos.fr/rss/rss_finance.xml | ETI, grandes PME, deals >10M€ |
| La Tribune | https://www.latribune.fr/rss/rubriques/entreprises.html | Idem |
| BFM Business | https://bfmbusiness.bfmtv.com/rss/info/ | Deals, acquisitions |
| L'Usine Nouvelle | https://www.usinenouvelle.com/rss | Industrie, manufacturing |
| Challenges | https://www.challenges.fr/rss.xml | PME, entrepreneurs |

**Ce qu'on extrait d'un flux RSS (titre + résumé — toujours disponibles) :**
- Noms des entreprises citées
- Montant de la transaction si mentionné ("pour X millions d'euros")
- Type d'opération (acquisition, fusion, cession, rachat)
- Date et source de l'article

**Architecture :**

```
Cron quotidien (07h00)
    ↓
RssWatcherService.php
    → Fetch RSS des sources configurées
    → Parse titre + résumé (pas le corps de l'article)
    ↓
MaNewsExtractor.php (via API Claude — Haiku 4.5)
    → Prompt structuré : "Extrais de ce titre/résumé les entités M&A"
    → Retourne JSON : { type_operation, montant_euros, acheteur, cible, ville }
    → Coût : ~0.001€/article (Haiku 4.5) — soit <1€/mois pour 1000 articles
    → Remplace le NLP regex fragile par une extraction fiable en 30 lignes SDK
    ↓
SirenResolverService.php
    → Tente matching nom cible → SIREN (Annuaire Entreprises)
    → Confiance souvent < 70% sur ce niveau — conservé sans SIREN si nécessaire
    ↓
Table `ma_news`
    → Affiché dans onglet "Grandes opérations" avec lien vers article original
```

> **Pourquoi l'API Claude plutôt que du regex :**
> L'extraction d'entités nommées depuis du texte journalistique est un problème de NLP difficile. "Schneider Electric reprend la lyonnaise Voltalia pour 45M€" → regex ne peut pas distinguer l'acheteur du cédant, ni parser toutes les formulations de montants. Un appel Haiku résout ça en une seule ligne de prompt, pour un coût négligeable. Implémenter `MaNewsExtractor` comme un wrapper du SDK Anthropic (`claude-haiku-4-5`) avec un prompt JSON structuré.

**Nouvelle table `ma_news` :**

```sql
CREATE TABLE ma_news (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source          VARCHAR(50) NOT NULL,       -- 'lesechos', 'latribune', 'bfm'...
    titre           VARCHAR(500) NOT NULL,
    resume          TEXT,
    url             TEXT NOT NULL,
    date_publication DATE NOT NULL,
    montant_euros   BIGINT NULL,                -- null si non mentionné
    type_operation  VARCHAR(50) NULL,           -- 'acquisition', 'fusion', 'cession'...
    entreprises_raw TEXT NULL,                  -- noms extraits (JSON)
    siren           CHAR(9) NULL,               -- null si non résolu
    siren_confidence TINYINT NULL,
    fetched_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_source_url (source, url(255)),
    INDEX idx_date (date_publication),
    INDEX idx_siren (siren)
);
```

**Plan d'action :**
- [ ] Créer migration `create_ma_news_table`
- [ ] Créer `RssWatcherService` — fetch + parse les flux RSS configurés
- [ ] Créer `MaNewsExtractor` — wrapper SDK Anthropic (Haiku 4.5), prompt JSON structuré, extraction type/montant/entités
- [ ] Réutiliser `SirenResolverService` (déjà créé à l'étape 2.1)
- [ ] Créer commande `ma:watch-rss` — `--dry-run`, `--source=lesechos|all`
- [ ] Cron quotidien à 07h00
- [ ] Onglet "Grandes opérations" dans l'interface — feed trié par date, filtre source/montant

---

## Ordre d'implémentation récapitulatif

```
✅ Semaine 1   →  1.4 BODACC plans de cession — page Annonces + badge VendeurDetail (2026-05-22)
                  1.2 RNCS retard dépôt — RetardDepotCriterion + dernier_exercice VendeurDetail (2026-05-22)
                  Résultat : signaux prédictifs passifs opérationnels + feed plans de cession en ligne

✅ Semaine 2   →  1.3 Transentreprise RSS — table listings + SirenResolverService + toggle Annonces.tsx (2026-05-24)
                  Résultat : 84 annonces Transentreprise visibles dans la page Annonces (onglet dédié)
                  Limitation : titre RSS = secteur/région, pas nom entreprise → 0% SIREN résolu

✅ Semaine 2   →  2.1 JAL annonces légales — JalScraperService sur annonces-legales.fr (2026-05-24)
                  Résultat : 100 annonces JAL, 81 SIREN résolus (81%), lien fiche vendeur actif

✅ 2026-05-25 →  2.2 Greffes tribunaux de commerce — `GreffeScraperService` (lelegaliste.fr)
                  Source : actes officiels des greffes (obligation légale RCS — données publiques)
                  149 annonces importées, 145 SIREN résolus (97%) — Fix clé : normalisation \xc2\xa0
                  Total listings : 333 (JAL 100 + Greffe 149 + Transentreprise 84)

✅ 2026-05-25 →  1.1 DilaConnector JO → IMPASSE confirmée (JORF = textes gouvernementaux uniquement)
                  Alternative 1.1a : `ListingDetectedCriterion` (+20 pts JAL/Greffe) — 226 SIRENs boostés
                  Alternative 1.1b : `DissolutionAmiableCriterion` (+12 pts bodacc_raw dissolution) — 49k records
                  VendeurScorer : 6 → 8 critères, total max 115 → 147 pts (normalisé sur 100)

Semaine 4     →  3.1 RSS presse économique (RssWatcherService étendu + MaNewsExtractor Claude API)
                  Résultat : page Presse M&A opérationnelle — SIRENs résolus à 40–50%
                  Alimente listings → prépare la boucle de feedback

En dernier    →  4. Boucle de feedback listings → vendeur_score   ⬅ intentionnellement reporté
                  Toutes les sources (JAL ✅ + Greffes + JO DILA + RSS presse) sont dans `listings`
                  Un seul critère `ListingDetectedCriterion` déclenche le bonus sur l'ensemble des sources
                  Impact maximum : au lieu de booster ~80 vendeurs (JAL seul), on en booste 300–500+

En parallèle  →  Nantissements INPI + ESANE + ICPE → voir REPRISE.md (Module Reprise)
```

---

## Étape 4 — Boucle de feedback listings → vendeur_score (✅ anticipée via 1.1a — 2026-05-25)

> **Objectif :** Booster le `vendeur_score` des entreprises dont le SIREN est confirmé dans `listings`.
> **Pourquoi en dernier :** La boucle lit la table `listings` sans distinction de source. Plus on attend,
> plus de SIRENs sont présents (JAL ✅ + Greffes + JO DILA + RSS presse) → impact maximum en une seule activation.
> **Effort : 2–3h — critère simple, infra déjà en place.**

### Logique

Un SIREN dans `listings` est une **confirmation explicite de mise en vente**. C'est le signal le plus fort possible — bien au-dessus d'un simple signal BODACC. Il mérite un bonus élevé dans le scoring.

| Situation | Bonus proposé |
|-----------|--------------|
| SIREN dans `listings`, source JAL ou Greffe (fiabilité 100%) | +20 pts |
| SIREN dans `listings`, source RSS presse (fiabilité 40–50%) | +10 pts |
| SIREN dans `listings`, source Transentreprise (SIREN non résolu) | 0 pt — pas de bonus sans SIREN |

### Plan d'action

- [x] `ListingDetectedCriterion` créé (7e critère, max 20 pts) — implémenté en 1.1a (2026-05-25)
- [x] `DissolutionAmiableCriterion` créé (8e critère, max 12 pts) — implémenté en 1.1b (2026-05-25)
- [x] `VendeurScorer` : 6 → 8 critères, total max 147 pts (normalisé sur 100)
- [x] `VendeurRepository::getVendeurDetail()` — `getListingDetected()` + `getDissolutionDetail()`
- [x] `VendeurDetail.tsx` — badge rouge "Annonce de cession (JAL/Greffe)" + badge orange "Dissolution amiable déclarée"
- [x] `vendeur:calculate-scores --force` relancé (2026-05-25)

### Impact attendu selon les sources intégrées avant activation

| Sources intégrées avant activation | SIRENs dans listings | Vendeurs boostés estimés |
|-------------------------------------|----------------------|--------------------------|
| JAL seul (déjà fait) | ~80 | ~80 |
| + Greffes | ~200–300 | ~200–300 |
| + JO DILA | ~300–500 | ~300–500 |
| + RSS presse | ~400–600 | ~400–600 |

> **Conclusion :** Activer ce critère après JAL seul = 80 vendeurs boostés. Attendre toutes les sources = 400–600 vendeurs boostés pour le même effort d'implémentation.

---

## Ce qui ne sera jamais parfait (accepter les limites)

| Limitation | Niveau concerné | Impact |
|-----------|----------------|--------|
| SIREN non résolu (30–40% des JAL) | Niveau 2 | Annonces affichées sans lien fiche entreprise |
| Articles presse en délai (deal souvent signé) | Niveau 3 | Veille rétrospective, pas prédictive |
| Grandes PME anonymes dans presse | Niveau 3 | Matching SIREN à 40–50% seulement |
| JAL parfois incomplètes (prix confidentiel) | Niveau 2 | Affiché sans prix — normal |

---

## Ce qui n'est PAS dans ce module

- Scraping de **Fusacq, CessionPME** — risque légal, CGU, données anonymisées. Approche non retenue.
- Transentreprise : flux **RSS public** intégré (usage personnel uniquement — pas de redistribution commerciale per CGU). Scraping HTML de Transentreprise reste exclu.
- Nantissements, ESANE, ICPE — appartiennent au Module Reprise (valorisation). Voir [`REPRISE.md`](REPRISE.md).
- Données Pappers (bilans complets) — payant, voir `config/services.php`.
- Marques & Brevets INPI — abandonné (<5% des PMEs concernées).

---

*Créé le 2026-05-22 — Plan initial basé sur l'analyse des sources officielles françaises disponibles.*
*2026-05-22 (v2) — Périmètre clarifié : Module Vendeur uniquement (~200k entreprises signaux). Nantissements + ESANE + ICPE déplacés vers `REPRISE.md` (Module Reprise). Références SCRAPPER.md et ENRICHISSEMENT.md supprimées.*
*2026-05-22 (v3) — CCI Bourses d'opportunités ajoutée en 1.3 (signal intentionnel explicite ★★★★★ — portail national bourse-opportunites.cci.fr). DilaConnector : avertissement sur les endpoints JO vs Legifrance ajouté. MaNewsExtractor : NLP regex remplacé par API Claude (Haiku 4.5, ~0.001€/article). Boucle de feedback cross-module ajoutée (recalcul vendeur_score si SIREN trouvé en JAL/CCI). Statut global : niveau 1 séparé en 1a (signaux passifs) et 1b (signaux intentionnels). Ordre d'implémentation mis à jour.*
*2026-05-22 (v4) — 1.2 implémenté : `RetardDepotCriterion` (6e critère VendeurScorer, max 15 pts, source `financial_data`), `company_id` ajouté dans `CalculateVendeurScoresCommand`, `dernier_exercice` dans `getVendeurDetail()` + badge "Retard comptable" dans `VendeurDetail.tsx`. 1.4 implémenté : page `Annonces.tsx` + `checkHasPlanCession()` + badge "Repreneur recherché". Statut global et tableau MODULE VEILLE CESSION mis à jour.*
*2026-05-24 (v5) — 1.3 implémenté : bourse-opportunites.cci.fr défunt → remplacé par Transentreprise RSS. `SirenResolverService` + `SearchByNameRequest` + `ScrapedListingDto` + `RssWatcherService` + commande `listings:scrape` + cron 07h00 + table `listings` + colonnes `listing_*` sur `companies`. Limitation : titre RSS = secteur/région → résolution SIREN 0% (nom entreprise non exposé par Transentreprise). Toggle BODACC / Transentreprise dans `Annonces.tsx` + `ListingCard`. `VendeurRepository::getListings()` + `getListingsDepartements()`. 2.1 marqué partiellement fait (infrastructure prête). Ordre d'implémentation mis à jour.*
*2026-05-25 (v6) — 1.1 impasse confirmée (JO DILA = textes gouvernementaux uniquement). 1.1a `ListingDetectedCriterion` (7e critère, +20 pts), 1.1b `DissolutionAmiableCriterion` (8e critère, +12 pts). VendeurScorer : 6 → 8 critères, total max 115 → 147 pts normalisés. 2.1 `JalScraperService` (100 annonces, 81% SIREN). 2.2 `GreffeScraperService` (149 annonces, 97% SIREN, fix `\xc2\xa0`). Total listings : 333. 1.5 VendeurDetail enrichi : cards Annonce/Dissolution/Données financières + `getDissolutionDetail()` (date + motif) + `getFinancialHistory()` (3 exercices CA+résultat) + 2 nouveaux boutons enrichissement (Infogreffe + Recalcul score) + section vérification manuelle 4 liens. 4. Boucle de feedback listings anticipée via 1.1a (implémentée). Connexion bidirectionnelle Annonces ↔ VendeurDetail déjà opérationnelle.*
