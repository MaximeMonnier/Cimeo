# ÉTUDE — Enrichissement de données payant pour Cimeo

> Étude comparative des sources de données payantes intégrables à la plateforme M&A Cimeo.
> Objectif : déterminer **quels services payants** valent l'investissement, **ce qu'ils débloquent**,
> et **combien coûterait l'enrichissement** — par module (Reprise, Cessions, Vendeur) et au global.
>
> Rédigé le 2026-06-01. Tous les tarifs sont des **ordres de grandeur** à confirmer par devis
> (les fournisseurs B2B financiers ne publient pas leurs prix — voir §8 Sources).

---

## 1. Résumé exécutif

La plateforme repose aujourd'hui à **~95 % sur des sources publiques gratuites** (BODACC, SIRENE, Annuaire Entreprises, INPI, INPI Open Data, DataInfogreffe, DECP, Légifrance). Ces sources couvrent **très bien l'identité légale, le secteur, les procédures et la géographie**, mais laissent **trois trous structurels** qui limitent directement la valeur métier :

| Trou data | Couverture actuelle | Conséquence métier | Comblé par |
|-----------|---------------------|--------------------|------------|
| **A. Financiers à jour (CA, bilan, ratios)** | **6,1 %** — 13 987 sociétés (INPI 44 709 lignes + DataInfogreffe 8 131). **0 via Pappers** (jamais activé) | 2 des 3 méthodes de valorisation **bloquées** ; scoring sans dimension financière. ⚠️ Sur le périmètre **cessions**, la couverture tombe à **0,3 %** — non par manque de données mais par **trou de jointure** (voir §2.3 A) | Pappers / Infogreffe / Altares / Ellisphere |
| **B. Contacts dirigeants (email, téléphone)** | **0 %** | **Outreach direct impossible** — on détecte les cibles mais on ne peut pas les joindre | SocieteInfo / Dropcontact / Kaspr / Pappers |
| **C. Multiples M&A réels (par secteur)** | 0 % — multiples **codés en dur** dans `ValuationCalculator` | Valorisations à ±50 %, peu crédibles face à un investisseur | Epsilon Research (EMAT / Argos) |

**Recommandation centrale : ne PAS enrichir les 373 830 entreprises exhaustivement.** Ce serait coûteux (~56–112 k€ rien que pour les financiers) et inutile : >90 % du stock ne sera jamais actionné. La stratégie ROI est **l'enrichissement ciblé par score** (financiers Pappers sur les meilleures opportunités) + **deux abonnements transverses** (contacts B2B + multiples M&A) qui profitent à toute la plateforme pour un budget modeste.

- **Étape 0 — gratuite et prioritaire** : rattacher les **143 834 SIREN cédants absents de `companies`**. Le CA existe déjà pour 13 987 sociétés mais n'est pas joignable depuis les cessions. **À faire avant de payer quoi que ce soit.**
- **Quick win immédiat (~50–500 €)** : activer Pappers sur le top des opportunités → débloque la valorisation CA + patrimoniale.
- **Coût d'un enrichissement financier exhaustif (les 3 modules)** : **~56 000 à 112 000 €** one-shot (voir §6).
- **Budget annuel recommandé (stratégie ciblée)** : **~3 000 à 8 000 €/an**, couvrant 95 % de la valeur d'un enrichissement total.

---

## 2. État actuel des données (rappel)

### 2.1 Volumes par module

> Volumes **remesurés en SQL le 12 août 2026** (base dev, snapshot 8 juin 2026). Les valeurs de la
> version précédente (47 119 / 184 583 / 482) étaient périmées — voir `CLAUDE.md` §8.4.

| Module | Périmètre | Volume | Scorés | Valorisés | Financiers |
|--------|-----------|--------|--------|-----------|------------|
| **Reprise** | Procédures judiciaires (`is_target=true`) | **35 254** | 35 049 (99 %) | 23 795 (68 %) | — |
| **Vendeur** | Signaux pré-cession (24 mois) | **177 849** scorés | 177 849 (100 %) | — | — |
| **Cessions** | Cessions de fonds BODACC 2022-2025 | **175 854** (155 446 SIREN) | — | — | **0,3 %** (528) |
| **Univers unique à enrichir** | `companies` (Reprise + Vendeur) | **229 996** | | | 13 987 (6,1 %) |

> ⚠️ Les 155 446 SIREN cédants sont **majoritairement hors de `companies`** (7,5 % de recouvrement
> seulement) — c'est ce qui écrase leur taux de financiers à 0,3 %, pas une absence de données.

### 2.2 Ce qui est déjà bien couvert (gratuit — ne rien racheter)

| Donnée | Source gratuite | Couverture |
|--------|-----------------|------------|
| Identité légale (SIREN, nom, forme, NAF, capital, date création) | SIRENE / INSEE | ~90–98 % |
| Adresse + géolocalisation | Annuaire Entreprises + API BAN | 76 % / 62 % |
| Effectifs | Annuaire Entreprises | 71 % |
| Procédures collectives (type, date, raisons, timeline) | BODACC + Légifrance | 95–100 % |
| Dirigeants + capital + date naissance | INPI (API + Open Data) | 24 % sur `companies` — mais **85,9 %** sur le périmètre cessions (`bodacc_scan`), 84,7 % en 2025 |
| Marchés publics actifs | DECP / data.gouv | bonus valorisation |
| Annonces de cession | JAL + Greffe + Transentreprise | 333 annonces |

> ⚠️ **Pappers est largement redondant** sur l'identité légale, le NAF, l'adresse, le capital — tout cela est déjà gratuit. Pappers n'a de valeur que pour **les financiers, les bénéficiaires effectifs et les comptes annuels récents**.

### 2.3 Les trois trous (détail)

**A — Financiers.** `financial_data` couvre **13 987 sociétés (6,1 %)** — et non 1,3 % comme indiqué
jusqu'au 12/08/2026. Les imports INPI Open Data (44 709 lignes) et DataInfogreffe (8 131) ont
largement comblé le trou ; **Pappers n'a jamais été activé** (0 ligne `source='pappers'`). Ces imports
restent des **stocks figés one-shot** (pas de flux continu, latence 6+ mois).

> 🔑 **Le vrai blocage est ailleurs.** Sur le périmètre **cessions**, seules 528 entreprises (0,3 %)
> ont un CA — non par manque de données, mais parce que **7,5 % seulement des SIREN cédants existent
> dans `companies`**, table à laquelle `financial_data` est rattachée via `company_id`. Rattacher les
> cédants à `companies` est **gratuit** et débloquerait le CA sur les 13 987 sociétés déjà enrichies.
> À faire **avant** d'envisager tout achat Pappers.

Conséquence dans [`ValuationCalculator`](app/Services/Valuation/ValuationCalculator.php) :

| Méthode de valorisation | Donnée requise | Statut |
|-------------------------|----------------|--------|
| Multiples effectifs | `effectifs > 0` | ✅ opérationnelle (71 %) |
| Multiples CA | `financial_data.revenue` | ⚠️ **bloquée (6,1 % de `companies`, 0,3 % des cessions)** |
| Patrimoniale | `total_assets` + `total_liabilities` | ⚠️ **bloquée** — 45 303 lignes avec bilan, mais même trou de jointure |

**B — Contacts.** Email/téléphone du dirigeant = **0 %**, et c'est structurel : aucune source publique (INPI, BODACC, SIRENE) ne les diffuse. C'est le **blocage n°1 du business développement** : on identifie les vendeurs/cibles mais on ne peut pas les contacter.

**C — Multiples M&A.** Les coefficients de valorisation (Tech ×1,5 CA, Commerce ×0,4…) sont **codés en dur**, sans ancrage sur des transactions réelles. Une base de multiples sectoriels (Epsilon/Argos) rendrait les valorisations défendables.

---

## 3. Catalogue des services payants

Quatre familles. Pour chacune : ce qu'elle apporte, le modèle de prix, la pertinence pour Cimeo.

### Famille 1 — Données financières & légales enrichies

| Service | Données clés | Modèle de prix | Pertinence Cimeo |
|---------|--------------|----------------|------------------|
| **Pappers API** ⭐ | CA, résultat, bilan, EBITDA, capitaux propres, ratios, **bénéficiaires effectifs**, comptes annuels, actes, statuts | Système de **crédits** : 100 gratuits, puis Pay-As-You-Go (~0,10 €/crédit, sans expiration) ou abonnement mensuel/annuel (dégressif au volume). Les comptes annuels consomment des crédits supplémentaires. | ⭐⭐⭐ **Le meilleur rapport qualité/prix.** Déjà intégré (`ClaudeConnector` mis à part, le pipeline Pappers existe). API REST simple, paiement à l'usage, idéal pour enrichissement ciblé par score. |
| **DataInfogreffe Open Data** | CA, résultat, effectifs (chiffres clés annuels officiels) | **Gratuit** (inscription opendata.datainfogreffe.fr), import CSV manuel | ⭐⭐ Déjà utilisé en stock. À **re-télécharger chaque début d'année** (procédure annuelle déjà documentée) — gratuit, à automatiser plutôt qu'à payer. |
| **Infolegale API** | Identité, éléments financiers, liens capitalistiques, data management ERP/CRM | Sur devis (contrat B2B) | ⭐ Recoupe Pappers. Intéressant surtout pour les **liens capitalistiques** (groupes, filiales) si besoin futur. |
| **Societe.com / Infonet** | Fiches, bilans, scores | Sur devis / pay-per-report | ⭐ Redondant avec Pappers, prix généralement moins compétitif en API. |

### Famille 2 — Scoring de risque & défaillance prédictive

| Service | Données clés | Modèle de prix | Pertinence Cimeo |
|---------|--------------|----------------|------------------|
| **Altares (Dun & Bradstreet France)** | Score de défaillance prédictif, DUNS, **liens groupes**, benchmarks sectoriels, 225 M+ entreprises mondiales | Licence entreprise **sur devis** (typiquement plusieurs k€/an, souvent flat-file ou API au volume) | ⭐⭐ Le **score de défaillance** est un signal fort pour le Module Vendeur (probabilité de difficulté → de cession) et pour qualifier le risque d'une reprise. Cher : à réserver si volume d'usage justifié. |
| **Ellisphere** | Score 1–10 (algorithme prédictif : taille, ancienneté, secteur, antériorité dirigeant), renseignement commercial | Sur devis | ⭐⭐ Équivalent français d'Altares. Score normalisé exploitable directement comme critère de scoring. |
| **Creditsafe** | Notation A→E (proba défaillance 12 mois), 400 M+ entreprises, forte couverture Europe | Sur devis (abonnement annuel + volume de rapports) | ⭐⭐ Notation simple A–E facile à intégrer. Bon si dimension internationale visée. |
| **Coface / Allianz Trade** | Scores assurance-crédit | Sur devis | ⭐ Orienté assurance-crédit, moins pertinent pour M&A. |

> Ces quatre acteurs **ne publient aucun tarif** : tout passe par un commercial. Compter un **engagement annuel** (ordre de grandeur 5–30 k€/an selon volume et profondeur), pas du paiement à l'acte. À n'envisager qu'une fois le besoin prouvé.

### Famille 3 — Contacts dirigeants (outreach B2B)

| Service | Données clés | Modèle de prix | Pertinence Cimeo |
|---------|--------------|----------------|------------------|
| **SocieteInfo** ⭐ | 11 M entreprises FR + **emails, sites, réseaux sociaux détectés sur le web**, RGPD | À partir de **29 €/mois** (300 crédits Starter), API disponible, paliers supérieurs au volume | ⭐⭐⭐ Spécialisé entreprises **françaises** + API + RGPD. Le meilleur fit pour mapper SIREN → contact. |
| **Dropcontact** ⭐ | Emails pro vérifiés, enrichissement + nettoyage CRM, 100 % RGPD (France) | **16 €/mois** (1 000 crédits) → **149 €/mois** (20 000 crédits) | ⭐⭐⭐ Très bon rapport qualité/prix pour générer/vérifier des emails. RGPD natif (important pour cibler des dirigeants français). |
| **Kaspr** | Numéros directs + emails via LinkedIn | Abonnement + crédits | ⭐⭐ Fort sur le **téléphone direct**, complément de Dropcontact. Dépend de la présence LinkedIn du dirigeant. |
| **Lusha / FullEnrich / Pharow** | Emails + téléphones B2B, waterfall multi-sources | Abonnement + crédits | ⭐ Alternatives ; FullEnrich fait du « waterfall » (interroge plusieurs fournisseurs) — bon taux de complétion mais plus cher. |

> **RGPD :** cibler des dirigeants de PME pour une proposition de rachat est un usage B2B légitime (intérêt légitime), mais impose registre de traitement, mentions d'information et droit d'opposition. Privilégier les fournisseurs **français RGPD-natifs** (SocieteInfo, Dropcontact).

### Famille 4 — Multiples & comparables M&A (valorisation)

| Service | Données clés | Modèle de prix | Pertinence Cimeo |
|---------|--------------|----------------|------------------|
| **Epsilon Research (EMAT-PME)** ⭐ | **Multiples sur 7 000+ transactions PME européennes (1–50 M€)**, par secteur | Abonnement analyste (sur devis, quelques k€/an) | ⭐⭐⭐ La **seule source qui corrige le trou C** : remplace les multiples codés en dur par des multiples réels par secteur. Bénéfice transverse à toutes les valorisations. |
| **Indice Argos® mid-market** | Multiple médian EBITDA zone euro, publié trimestriellement (8,3× EBITDA au T4 2025) | Publication **gratuite** (consultable) ; détail via Epsilon | ⭐⭐ Référence macro gratuite pour calibrer un multiple EBITDA de base — exploitable sans abonnement. |
| **Observatoire CNCC/CNOEC (Epsilon)** | Valeur des moyennes entreprises FR (15–50 M€) | Publication gratuite (PDF annuel) | ⭐ Benchmark gratuit, utile en référence documentaire. |
| **PitchBook / Mergermarket / BvD Zephyr** | Bases mondiales de deals M&A | Licence premium (10–30 k€+/an) | ❌ Surdimensionné pour des PME françaises en difficulté. À écarter. |

---

## 4. Matrice « trou → service → ce que ça débloque »

| Trou | Service recommandé | Coût indicatif | Ce que ça permet concrètement |
|------|--------------------|----------------|-------------------------------|
| **A. Financiers** | **Pappers API** (ciblé par score) | Pay-as-you-go ~0,10–0,30 €/entreprise | Débloque valorisation **multiples CA** + **patrimoniale** ; ajoute une dimension financière au scoring ; comptes annuels pour pré-due-diligence ; **bénéficiaires effectifs** (qui contrôle réellement) |
| **B. Contacts** | **SocieteInfo** ou **Dropcontact** | 16–149 €/mois | Email + téléphone du dirigeant → **outreach direct** (proposition de reprise/rachat), passage de 0 % à 50–70 % de cibles joignables |
| **C. Multiples** | **Epsilon Research** (+ Argos gratuit) | quelques k€/an (ou 0 € via Argos seul) | Valorisations **crédibles** ancrées sur transactions réelles ; précision ±50 % → ±20 % ; argument commercial face aux investisseurs |
| **(bonus) Risque** | **Ellisphere** ou **Creditsafe** | sur devis, 5–30 k€/an | Score de défaillance prédictif → affine le scoring Vendeur et le risque de reprise. **Optionnel**, à ne lancer que si le besoin est prouvé. |

---

## 5. Pertinence par module

| Service | Reprise (47k) | Vendeur (184k) | Cessions | Verdict |
|---------|:---:|:---:|:---:|---------|
| **Pappers (financiers)** | ⭐⭐⭐ valorisation + DD | ⭐⭐ profil financier vendeur | ⭐⭐ prix vs fondamentaux | **À activer en ciblé** |
| **Contacts (SocieteInfo/Dropcontact)** | ⭐⭐ contacter repreneurs/mandataires | ⭐⭐⭐ contacter le dirigeant vendeur | ⭐ — | **À activer (Vendeur prioritaire)** |
| **Epsilon (multiples)** | ⭐⭐⭐ valorisation | ⭐⭐ estimation prix de cession | ⭐⭐⭐ benchmark prix réels | **Transverse — fort levier** |
| **Altares/Ellisphere (risque)** | ⭐⭐ risque reprise | ⭐⭐⭐ signal pré-difficulté | ⭐ — | **Optionnel / phase 2** |

---

## 6. Chiffrage — « enrichir TOUTES les données »

### 6.1 Scénario exhaustif (tout le stock, one-shot)

Hypothèse : enrichissement financier Pappers complet (fiche + comptes + dirigeants + bénéficiaires) sur l'univers unique.

| Périmètre | Volume | Coût Pappers (0,15 €/ent. moy.) | Coût haut (0,30 €/ent.) |
|-----------|--------|---------------------------------|-------------------------|
| `companies` (Reprise 35 254 + Vendeur) | 229 996 | ~34 500 € | ~69 000 € |
| Cédants **hors** `companies` | 143 834 | ~21 600 € | ~43 200 € |
| **Total financiers (one-shot)** | **373 830** | **~56 100 €** | **~112 100 €** |

> ⚠️ **Révision à la hausse (12/08/2026).** L'estimation précédente (~36 000 €) supposait que les
> cessions étaient « largement chevauchantes » avec `companies` et ne comptait que ~10 000 entreprises
> à ce titre. La mesure montre l'inverse : **143 834 SIREN cédants sont absents de `companies`**, soit
> +62 % de volume à enrichir. Raison de plus pour ne **pas** partir sur un enrichissement exhaustif.

> Fourchette selon ce qu'on tire par entreprise (une fiche simple ≈ 1 crédit ; comptes annuels + actes = crédits supplémentaires) et la **remise de volume** négociée en abonnement annuel (le tarif unitaire baisse fortement au-delà de 100 k crédits). À noter : **beaucoup d'entreprises en liquidation n'ont pas de comptes déposés récents** → une partie des appels ne ramènera rien (crédit consommé pour rien).

À cela s'ajouteraient, pour un enrichissement « total » :

| Poste | Coût annuel |
|-------|-------------|
| Contacts B2B (volume élevé, ex. Dropcontact 20k crédits) | ~1 800 €/an (149 €/mois) |
| Multiples M&A (Epsilon, abonnement) | ~3 000–6 000 €/an |
| Scoring risque (Ellisphere/Altares, optionnel) | ~5 000–30 000 €/an |

**Coût total d'un enrichissement vraiment exhaustif : ~60 000 à 140 000 € la première année.** Techniquement faisable, mais **mauvais ROI** : la grande majorité des 373 830 entreprises ne sera jamais traitée commercialement.

### 6.2 Scénario ciblé recommandé (95 % de la valeur, ~5 % du coût)

| Action | Volume | Coût |
|--------|--------|------|
| **Rattachement cédants → `companies`** (débloque le CA existant) | 143 834 | **0 €** — chantier interne, à faire **en premier** |
| **Pappers** sur opportunités score ≥ 60 (Reprise) | **19 275** (mesuré) | ~2 900–5 800 € one-shot |
| **Pappers** sur vendeurs score ≥ 70 (Vendeur) | **2 205** (mesuré) | ~330–660 € one-shot |
| **DataInfogreffe** (re-import annuel gratuit) | tout le stock | **0 €** |
| **Dropcontact / SocieteInfo** (contacts, à la demande) | ~5 000/an | ~1 000–1 800 €/an |
| **Argos Index** (multiple EBITDA de base) | — | **0 €** |
| **Epsilon EMAT** (multiples sectoriels) | — | ~3 000–6 000 €/an |
| **TOTAL année 1** | | **~7 000–14 000 €** |
| **TOTAL régime de croisière** | | **~3 000–8 000 €/an** |

Ce scénario débloque **les trois trous** (valorisation CA/patrimoniale, contacts, multiples réels) pour une fraction du coût exhaustif.

### 6.3 Quick win (à faire en premier — ~50 à 500 €)

Activer Pappers sur le **top 500 à 3 000 opportunités** (`opportunities:enrich --min-score=60`, pipeline déjà existant). Coût ~50–300 €. Effet immédiat : valorisation multiples CA + patrimoniale opérationnelles, mesure du taux réel de complétion avant d'engager plus.

---

## 7. Recommandations & feuille de route

| Phase | Action | Coût | Débloque |
|-------|--------|------|----------|
| **0a — Gratuit, prioritaire** | **Rattacher les 143 834 SIREN cédants à `companies`** (7,5 % de recouvrement aujourd'hui) + lancer `bodacc:enrich-sirene --year=2022/2023` (historique à 16,6 %) | **0 €** | Rend joignables les financiers déjà en base (13 987 sociétés) + rend l'historique 2022-2023 exploitable |
| **0b — Gratuit d'abord** | Automatiser le re-import annuel DataInfogreffe + relancer enrichissement INPI Open Data ; intégrer l'Argos Index comme multiple EBITDA de base | **0 €** | Financiers partiels + multiple de référence sans rien payer |
| **1 — Quick win** | Pappers sur top opportunités (score ≥ 60), mesurer le taux de complétion | ~50–500 € | Valorisation CA + patrimoniale |
| **2 — Outreach** | Dropcontact **ou** SocieteInfo (commencer petit, 16–29 €/mois), brancher sur la fiche entreprise + Module Vendeur | ~200–1 800 €/an | Email/téléphone dirigeant → contact direct |
| **3 — Crédibilité valorisation** | Abonnement Epsilon EMAT, remplacer les multiples codés en dur par des multiples sectoriels réels | ~3 000–6 000 €/an | Valorisations défendables ±20 % |
| **4 — Optionnel** | Pilote Ellisphere/Creditsafe (score défaillance) si le besoin est prouvé | sur devis | Signal de risque prédictif |

**Principe directeur :** épuiser le gratuit (phase 0) → payer à l'usage et au ciblé (phases 1–2) → ne s'engager sur des abonnements annuels (phases 3–4) qu'une fois la valeur démontrée. Ne jamais enrichir le stock entier « par principe ».

---

## 8. Sources

Tarifs vérifiés en juin 2026. Les fournisseurs financiers B2B (Altares, Ellisphere, Creditsafe, Infolegale) ne publient pas de grille — chiffres = ordres de grandeur marché, à confirmer par devis.

- [API Pappers — page officielle](https://www.pappers.fr/api) · [Documentation API v2](https://www.pappers.fr/api/documentation) — système de crédits, Pay-As-You-Go, comptes/dirigeants/bénéficiaires effectifs
- [Pappers — guide & alternatives 2026 (SphereScout)](https://www.spherescout.io/fr/blog/pappers-guide-2025/)
- [Fournisseurs d'informations financières — guide 2026 (LeanPay)](https://www.leanpay.io/blog/fournisseur-informations-financieres-guide-2025) — Altares, Ellisphere, Creditsafe, Infolegale, Coface
- [Ellisphere — site officiel](https://www.ellisphere.com/) · [Score de défaillance Ellipro (PDF)](https://www.ellisphere.com/uploads/pdf/ScoreEllipro_Ellisphere.pdf) — score 1–10
- [Creditsafe — rapports de solvabilité](https://www.creditsafe.com/fr/fr/solutions-gestion-du-risque/rapports-de-solvabilite/rapports-de-solvabilite-international.html) — notation A→E, 400 M+ entreprises
- [Étude Altares défaillances T1 2026](https://www.altares.com/2026/04/14/etude-altares-defaillances-et-sauvegardes-dentreprises-1er-trimestre-2026/)
- [SocieteInfo — enrichissement B2B](https://en.societeinfo.com/) · [Coût de l'API SocieteInfo](https://tutoriels.societeinfo.com/knowledge/combien-co%C3%BBte-lutilisation-de-lapi-1) — dès 29 €/mois, 11 M entreprises FR
- [Dropcontact — tarifs & enrichissement](https://www.dropcontact.com/job-tracking-and-enrichment) — 16 €/mois (1 000 crédits) à 149 €/mois (20 000)
- [Top 8 outils enrichissement B2B 2026 (Foxeet)](https://foxeet.fr/contenu/top-enrichissement-b2b-fullenrich-kaspr) — Kaspr, Lusha, FullEnrich
- [Infolegale — API informations entreprises](https://ofr.infolegale.fr/api-sur-les-informations-des-entreprises-francaises)
- [Epsilon Research — base EMAT (multiples de transactions PME)](https://www.epsilon-research.com/Services/EMATfr) — 7 000+ transactions européennes 1–50 M€
- [Indice Argos® mid-market](https://www.epsilon-research.com/Market/Argosfr) — multiple médian 8,3× EBITDA (T4 2025)
- [Observatoire de la valeur des moyennes entreprises (CNCC/Epsilon, PDF)](https://cdn.cncc.fr/download/plaquette-observatoire-2024s1-epsilon.pdf)

---

> Méthodologie : cartographie des données réalisée sur le code (`app/Models/`, `app/Services/Valuation/ValuationCalculator.php`, migrations) + `CLAUDE.md` / `REPRISE.md` / `VENTE.md`. Tarifs issus de recherche web (juin 2026) — à confirmer par devis avant engagement.
>
> Dernière mise à jour : 2026-08-12 — **volumes remesurés en SQL** (base dev, snapshot 8 juin 2026), la version de juin 2026 s'appuyait sur les chiffres de `CLAUDE.md` qui étaient faux. Corrections : trou A requalifié (financiers à **6,1 %** et non 1,3 % — 13 987 sociétés via INPI + DataInfogreffe, **0 via Pappers, jamais activé**) ; §2.1 volumes par module (35 254 / 177 849 / 175 854) ; §6.1 chiffrage exhaustif **révisé à la hausse** (~36 k€ → **~56–112 k€**, car 143 834 cédants sont hors `companies` et non ~10 000) ; §6.2 volumes ciblés mesurés (score ≥ 60 → **19 275**, vendeurs ≥ 70 → **2 205**). **Nouvelle conclusion structurante :** le blocage n° 1 sur le CA n'est pas un manque de données mais un **trou de jointure** — 7,5 % seulement des SIREN cédants existent dans `companies`. Phase 0a ajoutée (gratuite, prioritaire) avant tout achat. Détail des écarts : `CLAUDE.md` §8.4.
