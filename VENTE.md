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
│ Module Vendeur ✅  │ JAL cessions ❌       │ RSS presse ❌         │
│ DilaConnector ❌  │ Greffes ❌            │ NLP matching ❌       │
│ RNCS retard ❌    │ BODACC plans ✅       │                      │
│ Nantissements ❌  │                      │                      │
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
| 1 | Signaux prédictifs PME | 🟡 Partiel (Module Vendeur en place) | ★★★★★ |
| 2 | Annonces officielles PME (JAL + Greffes) | ❌ À construire | ★★★★ |
| 3 | Veille grandes opérations (RSS presse) | ❌ À construire | ★★★ |

---

## Étape 1 — Signaux prédictifs (compléter ce qui est en place)

> **Objectif :** Module signaux opérationnel à 100%. Détecter les entreprises susceptibles de vendre 12–24 mois à l'avance.
> **Horizon :** Semaines 1–2

### 1.1 Activer DilaConnector JO (Journal Officiel)
**Statut : ❌ À faire — connecteur déjà codé dans `app/Http/Integrations/Dila/`**
**Effort : quasi nul — juste activer les credentials**

Le Journal Officiel publie les signaux les plus précoces disponibles en open data :
- Convocations d'assemblées générales extraordinaires (AGE)
- Modifications statutaires (réduction capital, changement objet social)
- Projets de fusion / scission / apport partiel d'actif
- Dissolutions amiables à l'initiative du dirigeant

Ces événements précèdent souvent une cession ou une liquidation de **6 à 18 mois**.

**Plan d'action :**
- [ ] Ajouter `DILA_CLIENT_ID` et `DILA_CLIENT_SECRET` dans `.env` (inscription sur api.piste.gouv.fr)
- [ ] Créer `JournalOfficielService` — surveille les SIRENs de `companies` sur l'API DILA
- [ ] Alimenter `procedure_timeline` avec les événements JO détectés
- [ ] Ajouter un score de signal pré-cession basé sur les publications JO récentes
- [ ] Cron quotidien à 15h00 (après enrichissements existants)

**Sources :**
- API PISTE : https://api.piste.gouv.fr
- Documentation DilaConnector : `app/Http/Integrations/Dila/DilaConnector.php`

---

### 1.2 RNCS — Retard de dépôt de comptes
**Statut : ❌ À faire**
**Effort : faible — CSV simple, signal fort**

Le retard de dépôt de comptes précède la procédure BODACC de 12 à 24 mois. L'entreprise n'a plus les moyens de payer son expert-comptable ou fuit l'obligation légale. Signal très prédictif.

**Plan d'action :**
- [ ] Télécharger le fichier CSV RNCS sur https://opendata-rncs.inpi.fr
- [ ] Créer commande `rncs:import` — upsert `dernier_depot_comptes` + `retard_depot` sur `companies`
- [ ] Intégrer dans `OpportunityScorer` : pénalité si retard > 12 mois
- [ ] Afficher dans fiche entreprise (section "Obligations légales")

---

### 1.3 Vérifier extraction BODACC plans de cession
**Statut : ✅ Données en base — à vérifier**
**Effort : quasi nul**

Les BODACC contiennent des "appels à candidature" publiés par les mandataires judiciaires quand ils cherchent un repreneur. Ces annonces sont déjà dans `bodacc_announcements`. Vérifier que `type_annonce = 'plan_de_cession'` est bien extrait et affiché.

**Plan d'action :**
- [ ] Vérifier les valeurs distinctes de `type_annonce` dans `bodacc_scan` et `bodacc_announcements`
- [ ] S'assurer que les plans de cession sont bien filtrés et remontés dans l'interface
- [ ] Ajouter badge "Repreneur recherché" dans la fiche entreprise si plan de cession actif

---

## Étape 2 — Annonces officielles PME (nouveau)

> **Objectif :** Feed d'annonces légales de cession. PMEs en vente explicitement, avec prix et secteur.
> **Horizon :** Semaines 3–4

### 2.1 JAL — Journaux d'Annonces Légales
**Statut : ❌ À construire**
**Effort : moyen — parsing HTML mais données stables**

En France, toute cession de fonds de commerce doit être publiée dans un JAL **avant** la transaction — obligation légale. Ces données sont de droit public (librement réutilisables selon le Conseil d'État).

**Agrégateurs à utiliser (ordre de préférence) :**
- **actulegales.fr** — API disponible (~50€/mois), données structurées
- **annonces-legales.fr** — gratuit, scraping HTML raisonnable (~70 JAL agrégés)
- **annonces.greffes-business.fr** — annonces greffes tribunaux de commerce, très officiel

**Ce qu'on obtient par annonce :**

| Champ | Présence | Résolution SIREN |
|-------|----------|-----------------|
| Nom entreprise / cédant | 100% | Via Annuaire Entreprises (nom + commune) |
| Commune | 100% | — |
| Secteur (texte) | 100% | Mapping NAF approximatif |
| Prix de cession | ~60% | → calibre ValuationCalculator |
| SIREN | ~20% | Direct |
| Motif (retraite, départ) | ~40% | → signal scoring |

**Taux de résolution SIREN estimé : 60–70%** (nom réel + commune précise → Annuaire).

**Architecture :**

```
Cron quotidien (06h00)
    ↓
JalScraperService.php
    → parse annonces-legales.fr (type = "cession_fonds_commerce" | "dissolution_amiable")
    ↓
ScrapedListingDto (normalise secteur, commune, CA, prix)
    ↓
SirenResolverService.php
    → Annuaire Entreprises : nom + commune → SIREN (confiance 0–100)
    → Seuil acceptation : confiance ≥ 70 → SIREN attribué
    ↓
Table `listings`
    → Si SIREN résolu : flag listing_source + listing_url + prix_demande sur companies
    → Sinon : conservé dans listings sans lien (affiché quand même dans le feed)
```

**Nouvelle table `listings` :**

```sql
CREATE TABLE listings (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source           VARCHAR(50) NOT NULL,       -- 'jal', 'greffe', 'bodacc_plan'
    external_id      VARCHAR(100),               -- ID annonce côté source
    url              TEXT,
    titre            VARCHAR(500),
    secteur_raw      VARCHAR(200),               -- tel que publié (pas NAF)
    commune          VARCHAR(100),
    departement      CHAR(3),
    ca_min           BIGINT,
    ca_max           BIGINT,
    prix_demande     BIGINT,                     -- null si confidentiel
    motif_cession    VARCHAR(200),
    date_publication DATE,
    siren            CHAR(9),                    -- null si non résolu
    siren_confidence TINYINT,                    -- 0–100
    siren_resolved_at TIMESTAMP NULL,
    scraped_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    is_active        BOOLEAN DEFAULT TRUE,
    UNIQUE KEY uq_source_external (source, external_id),
    INDEX idx_siren (siren),
    INDEX idx_departement_date (departement, date_publication),
    INDEX idx_active_date (is_active, date_publication)
);
```

**Colonnes à ajouter sur `companies` :**
```sql
listing_source       VARCHAR(50)  NULL,   -- 'jal', 'greffe', 'bodacc_plan'
listing_url          TEXT         NULL,
listing_detected_at  TIMESTAMP    NULL,
listing_prix_demande BIGINT       NULL,
listing_motif        VARCHAR(200) NULL,
```

**Plan d'action :**
- [ ] Créer migration `create_listings_table` + colonnes `listing_*` sur `companies`
- [ ] Créer `JalScraperService` — parse annonces-legales.fr (ou API actulegales)
- [ ] Créer `SirenResolverService` — nom + commune → Annuaire Entreprises (confiance 0–100)
- [ ] Créer commande `listings:scrape` — `--source=jal|greffe|all`, `--dry-run`
- [ ] Créer commande `listings:resolve-sirens` — résolution différée sur les non-résolus
- [ ] Créer commande `listings:cleanup` — marque `is_active=false` si annonce retirée (HTTP 404)
- [ ] Crons : `listings:scrape` quotidien à 06h00 / `listings:resolve-sirens` à 06h30 / `listings:cleanup` hebdo dimanche
- [ ] Onglet "Annonces officielles" dans l'interface — feed trié par date, filtres département/secteur/prix

---

### 2.2 Greffes des tribunaux de commerce
**Statut : ❌ À faire après 2.1**
**Effort : faible — même infrastructure que JAL**

- **annonces.greffes-business.fr** — actes officiels des greffes, très haut niveau de confiance
- Données plus structurées que les JAL, souvent avec SIREN direct
- À intégrer dans `JalScraperService` comme source supplémentaire (`source = 'greffe'`)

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
- Noms des entreprises citées (NLP basique — regex + dictionnaire)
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
MaNewsExtractor.php (NLP basique)
    → Détecte mots-clés M&A : "rachat", "acquisition", "cède", "reprend", "fusion"
    → Extrait montant (regex : "X millions d'euros" / "Xm€")
    → Extrait noms entreprises (NER basique)
    ↓
SirenResolverService.php
    → Tente matching nom → SIREN (Annuaire Entreprises)
    → Confiance souvent < 70% sur ce niveau — conservé sans SIREN si nécessaire
    ↓
Table `ma_news`
    → Affiché dans onglet "Grandes opérations" avec lien vers article original
```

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
- [ ] Créer `MaNewsExtractor` — détection mots-clés M&A + extraction montant + entités
- [ ] Réutiliser `SirenResolverService` (déjà créé à l'étape 2.1)
- [ ] Créer commande `ma:watch-rss` — `--dry-run`, `--source=lesechos|all`
- [ ] Cron quotidien à 07h00
- [ ] Onglet "Grandes opérations" dans l'interface — feed trié par date, filtre source/montant

---

## Ordre d'implémentation récapitulatif

```
Semaine 1    →  1.1 DilaConnector JO (activer credentials, créer JournalOfficielService)
                1.3 Vérifier extraction BODACC plans de cession
                Résultat : signaux prédictifs opérationnels à 90%

Semaine 2    →  1.2 RNCS retard dépôt de comptes
                Résultat : signaux prédictifs complets (Module Vendeur)

Semaine 3    →  2.1 JAL annonces légales (JalScraperService + SirenResolverService)
                2.2 Greffes tribunaux de commerce
                Résultat : onglet "Annonces officielles" en production

Semaine 4    →  3.1 RSS presse économique (RssWatcherService + MaNewsExtractor)
                Résultat : onglet "Grandes opérations" en production

En parallèle →  Nantissements INPI + ESANE + ICPE → voir REPRISE.md (Module Reprise)
```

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

- Scraping de plateformes privées (Transentreprise, Fusacq, CessionPME) — risque légal, CGU, données anonymisées. Approche non retenue.
- Nantissements, ESANE, ICPE — appartiennent au Module Reprise (valorisation). Voir [`REPRISE.md`](REPRISE.md).
- Données Pappers (bilans complets) — payant, voir `config/services.php`.
- Marques & Brevets INPI — abandonné (<5% des PMEs concernées).

---

*Créé le 2026-05-22 — Plan initial basé sur l'analyse des sources officielles françaises disponibles.*
*2026-05-22 (v2) — Périmètre clarifié : Module Vendeur uniquement (~200k entreprises signaux). Nantissements + ESANE + ICPE déplacés vers `REPRISE.md` (Module Reprise). Références SCRAPPER.md et ENRICHISSEMENT.md supprimées.*
