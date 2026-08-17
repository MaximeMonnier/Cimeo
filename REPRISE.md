# REPRISE.md — Module Reprise : Enrichissement des données

> Plan d'enrichissement du Module Reprise (**35 254** entreprises en procédure collective judiciaire — mesuré 12/08/2026 ; l'ancien chiffre de 47k était périmé).
> Objectif : améliorer le scoring M&A (`OpportunityScorer`) et la précision des valorisations (`ValuationCalculator`).
> À mettre à jour au fur et à mesure des intégrations.
>
> ⚠️ Ce fichier couvre uniquement le **Module Reprise** (entreprises en liquidation / redressement judiciaire).
> Pour le Module Vendeur (177 849 entreprises scorées avec signaux pré-cession volontaire) → voir [`VENTE.md`](VENTE.md).

---

## Statut des sources actuelles

| Source | Table | Statut | Couverture |
|--------|-------|--------|------------|
| BODACC | `bodacc_scan`, `bodacc_announcements` | ✅ Production | 100% |
| SIRENE (INSEE) | `companies` | ✅ Production | 100% |
| Annuaire Entreprises | `companies` | ✅ Production | 76% adresses |
| INPI API (RNE) | `companies`, `bodacc_scan` | ✅ Production | 24% (en cours) |
| Légifrance | `difficulty_reasons` | ✅ Production | 93% |
| API BAN (géocodage) | `companies.lat/lng` | ✅ Production | En cours |
| INPI Open Data — Comptes annuels | `financial_data` | ✅ Importé (avr 2026) | Stock initial |
| INPI Open Data — Formalités RNE | `bodacc_scan`, `companies`, `company_officers` | ✅ Importé (avr 2026) | Stock initial |
| DataInfogreffe — Chiffres Clés | `financial_data`, `companies` | ✅ Importé (avr 2026) | Stock initial |
| DECP — Marchés publics | `public_contracts` | ✅ Production (mai 2026) | En cours |
| Infogreffe | `companies` | ⚠️ Connecteur prêt | Non lancé |
| Pappers | `companies`, `financial_data` | ❌ **Jamais activé** (payant) | **0 %** — 0 ligne `source='pappers'` |

---

## Sources restantes — Ordre de priorité (mai 2026)

| # | Source | Effort | Impact | Verdict |
|---|--------|--------|--------|---------|
| 1 | Nantissements INPI | Faible | ⭐⭐⭐ Valorisation sans Pappers | ✅ Faire maintenant |
| 2 | RNCS — Retard dépôt comptes | Faible | ⭐⭐⭐ Pénalité scoring + signal difficulté | ✅ Faire maintenant |
| 3 | INSEE ESANE — Benchmarks | Moyen | ⭐⭐ Multiples valorisation réels | ✅ Court terme |
| 4 | ICPE — Installations classées | Faible | ⭐ Actifs industriels (périmètre étroit) | ⚠️ Plus tard |
| 5 | SIRENE Historique | Moyen | ⭐ Redondant avec signaux existants | ❌ Reporter |
| 6 | Marques & Brevets INPI | Moyen | ✗ <5% des PMEs concernées | ❌ Abandonné |

---

## Priorité 1 — À faire maintenant

### 1. ✅ DECP — Données Essentielles de la Commande Publique (Marchés publics)
**Statut : ✅ Intégré en production (mai 2026)**

**URL dataset :** https://www.data.gouv.fr/datasets/donnees-essentielles-de-la-commande-publique-consolidees-format-tabulaire
**Téléchargement direct CSV (2 Go) :** `https://www.data.gouv.fr/api/1/datasets/r/22847056-61df-452d-837d-8b8ceadbfc52`
**Format :** CSV — colonnes standardisées
**Fréquence :** Rechargement complet hebdomadaire (cron lundi 07h30)
**Licence :** Open Data (Licence Ouverte 2.0)

**Colonnes utiles :**

| Colonne | Description |
|---------|-------------|
| `acheteur_id` | SIRET de l'acheteur public |
| `titulaire_id` | SIREN ou SIRET du titulaire (notre cible) |
| `montant` | Montant du marché en € |
| `dureeMois` | Durée du contrat en mois |
| `dateNotification` | Date de notification (début du contrat) |
| `objet` | Libellé du marché (texte libre) |
| `modification_id` | 0 = attribution initiale, >0 = avenant |

**Ce que ça apporte :**
> Une PME en redressement avec un contrat public actif (ex : nettoyage 400k€/an, 3 ans restants) a une valorisation radicalement différente. Bonus ×1.05 à ×1.30 dans `ValuationCalculator` selon montant des contrats actifs.

**Plan d'action :**
- [x] Télécharger CSV → commande `decp:import`
- [x] Table `public_contracts` : `siren`, `uid`, `montant`, `duree_mois`, `date_notification`, `date_fin_estimee`, `objet`, `acheteur_siret`
- [x] Cron lundi 07h30 (`decp:import --force`)
- [x] Intégré dans `ValuationCalculator` : `computePublicContractsBonus()` (×1.05–×1.30)
- [x] Affiché dans fiche entreprise (`PublicContractsCard`)
- [x] Filtre "A des marchés publics actifs" sur page Opportunités (`has_public_contracts` — implémenté dans `FiltersPanel` + `CompanyRepository`)

---

### 2. Infogreffe — Données judiciaires complémentaires

**Effort : zéro développement — connecteur et service déjà en place**
**Verdict : ✅ Activer immédiatement**

`InfogreffeConnector.php` + `InfogreffeService.php` + commande `enrich:infogreffe` existent dans le projet. Le cron n'est pas activé.

**Ce que ça apporte :**
- Numéro RCS précis + tribunal compétent (utile pour contacter le mandataire judiciaire)
- Statut procédure plus granulaire que BODACC seul
- Données complémentaires sur la forme juridique et l'historique

**Plan d'action :**
- [ ] Vérifier que `InfogreffeService::enrichCompany()` fonctionne sur quelques SIRENs test (via Tinker)
- [ ] Activer le cron `enrich:infogreffe` dans `bootstrap/app.php` (à planifier après 06h00 — ex: 09h)
- [ ] Limiter aux `is_target = true` dans un premier temps

**Effort estimé :** 1h — test + activation cron

---

### 3. Nantissements et Privilèges (INPI Open Data — RNE)

**Effort : faible — même pipeline que `inpi:import-formalites` déjà en place**
**Verdict : ✅ Haute priorité — valorisation sans Pappers**

**URL portail :** https://data.inpi.fr
**Accès :** data.inpi.fr → compte → "Mes accès API/SFTP" → serveur SFTP entreprises
**Format :** JSON (flux RNE — même structure que les formalités déjà importées)
**Fréquence :** Quotidienne
**Licence :** Gratuit après inscription

> ⚠️ Les nantissements font partie du **flux RNE général** (même pipeline que `inpi:import-formalites`). Ils ne sont pas un dataset séparé — ce sont des événements de type `nantissement` dans les actes publiés au RNE.

**Données disponibles :**

| Champ | Description |
|-------|-------------|
| `siren` | SIREN du débiteur |
| `type_nantissement` | `fonds_de_commerce`, `outillage_materiel`, `vehicules`, `parts_sociales`, `marques` |
| `montant_garanti` | Montant de la créance garantie (€) — estimation basse de la valeur de l'actif |
| `creancier` | Nom de la banque ou du créancier |
| `date_constitution` | Date de création du nantissement |
| `date_echeance` | Date d'échéance |
| `statut` | `en_vigueur`, `radie` |

**Pourquoi c'est prioritaire :**
> Pour le Module Reprise (valorisation d'entreprises en liquidation), c'est la réponse partielle au problème "on n'a pas de bilan Pappers". Un nantissement sur matériel publié au RNE dit : l'entreprise possède des actifs physiques d'une valeur minimale connue, et elle est endettée à hauteur du montant garanti. `ValuationCalculator` peut s'en servir directement sans Pappers.
>
> Exemple : PME BTP en liquidation, 3 nantissements sur matériel = 450k€ → la méthode patrimoniale s'appuie sur cette donnée même sans bilan complet.

**Plan d'action :**
- [ ] Vérifier que le flux SFTP RNE contient les actes de nantissement (inspecter structure JSON)
- [ ] Créer table `company_liens` : `siren`, `type`, `montant_garanti`, `creancier`, `date_constitution`, `date_echeance`, `statut`
- [ ] Étendre `inpi:import-formalites` (ou créer `inpi:import-nantissements`) pour extraire ces actes
- [ ] Intégrer dans `ValuationCalculator` : déduire les nantissements actifs de l'actif net estimé — implémenter comme nouvelle `ValuationStrategy` (`LienMethod.php`) ou enrichir `PatrimonialMethod`
- [ ] Afficher dans fiche entreprise (section "Sûretés et garanties")
- [ ] Après import : déclencher `scoring:calculate` + `valuation:calculate` sur les SIRENs concernés pour recalculer les scores avec les nouvelles données

**Effort estimé :** Faible — même infrastructure que `inpi:import-formalites` déjà en place

---

### 4. RNCS — Retard de dépôt de comptes

**Effort : faible — CSV simple**
**Verdict : ✅ Signal fort, à intégrer rapidement**

**URL :** https://opendata-rncs.inpi.fr
**Format :** CSV
**Fréquence :** Annuelle

**Données disponibles :**
- Date du dernier dépôt de comptes
- Retard par rapport à l'obligation légale
- Type de comptes déposés (complets / simplifiés / consolidés)

**Pourquoi c'est important pour le Module Reprise :**
> Le retard de dépôt est l'un des premiers signaux de difficulté financière — l'entreprise n'a plus les moyens de payer un expert-comptable ou fuit l'obligation légale. Précède la procédure BODACC de 12 à 24 mois. Intégration directe dans `OpportunityScorer` comme pénalité sur le critère "Santé".
>
> Note : ce signal alimente également le Module Vendeur (signaux pré-cession volontaire) — voir `VENTE.md`.

**Plan d'action :**
- [ ] Télécharger le fichier CSV RNCS open data (opendata-rncs.inpi.fr)
- [ ] Ajouter colonnes `dernier_depot_comptes` et `retard_depot` sur `companies`
- [ ] Créer commande `rncs:import` — upsert sur ces colonnes
- [ ] Intégrer dans `OpportunityScorer` : pénalité si retard > 12 mois sur le critère "Santé"
- [ ] Afficher dans fiche entreprise (section "Obligations légales")

**Effort estimé :** Faible

---

## Priorité 2 — Court terme

### 4. INSEE ESANE — Benchmarks sectoriels

**Effort : moyen — mais données stables une fois importées (annuelles)**
**Verdict : ✅ Améliore la qualité des valorisations**

**URL dataset :** https://www.data.gouv.fr/datasets/statistiques-annuelles-d-entreprises-esane
**URL fiches sectorielles :** https://www.insee.fr/fr/statistiques/7763898
**Format :** CSV agrégé par code NAF (données publiques)
**Fréquence :** Annuelle (millésime 2021 disponible — 2022 retardé)

> ⚠️ **Distinction importante :**
> - **Données ESANE agrégées** (data.gouv.fr) : moyennes et médianes par secteur NAF — **publiques et directement utilisables**
> - **Fichier FARE individuel** (entreprise par entreprise) : accès via CASD — réservé chercheurs accrédités, **pas utilisable ici**

**Colonnes utiles (données agrégées par NAF) :**

| Colonne | Description |
|---------|-------------|
| `code_naf` | Code NAF à 4 positions |
| `ca_median` | Chiffre d'affaires médian (€) |
| `ebe_median` | EBE médian (Excédent Brut d'Exploitation) |
| `taux_marge_median` | Taux de marge opérationnelle médian (%) |
| `effectifs_median` | Effectifs médians |
| `nb_entreprises` | Nombre d'entreprises dans l'échantillon |

**Pourquoi c'est important :**
> Actuellement `ValuationCalculator` utilise des multiples fixes codés en dur (même multiple pour toute la restauration, tout le commerce…). Avec les vraies médianes sectorielles ESANE, la valorisation devient sectoriellement précise. Import annuel, pas de maintenance continue.

**Plan d'action :**
- [ ] Télécharger les CSV ESANE agrégés sur data.gouv.fr ou les fiches sectorielles insee.fr
- [ ] Créer table `sector_benchmarks` : `naf_code`, `ca_median`, `ebe_median`, `taux_marge`, `effectifs_median`, `annee`
- [ ] Créer commande `insee:import-esane`
- [ ] Remplacer les multiples codés en dur dans `ValuationCalculator` par des lookups `sector_benchmarks`
- [ ] Afficher dans l'analyse sectorielle du Module Cessions

**Effort estimé :** Moyen — format CSV multi-fichiers, données stables une fois importées

---

## Priorité 3 — Plus tard (périmètre étroit ou effort élevé)

### 5. ICPE — Installations Classées pour la Protection de l'Environnement

**Effort : faible — mais périmètre étroit (5–10% des entreprises)**
**Verdict : ⚠️ Utile uniquement pour le secteur industriel**

**URL officielle :** https://www.georisques.gouv.fr/donnees/bases-de-donnees/installations-industrielles
**Format :** CSV (liste nationale) + GeoJSON (coordonnées)
**Fréquence :** Quotidienne sur le portail Géorisques
**Licence :** Licence Ouverte 2.0

> ⚠️ Le dataset sur data.gouv.fr n'est plus maintenu (dernière mise à jour : février 2021). Utiliser **directement georisques.gouv.fr**.

**Colonnes disponibles :**

| Colonne | Description |
|---------|-------------|
| `num_siret` | SIRET de l'exploitant |
| `regime` | `D` (Déclaration), `E` (Enregistrement), `A` (Autorisation), `S` (Seveso) |
| `etat_activite` | `En activité`, `À l'arrêt`, `En cessation` |
| `lib_activite` | Description de l'activité industrielle |
| `num_dep` | Département |

**Régimes et ce qu'ils révèlent :**

| Régime | Signification | Taille implicite |
|--------|--------------|-----------------|
| `D` — Déclaration | Impact faible | Petite installation |
| `E` — Enregistrement | Impact modéré | Installation moyenne |
| `A` — Autorisation | Impact fort | Grande installation industrielle |
| `S` — Seveso | Risque majeur | Site lourd (chimie, pétrochimie…) |

**Ce que ça apporte (pour le secteur industriel uniquement) :**
> Un site ICPE de régime "Autorisation" ou "Seveso" implique des actifs physiques substantiels. Signal double : un site en "cessation" = passif environnemental potentiel (dépollution) à intégrer comme risque. Pertinent uniquement pour BTP, industrie, agroalimentaire, traitement des déchets.

**Plan d'action :**
- [ ] Télécharger le CSV national sur georisques.gouv.fr (sélection "Nationale")
- [ ] Créer table `company_icpe` : `siret`, `siren`, `regime`, `etat_activite`, `lib_activite`, `num_dep`
- [ ] Créer commande `georisques:import-icpe`
- [ ] Afficher dans fiche entreprise (section "Site industriel")
- [ ] Signal "actifs industriels" dans `ValuationCalculator` si régime A ou S actif

**Effort estimé :** Faible — CSV simple, SIRET présent

---

### 6. SIRENE Historique — Événements entreprise

**Effort : moyen — pour un gain marginal**
**Verdict : ❌ Reporter — signaux déjà couverts par BODACC et INPI**

**URL API :** https://api.insee.fr (InseeConnector déjà connecté)
**Signaux potentiels :** changement de dirigeant, modification objet social, réduction de capital, changement d'adresse, effectifs → 0

**Pourquoi reporter :**
> La majorité de ces signaux sont déjà captés via BODACC modifications (Module Vendeur) et INPI formalités. L'effort de développement est moyen pour un apport différentiel faible.

---

## ❌ Sources abandonnées

### Marques et Brevets INPI (Open Data)
**Statut : ❌ Abandonné (mai 2026)**

**Raison :** Moins de 5% des PMEs en procédure collective possèdent des marques ou brevets actifs. Sur les 35 254 entreprises en base, le critère scoring PI resterait neutre pour plus de 90% des cas. L'effort de parsing XML INPI + accès FTP + inscription licence n'est pas justifié.

---

### RBE — Bénéficiaires Effectifs
**Statut : ❌ Plus accessible en open data depuis le 31 juillet 2024**

Suite à l'arrêt CJUE du 22 novembre 2022, l'accès public au RBE est fermé. L'accès est réservé aux personnes justifiant d'un intérêt légitime.

**Alternative en place :** Dirigeants légaux disponibles via `company_officers` (INPI Formalités, avr 2026).

---

## Ce qui n'existe PAS en open data (actifs physiques)

> **Véhicules, machines, stock, outillage détaillé → aucune source open data française ne publie ces données.**

| Ce qu'on cherche | Ce qu'on peut avoir | Source |
|-----------------|---------------------|--------|
| Véhicules de société | ❌ SIV non public | — |
| Bâtiments / foncier possédé | Transactions historiques (DVF) mais pas la propriété courante | data.gouv.fr/DVF |
| Machines / outillage | Nantissements sur matériel (valeur approchée si gagé) | INPI (Priorité 1) |
| Installations industrielles | ICPE (existence et taille, pas la valeur) | Géorisques (Priorité 3) |
| Revenus contractualisés | Marchés publics attribués (proxy revenus récurrents) | DECP (✅ fait) |

Pour les actifs physiques précis, les seules sources restantes sont :
- Bilan comptable complet (Pappers payant, ou INPI Comptes annuels déjà importés)
- Commissaire aux comptes / rapport de gestion (Infogreffe — partiellement payant)
- Due diligence terrain (non automatisable)

---

## Ce qui n'existe PAS en open data (informations dirigeants)

| Ce qu'on cherche | Ce qu'on peut avoir | Source |
|-----------------|---------------------|--------|
| Email / téléphone dirigeant | ❌ Jamais en open data (RGPD) | — |
| Patrimoine personnel | ❌ Non public | — |
| Profil LinkedIn | ❌ Scraping interdit par CGU | — |
| Historique judiciaire | ❌ Non public | — |
| Actionnariat réel (>25%) | ❌ RBE fermé depuis juil. 2024 | — |
| Autres mandats sociaux | ✅ INPI API `companies:enrich-inpi` | INPI |
| Date de naissance | ✅ Importé via `inpi:import-formalites` | INPI |
| Capital social | ✅ Importé via `inpi:import-formalites` | INPI |
| Nom + prénom dirigeant | ✅ `company_officers` peuplé | INPI |

---

## Ordre d'intégration recommandé (mai 2026)

```
Aujourd'hui     →  Infogreffe (Priorité 1 — zéro développement)
                   Effort : 1h — test Tinker + activation cron
                   Impact : données judiciaires complémentaires sur les 35k cibles

Cette semaine   →  Nantissements INPI (Priorité 1)
                   Effort : faible — même pipeline que formalités déjà importées
                   Impact : valorisation sans Pappers (actifs physiques approchés)
                   ⚠️ Après import : relancer scoring:calculate + valuation:calculate sur SIRENs concernés

Semaine 2       →  RNCS dépôts de comptes (Priorité 1)
                   Effort : faible — CSV simple
                   Impact : pénalité scoring si retard > 12 mois + signal difficulté

Semaine 3-4     →  INSEE ESANE benchmarks (Priorité 2)
                   Effort : moyen — mais stable une fois importé (annuel)
                   Impact : multiples valorisation sectoriels réels (remplace hardcoded)

Plus tard       →  ICPE Géorisques (Priorité 3)
                   Périmètre étroit — uniquement si cible sectorielle industrielle

Reporter        →  SIRENE Historique — signaux déjà couverts par BODACC + INPI
Abandonné       →  Marques & Brevets INPI — <5% des PMEs concernées
Abandonné       →  RBE — accès fermé légalement depuis juil. 2024
```

---

## Ce qui n'est PAS dans ce fichier

Sources déjà intégrées → voir `CLAUDE.md` section 11 "Sources de données".
Sources payantes (Pappers) → disponibles mais non activées, voir `config/services.php`.
Décisions d'architecture → voir `DECISIONS.md`.
Module Vendeur (200k entreprises, signaux pré-cession volontaire) → voir `VENTE.md`.

---

*Créé le 2026-05-22 — Renommé depuis `ENRICHISSEMENT.md` et restructuré :*
*Périmètre clarifié : Module Reprise uniquement (47k entreprises judiciaires). JO DILA retiré (appartient au Module Vendeur → `VENTE.md`). Nantissements + RNCS confirmés Priorité 1. ESANE confirmé Priorité 2. ICPE + SIRENE Historique Priorité 3 / reporter.*
*2026-05-22 (v2) — Infogreffe ajouté en Priorité 1 (zéro développement — connecteur + service déjà prêts). Filtre `has_public_contracts` marqué [x] (déjà implémenté dans FiltersPanel + CompanyRepository). Nantissements : note boucle de feedback scoring ajoutée. RNCS renuméroté 4. Ordre d'intégration mis à jour.*

*2026-08-12 — Volume du module remesuré en SQL : **35 254** entreprises `is_target` (et non 47k). Les priorités et le raisonnement de ce plan restent valables — seul le dénominateur change. Détail des écarts : `CLAUDE.md` §8.4.*
