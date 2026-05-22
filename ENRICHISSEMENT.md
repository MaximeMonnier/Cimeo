# SOURCES.md — Sources de données à intégrer

> Plan d'action pour enrichir la plateforme avec des données gratuites.
> Classé par priorité selon VISION2.md (Phase 1 → 2 → 3).
> À mettre à jour au fur et à mesure des intégrations.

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
| Infogreffe | `companies` | ⚠️ Connecteur prêt | Non lancé |
| Pappers | `companies`, `financial_data` | ⚠️ Disponible (payant) | 1% |

---

## Priorité 1 — Impact valorisation immédiat (à faire maintenant)

### 1. DECP — Données Essentielles de la Commande Publique (Marchés publics)

**URL dataset :** https://www.data.gouv.fr/datasets/donnees-essentielles-de-la-commande-publique-consolidees-format-tabulaire
**Téléchargement direct CSV (2 Go) :** `https://www.data.gouv.fr/api/1/datasets/r/22847056-61df-452d-837d-8b8ceadbfc52`
**Téléchargement direct Parquet (197 Mo) :** `https://www.data.gouv.fr/api/1/datasets/r/11cea8e8-df3e-4ed1-932b-781e2635e432`
**Format :** CSV ou Parquet — colonnes standardisées, pas de parsing complexe
**Fréquence :** Quotidienne (retraitement automatique des sources publiques)
**Licence :** Open Data (Licence Ouverte 2.0)
**Lien vision :** Impact direct sur `ValuationCalculator` — bonus "revenus contractualisés"

**Colonnes utiles :**

| Colonne | Description |
|---------|-------------|
| `acheteur_id` | SIRET de l'acheteur public |
| `titulaire_id` | **SIREN ou SIRET du titulaire** (notre cible) |
| `montant` | Montant du marché en € |
| `dureeMois` | Durée du contrat en mois |
| `dateNotification` | Date de notification (début du contrat) |
| `objet` | Libellé du marché (texte libre) |
| `modification_id` | 0 = attribution initiale, >0 = avenant |

**Ce que ça apporte concrètement :**
> Une PME en redressement judiciaire avec un contrat public actif (ex : nettoyage 400 K€/an, 3 ans restants = 1,2 M€ de revenus futurs garantis) a une valorisation radicalement différente. Aujourd'hui `ValuationCalculator` l'ignore. Avec DECP, on ajoute un **bonus "revenus contractualisés"** dans la méthode des multiples et on affiche le carnet de commandes public dans la fiche entreprise.
>
> Signal inversé : une PME qui perd un gros marché public 6 mois avant une procédure BODACC = signal pré-cession fort.

**Plan d'action :**
- [x] Télécharger le Parquet (197 Mo — préférer CSV si Parquet non supporté par PHP) → CSV téléchargé automatiquement par la commande
- [x] Créer table `public_contracts` : `siren`, `montant`, `duree_mois`, `date_notification`, `date_fin_estimee`, `objet`, `acheteur_siret`
- [x] Créer commande `decp:import` pour l'import bulk (options `--dry-run`, `--file`, `--force`)
- [x] Créer cron quotidien (téléchargement du delta ou rechargement complet) → cron à 07h30
- [x] Intégrer dans `ValuationCalculator` : bonus si marchés actifs en cours (×1.05 à ×1.30 selon montant)
- [x] Afficher dans fiche entreprise (section "Contrats publics") → relation `publicContracts()` sur `Company`
- [ ] Ajouter filtre "A des marchés publics actifs" sur page Opportunités

**Effort estimé :** Faible — format standardisé, SIREN présent, CSV direct

---

### 2. Marques et Brevets INPI (Open Data)

**URL portail :** https://data.inpi.fr
**Accès :** Inscription gratuite sur data.inpi.fr → section "Espace Open Data" → FTP
**Serveur FTP marques :** `ftp://www.inpi.net` (identifiants fournis après inscription + licence)
**Format :** XML (structure documentée dans la DocTech Marques disponible sur inpi.fr)
**Fréquence :** Stock complet annuel + delta hebdomadaire (vendredi matin)
**Licence :** Licence INPI Open Data (gratuite, inscription requise)
**Contact licences :** licences@inpi.fr

> ⚠️ **SIREN non systématique** — le SIREN n'est pas obligatoire lors du dépôt de marque. Il est présent pour les entreprises bien structurées, absent pour les dépôts anciens ou les personnes physiques. Jointure à faire sur nom/adresse en fallback.

**Données marques disponibles :**

| Champ | Description |
|-------|-------------|
| `siren` | SIREN du déposant (quand disponible) |
| `nom_marque` | Nom de la marque |
| `classes_nice` | Classes de produits/services (1-45) — comparable au NAF |
| `statut` | `active`, `déchue`, `opposée`, `radiée` |
| `territoire` | France seule vs marque UE (EUIPO) vs internationale |
| `date_depot` | Date de premier dépôt |
| `date_renouvellement` | Date du dernier renouvellement |

**Données brevets disponibles :**

| Champ | Description |
|-------|-------------|
| `siren` | SIREN du titulaire (quand disponible) |
| `titre` | Titre du brevet |
| `statut` | En vigueur, tombé dans le domaine public |
| `cib_code` | Classification Internationale des Brevets (domaine tech) |
| `date_priorite` | Date de la demande initiale |

**Ce que ça apporte concrètement :**
> Une PME tech de 8 personnes en liquidation avec 4 brevets actifs et 2 marques UE vaut 3 à 10× plus qu'une PME identique sans PI. `ValuationCalculator` et `OpportunityScorer` ne le savent pas actuellement.
>
> Cas d'usage fort : les **marques déchues** d'une entreprise en liquidation sont des actifs rachetables séparément (pour ~200–2 000 € via INPI) — une opportunité M&A spécifique à signaler dans la fiche.

**Plan d'action :**
- [ ] Créer compte data.inpi.fr + signer la licence Open Data (gratuit)
- [ ] Télécharger le stock marques via FTP (XML → parser PHP)
- [ ] Créer table `company_trademarks` : `siren`, `nom_marque`, `statut`, `classes_nice`, `territoire`, `date_depot`
- [ ] Créer table `company_patents` : `siren`, `titre`, `statut`, `cib_code`, `date_priorite`
- [ ] Créer commande `inpi:import-marques` (parser XML bulk)
- [ ] Créer commande `inpi:import-brevets`
- [ ] Intégrer dans `ValuationCalculator` : bonus actifs immatériels si marques actives
- [ ] Intégrer dans `OpportunityScorer` : bonus secteur Tech si brevets actifs
- [ ] Afficher dans fiche entreprise (section "Propriété intellectuelle")

**Effort estimé :** Moyen — parsing XML INPI non trivial, mais bien documenté

---

### 3. Nantissements et Privilèges (INPI Open Data — RNE)

**URL portail :** https://data.inpi.fr
**Accès :** data.inpi.fr → compte → "Mes accès API/SFTP" → serveur SFTP entreprises
**URL serveur SFTP :** https://data.inpi.fr/content/editorial/Serveur_ftp_entreprises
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

**Ce que ça apporte concrètement :**
> C'est la **réponse partielle à "quels sont les actifs physiques"**. Quand une PME de BTP nantit son parc de camions en garantie d'un prêt, on le sait publiquement. On connaît :
> 1. **Que l'entreprise possède du matériel de valeur** (elle a pu le donner en garantie)
> 2. **Une estimation basse de sa valeur** (le montant garanti)
> 3. **Son niveau d'endettement réel** (crucial pour la valorisation en liquidation : actif net = actif brut - dettes garanties)
>
> Exemple : PME BTP en liquidation, 3 nantissements sur matériel = 450 K€ → la méthode patrimoniale de `ValuationCalculator` peut s'appuyer sur cette donnée même sans bilan Pappers.

**Plan d'action :**
- [ ] Vérifier que le flux SFTP RNE contient les actes de nantissement (structure JSON à inspecter)
- [ ] Créer table `company_liens` : `siren`, `type`, `montant_garanti`, `creancier`, `date_constitution`, `date_echeance`, `statut`
- [ ] Étendre `inpi:import-formalites` (ou créer `inpi:import-nantissements`) pour extraire ces actes
- [ ] Intégrer dans `ValuationCalculator` : déduire les nantissements actifs de l'actif net estimé
- [ ] Afficher dans fiche entreprise (section "Sûretés et garanties")

**Effort estimé :** Faible — même infrastructure que `inpi:import-formalites` déjà en place

---

## Priorité 2 — Signaux pré-cession et enrichissement sectoriel

### 4. ICPE — Installations Classées pour la Protection de l'Environnement

**URL officielle :** https://www.georisques.gouv.fr/donnees/bases-de-donnees/installations-industrielles
**Téléchargement :** Formulaire sur georisques.gouv.fr (sélection nationale → CSV + Shapefile)
**Format :** CSV (liste des installations) + GeoJSON (avec coordonnées)
**Fréquence :** Quotidienne sur le portail Géorisques
**Licence :** Licence Ouverte 2.0

> ⚠️ Le dataset sur data.gouv.fr (https://www.data.gouv.fr/datasets/base-des-installations-classees-icpe) n'est plus maintenu (dernière mise à jour : février 2021). Utiliser **directement georisques.gouv.fr** pour avoir les données à jour.

**Colonnes disponibles :**

| Colonne | Description |
|---------|-------------|
| `num_siret` | SIRET de l'exploitant |
| `nom_ets` | Nom de l'établissement |
| `regime` | `D` (Déclaration), `E` (Enregistrement), `A` (Autorisation), `S` (Seveso) |
| `etat_activite` | `En activité`, `À l'arrêt`, `En cessation` |
| `lib_activite` | Description de l'activité industrielle |
| `num_dep` | Département |
| `x_lambert`, `y_lambert` | Coordonnées géographiques |

**Régimes et ce qu'ils révèlent :**

| Régime | Signification | Taille implicite |
|--------|--------------|-----------------|
| `D` — Déclaration | Impact faible, procédure légère | Petite installation |
| `E` — Enregistrement | Impact modéré, procédure simplifiée | Installation moyenne |
| `A` — Autorisation | Impact fort, enquête publique requise | Grande installation industrielle |
| `S` — Seveso | Risque majeur, obligations renforcées | Site industriel lourd (chimie, pétrochimie…) |

**Ce que ça apporte concrètement :**
> Une PME avec un site ICPE de régime "Autorisation" ou "Seveso" exploite nécessairement des installations industrielles de grande taille (entrepôts, cuves, chaînes de production). On ne connaît pas la valeur exacte, mais on sait que **l'actif physique est substantiel** — une PME industrielle de régime A ne vaut pas la même chose qu'une PME de services.
>
> Signal double : un site ICPE en "cessation" = passif environnemental potentiel (dépollution) à intégrer comme risque dans la valorisation.

**Plan d'action :**
- [ ] Télécharger le CSV national sur georisques.gouv.fr (sélection "Nationale")
- [ ] Créer table `company_icpe` : `siret`, `siren` (7 premiers chiffres), `regime`, `etat_activite`, `lib_activite`, `num_dep`
- [ ] Créer commande `georisques:import-icpe`
- [ ] Afficher dans fiche entreprise (section "Site industriel")
- [ ] Intégrer dans `ValuationCalculator` : signal "actifs industriels" si régime A ou S actif
- [ ] Intégrer comme filtre sur page Opportunités ("Type : industriel")

**Effort estimé :** Faible — CSV simple, SIRET présent, jointure directe

---

### 5. Journal Officiel (DILA/Légifrance) — Annonces légales

**URL API :** https://api.piste.gouv.fr
**Connecteur :** `DilaConnector` déjà codé et disponible dans le projet
**Format :** API REST OAuth2 (client_id + client_secret dans `.env`)
**Fréquence :** Quotidienne
**Coût :** Gratuit (quota généreux)

**Données disponibles :**
- Convocations d'assemblées générales extraordinaires (AGE)
- Modifications statutaires (objet social, capital, durée)
- Projets de fusion / scission / apport partiel d'actif
- Dissolution amiable (précède souvent la liquidation judiciaire de 6 à 18 mois)

**Ce que ça apporte concrètement :**
> Le BODACC détecte la procédure judiciaire (après le tribunal). Le JO détecte les signaux **avant** : une AGE convoquée pour réduire le capital ou modifier l'objet social précède souvent une cession ou une liquidation de plusieurs mois. C'est le **signal pré-cession le plus fiable disponible en open data** — et le connecteur est déjà codé.

**Plan d'action :**
- [ ] Activer `DilaConnector` en production (ajouter `DILA_CLIENT_ID` et `DILA_CLIENT_SECRET` dans `.env`)
- [ ] Créer service `JournalOfficielService` qui surveille les SIRENs présents dans `companies`
- [ ] Alimenter `procedure_timeline` avec les événements JO
- [ ] Ajouter un score de signal pré-cession basé sur les publications JO récentes

**Effort estimé :** Très faible — connecteur déjà codé, API gratuite

---

### 6. SIRENE Historique — Événements entreprise

**URL API :** https://api.insee.fr (InseeConnector déjà connecté)
**Format :** API REST
**Fréquence :** Temps réel
**Coût :** Gratuit

**Signaux à surveiller :**
- Changement de dirigeant dans les 12 mois avant cession
- Modification de l'objet social
- Réduction de capital
- Changement d'adresse du siège
- Passage en activité réduite (effectifs → 0)

**Plan d'action :**
- [ ] Identifier les endpoints SIRENE retournant l'historique des modifications
- [ ] Créer service `SignauxPreCessionService`
- [ ] Stocker dans nouvelle table `company_events`
- [ ] Créer score "probabilité de cession" basé sur les signaux

**Effort estimé :** Moyen

---

## Priorité 3 — Benchmarks sectoriels (Phase 2 SaaS)

### 7. INSEE ESANE — Statistiques structurelles d'entreprises

**URL dataset :** https://www.data.gouv.fr/datasets/statistiques-annuelles-d-entreprises-esane
**URL fiches sectorielles :** https://www.insee.fr/fr/statistiques/7763898
**Format :** CSV agrégé par code NAF (données publiques) — fichiers FARE individuels via CASD (accès sécurisé réservé chercheurs)
**Fréquence :** Annuelle
**Millésime disponible :** 2021 (le millésime 2022 est retardé en 2026 à cause de la révision NAF)

> ⚠️ **Distinction importante :**
> - **Données ESANE agrégées** (data.gouv.fr) : moyennes et médianes par secteur NAF — **publiques et directement utilisables**
> - **Fichier FARE individuel** (entreprise par entreprise) : accès via CASD (Centre d'Accès Sécurisé aux Données) — réservé aux chercheurs accrédités, **pas utilisable ici**

**Colonnes utiles (données agrégées par NAF) :**

| Colonne | Description |
|---------|-------------|
| `code_naf` | Code NAF à 4 positions |
| `ca_median` | Chiffre d'affaires médian (€) |
| `ebe_median` | EBE médian (Excédent Brut d'Exploitation) |
| `taux_marge_median` | Taux de marge opérationnelle médian (%) |
| `effectifs_median` | Effectifs médians |
| `nb_entreprises` | Nombre d'entreprises dans l'échantillon |

**Ce que ça apporte concrètement :**
> Aujourd'hui `ValuationCalculator` utilise des multiples fixes codés en dur (ex : secteur tech = ×8 EBE). Avec les données ESANE, on utilise les **vrais ratios financiers observés par secteur NAF** mis à jour chaque année. Une PME de services informatiques (6201Z) se compare aux vrais ratios de son secteur, pas à une moyenne générique.
>
> C'est aussi la base des benchmarks "votre entreprise vs le marché" prévus en Phase 2 SaaS.

**Plan d'action :**
- [ ] Télécharger les fichiers CSV ESANE agrégés sur data.gouv.fr ou les fiches sectorielles insee.fr
- [ ] Créer table `sector_benchmarks` : `naf_code`, `ca_median`, `ebe_median`, `taux_marge`, `effectifs_median`, `annee`
- [ ] Créer commande `insee:import-esane`
- [ ] Remplacer les multiples codés en dur dans `ValuationCalculator` par des lookups `sector_benchmarks`
- [ ] Afficher dans l'analyse sectorielle du Module Cessions

**Effort estimé :** Moyen — format CSV multi-fichiers, mais données stables une fois importées

---

### 8. RNCS — Historique dépôts de comptes

**URL :** https://opendata-rncs.inpi.fr
**Format :** CSV
**Fréquence :** Annuelle

**Données disponibles :**
- Date du dernier dépôt de comptes
- Retard par rapport à l'obligation légale
- Type de comptes déposés (complets / simplifiés / consolidés)

**Ce que ça apporte :**
> Un retard de dépôt de comptes est l'un des premiers signaux de difficulté financière — l'entreprise n'a plus les moyens de payer un expert-comptable ou elle fuit l'obligation légale. Ce signal précède souvent la procédure BODACC de 12 à 24 mois.

**Plan d'action :**
- [ ] Télécharger le fichier RNCS open data
- [ ] Ajouter colonnes `dernier_depot_comptes`, `retard_depot` sur `companies`
- [ ] Intégrer comme signal dans le scoring (pénalité si retard)
- [ ] Afficher dans fiche entreprise

**Effort estimé :** Faible

---

## ⚠️ Source retirée de la roadmap : RBE (Bénéficiaires Effectifs)

**Statut :** ❌ Plus accessible en open data depuis le 31 juillet 2024

**Contexte :** Suite à l'arrêt CJUE du 22 novembre 2022 (affaires C-37/20 et C-601/20), la Cour a jugé que l'accès public au RBE violait les articles 7 et 8 de la Charte des droits fondamentaux (vie privée + protection des données). La France a appliqué cette décision le 31 juillet 2024 — renforcé par la loi du 30 avril 2025.

**Situation actuelle :**
- L'accès est désormais réservé aux personnes justifiant d'un **intérêt légitime** (journalistes, chercheurs en transparence financière, entités réglementées anti-blanchiment)
- Il faut soumettre un formulaire à l'INPI avec justificatifs
- Les données ne sont plus disponibles sur data.inpi.fr ni sur Infogreffe
- **Pas compatible avec une intégration automatisée**

**Alternative :** Les dirigeants légaux sont déjà disponibles via `company_officers` (INPI Formalités importé en avr 2026). Pour l'actionnariat, utiliser les données de capital social importées via `inpi:import-formalites`.

---

## Ce qui n'existe PAS en open data (actifs physiques)

> **Véhicules, machines, stock, outillage détaillé → aucune source open data française ne publie ces données.**

| Ce qu'on cherche | Ce qu'on peut avoir | Source |
|-----------------|---------------------|--------|
| Véhicules de société | ❌ SIV non public (réservé aux autorités) | — |
| Bâtiments / foncier possédé | Transactions historiques (DVF) mais pas la propriété courante | data.gouv.fr/DVF |
| Machines / outillage | Nantissements sur matériel (valeur approchée si gagé) | INPI (Priorité 1.3) |
| Installations industrielles | ICPE (existence et taille, pas la valeur) | Géorisques (Priorité 2.1) |
| Capacité de production approchée | Marchés publics attribués (proxy revenus) | DECP (Priorité 1.1) |

Pour les actifs physiques précis, les seules sources restantes sont :
- Bilan comptable complet (Pappers payant, ou INPI Comptes annuels déjà importés pour les entreprises qui déposent)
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
| Date de naissance | ✅ Déjà importé via `inpi:import-formalites` | INPI |
| Capital social | ✅ Déjà importé via `inpi:import-formalites` | INPI |
| Nom + prénom dirigeant | ✅ `company_officers` déjà peuplé | INPI |

---

## Ordre d'intégration recommandé (mis à jour mai 2026)

```
Semaine 1    →  DECP Marchés publics (Priorité 1.1)
                Effort : faible — CSV direct, SIREN présent
                Impact : ValuationCalculator + signal revenus récurrents

Semaine 2    →  Nantissements INPI (Priorité 1.3)
                Effort : faible — même pipeline que formalités déjà importées
                Impact : actifs physiques approchés + valorisation liquidation

Semaine 3    →  Marques + Brevets INPI (Priorité 1.2)
                Effort : moyen — parsing XML INPI, inscription FTP
                Impact : actifs immatériels + valorisation tech

Semaine 4    →  Journal Officiel DILA (Priorité 2.2)
                Effort : quasi nul — connecteur déjà codé
                Impact : signaux pré-cession avant BODACC

Semaine 5    →  ICPE Géorisques (Priorité 2.1)
                Effort : faible — CSV simple, SIRET présent
                Impact : identification actifs industriels

Semaine 6-7  →  SIRENE Historique (Priorité 2.3)
                Effort : moyen
                Impact : score probabilité de cession

Semaine 8    →  INSEE ESANE benchmarks (Priorité 3.1)
                Effort : moyen
                Impact : multiples valorisation sectoriels réels

Semaine 9    →  RNCS dépôts de comptes (Priorité 3.2)
                Effort : faible
                Impact : signal difficulté précoce + scoring
```

---

## Ce qui n'est PAS dans ce fichier

Sources déjà intégrées → voir `CLAUDE.md` section 11 "Sources de données".
Sources payantes (Pappers) → disponibles mais non activées, voir `config/services.php`.
Décisions d'architecture → voir `DECISIONS.md`.

---

*Créé le 2026-04-10 — Mis à jour le 2026-05-04 :*
*Ajout DECP (URLs directes de téléchargement + colonnes), Marques/Brevets INPI (format XML, accès FTP, caveat SIREN), Nantissements (pipeline RNE), ICPE (URL correcte georisques.gouv.fr — data.gouv.fr obsolète), ESANE (distinction données publiques agrégées vs FARE sécurisé), RBE retiré (accès fermé depuis juil. 2024 — arrêt CJUE 2022 + loi avr. 2025), sections "ce qui n'existe pas en open data" ajoutées.*
