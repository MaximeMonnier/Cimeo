# SCRAPPER.md — Veille quotidienne : Entreprises en vente

> Constat et plan d'action pour identifier les entreprises françaises cherchant activement un repreneur.
> Rédigé le 2026-05-20 suite à l'analyse des sources disponibles.

---

## 1. Constat : Pas de registre officiel en France

Il n'existe **aucune base de données gouvernementale publique** listant les entreprises volontairement en vente en France.

Les sources officielles (BODACC, SIRENE, INPI, RCS) publient des actes juridiques **après** qu'une décision est prise, jamais une intention de vendre. Ce vide est **culturel et délibéré** : les cédants ne veulent pas que leurs salariés, clients ou concurrents sachent qu'ils cherchent à vendre.

### Ce que les sources publiques couvrent (et leurs limites)

| Source | Ce qui est publié | Ce qui manque |
|--------|------------------|---------------|
| BODACC | Cessions de fonds **déjà réalisées** + plans de cession judiciaires | Intentions de vendre |
| RCS / Infogreffe | Changements statutaires (dirigeant, capital, siège) | Motif réel du changement |
| INPI Open Data | Formalités RNE (dirigeants, capital) | Aucune donnée de transmission |
| Annonces légales (JAL) | Certains actes de cession | Fragmenté, pas d'API, pas de SIREN |
| BPI France / CCI / CRA | Mise en relation cédants/repreneurs | Pas d'API publique, données non structurées |

### Conclusion

Pour identifier des entreprises **en cours de recherche de repreneur**, il n'existe que deux approches :

1. **Scrapper les plateformes privées** qui publient des annonces de cession volontaire
2. **Détecter les signaux faibles** dans les données publiques (approche Module Vendeur)

---

## 2. Les deux approches comparées

| Critère | Scrapping plateformes | Signaux faibles (BODACC/INPI) |
|---------|----------------------|-------------------------------|
| Données explicites "en vente" | ✅ Oui | ❌ Non — intention déduite |
| Arrivée avant la concurrence | ❌ Non — annonce publique | ✅ Oui — détection précoce |
| Couverture du marché | Partielle (cédants qui publient) | Large (toutes les entreprises) |
| Qualité des données | Floue (pas de SIREN, région seulement) | Précise (SIREN, NAF, financiers) |
| Risque légal | ⚠️ Élevé (CGU, RGPD) | ✅ Aucun — données publiques |
| Maintenance technique | Lourde (HTML change, anti-bot) | Légère (APIs stables) |
| Coût opérationnel | Moyen à élevé | Faible (déjà en place) |
| Croisement avec base Cimeo | Difficile (pas de SIREN fiable) | Natif (SIREN = clé d'unicité) |

---

## 3. Plateformes cibles pour le scrapping

### 3.1 Plateformes françaises de cession PME

| Plateforme | URL | Volume estimé | Type d'annonces | Anti-scraping |
|-----------|-----|--------------|-----------------|---------------|
| **Transentreprise** | transentreprise.com | ~5 000 annonces actives | PME toutes tailles | Modéré |
| **CessionPME** | cessionpme.com | ~3 000 annonces actives | PME/TPE | Faible |
| **Fusacq** | fusacq.com | ~8 000 annonces actives | PME/ETI | Fort (authentification requise) |
| **Cédants & Repreneurs (CRA)** | cra.asso.fr | ~2 000 annonces actives | Réseau national | Faible |
| **BPI France Transmission** | bpifrance-transmission.fr | ~1 000 annonces actives | PME certifiées | Faible |
| **MergersCorp** | mergerscorp.com | Quelques centaines | ETI/grandes PME | Modéré |
| **Annonces du Greffe** | annonces.greffes-business.fr | Actes officiels | Judiciaire | Faible |

### 3.2 Données extractibles par annonce (quand disponible)

- Secteur d'activité (souvent vague : "commerce alimentaire" pas de code NAF)
- Région / département (rarement ville précise)
- CA annuel (fourchette large : "entre 500k et 1M€")
- Effectifs (fourchette)
- Motif de cession (départ retraite, réorientation, difficultés)
- Prix demandé (parfois absent ou "nous consulter")
- **SIREN : quasi jamais publié** — c'est le problème central pour le croisement

---

## 4. Plan technique — Scrapping quotidien

### 4.1 Architecture proposée

```
Cron quotidien (05h00)
    │
    ▼
ScrapperCommand.php        ← Orchestre les scrapers par plateforme
    │
    ├── TransentrepriseScraperService.php
    ├── CessionPmeScraperService.php
    └── CraScraperService.php
    │
    ▼
ScrapedListingDto          ← Normalise les données brutes (secteur, région, CA, effectifs...)
    │
    ▼
SirenResolverService.php   ← Tente de retrouver le SIREN via Annuaire Entreprises (nom + ville + secteur)
    │
    ▼
listings (nouvelle table)  ← Stocke les annonces scrappées avec statut de résolution SIREN
    │
    ▼
(Si SIREN résolu) → croisement automatique avec companies / bodacc_scan / opportunity_scores
```

### 4.2 Nouvelle table `listings`

```sql
CREATE TABLE listings (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source          VARCHAR(50) NOT NULL,          -- 'transentreprise', 'cessionpme', 'cra'...
    external_id     VARCHAR(100),                  -- ID de l'annonce sur la plateforme source
    url             TEXT,                          -- URL de l'annonce
    titre           VARCHAR(500),
    secteur_raw     VARCHAR(200),                  -- Secteur tel que publié (non normalisé)
    region_raw      VARCHAR(100),
    departement     VARCHAR(3),                    -- Déduit de la région si possible
    ca_min          BIGINT,                        -- Fourchette CA annoncée
    ca_max          BIGINT,
    effectifs_min   INT,
    effectifs_max   INT,
    prix_demande    BIGINT,                        -- Prix affiché (null si confidentiel)
    motif_cession   VARCHAR(200),
    date_publication DATE,
    siren           CHAR(9),                       -- NULL si non résolu
    siren_confidence TINYINT,                      -- 0-100 : confiance de la résolution
    siren_resolved_at TIMESTAMP,
    raw_html        MEDIUMTEXT,                    -- HTML brut pour ré-extraction future
    scraped_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    is_active       BOOLEAN DEFAULT TRUE,          -- False si annonce retirée
    UNIQUE KEY uq_source_external (source, external_id),
    INDEX idx_siren (siren),
    INDEX idx_departement (departement),
    INDEX idx_scraped_at (scraped_at)
);
```

### 4.3 Résolution du SIREN — le point critique

Sans SIREN, les annonces ne peuvent pas être croisées avec la base Cimeo. La résolution passe par :

1. **Recherche Annuaire Entreprises** : `nom_entreprise + ville + secteur` → tentative de matching
2. **Scoring de confiance** : exact match nom = 90 pts / match partiel = 50 pts / plusieurs résultats = 20 pts
3. **Seuil d'acceptation** : confiance ≥ 70 → SIREN attribué / < 70 → annonce conservée sans SIREN

Estimation de résolution : **30-50% des annonces** (les annonces anonymisées "fonds de commerce de restauration, Paris 75" resteront non résolues).

### 4.4 Commandes Artisan

```bash
# Scrapping complet toutes plateformes
php artisan scrapper:run

# Scrapping d'une plateforme spécifique
php artisan scrapper:run --source=transentreprise

# Résolution SIREN sur les annonces non résolues
php artisan scrapper:resolve-sirens --limit=500

# Nettoyage des annonces retirées (vérification HTTP 404)
php artisan scrapper:cleanup --days=7
```

---

## 5. Contraintes et risques

### 5.1 Risques légaux — CRITIQUE

| Risque | Niveau | Détail |
|--------|--------|--------|
| **Violation CGU** | Élevé | Toutes les plateformes interdisent le scraping dans leurs CGU. Mise en demeure possible. |
| **RGPD** | Moyen | Les annonces peuvent contenir des données personnelles (nom du cédant). Traitement à justifier. |
| **Concurrence déloyale** | Faible à moyen | Réutilisation commerciale des données d'un concurrent sans valeur ajoutée identifiée. |

**Mitigation :** Ne stocker que les données agrégées/anonymisées, pas le HTML brut des annonces privées. Supprimer les données si mise en demeure. Consulter un avocat avant déploiement en production.

### 5.2 Risques techniques

| Risque | Niveau | Mitigation |
|--------|--------|-----------|
| Anti-bot (Cloudflare, captcha) | Élevé sur Fusacq | User-agent rotation, délais aléatoires, Puppeteer si nécessaire |
| Changement de structure HTML | Moyen | Tests de régression hebdomadaires, alertes si 0 résultat |
| Blocage IP | Moyen | Rotation IP ou proxy résidentiel (~30€/mois) |
| Données dupliquées inter-plateformes | Faible | Déduplication par (siren + date_publication) ou (titre + région + ca_min) |

### 5.3 Contraintes opérationnelles

- **Maintenance continue** : chaque mise à jour des sites cibles peut casser le scraper
- **Faux positifs SIREN** : une résolution erronée contaminerait une fiche entreprise existante
- **Données lacunaires** : 50-70% des annonces resteront sans SIREN — valeur croisée limitée

---

## 6. Intégration dans Cimeo

### Dans le Module Reprise

Ajouter un toggle dans la page Opportunités :

```
[ Opportunités détectées ] [ En vente sur le marché ]
      (BODACC)                   (Annonces scrappées)
```

- Si SIREN résolu → afficher la fiche complète avec score M&A, valorisation, données financières
- Si SIREN non résolu → afficher les données brutes de l'annonce (secteur, région, CA, prix demandé)

### Nouveau flag sur `companies`

```php
// Colonne à ajouter sur companies
'listing_source' => 'transentreprise|cessionpme|cra|...'   // null si non détecté sur une plateforme
'listing_url'    => 'https://...'                           // lien vers l'annonce originale
'listing_detected_at' => timestamp
```

---

## 7. Recommandation finale

**Ne pas lancer le scrapping sans validation juridique préalable.**

L'approche **signaux faibles (Module Vendeur)** reste structurellement supérieure pour un usage commercial :
- Aucun risque légal
- Arrivée avant la concurrence (avant même que le dirigeant publie)
- Données précises et croisables (SIREN natif)
- Déjà partiellement en place

Le scrapping est pertinent comme **complément** pour capturer les cessions volontaires qui n'émettent aucun signal BODACC préalable. Mais il ne doit pas devenir la source principale.

**Priorité suggérée :**
1. Améliorer la couverture INPI des signaux existants (60% manquants → date naissance dirigeant)
2. Valider juridiquement le scrapping avec un avocat spécialisé données
3. Scrapper en phase pilote sur CessionPME + CRA (CGU les moins restrictives)
4. Mesurer le taux de résolution SIREN avant d'industrialiser

---

> Rédigé le 2026-05-20 — À réviser si nouvelles sources gouvernementales disponibles ou si la législation sur le scraping évolue (Directive DSA).
