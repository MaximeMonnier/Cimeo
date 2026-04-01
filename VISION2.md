# VISION2.md — Vision alternative & recommandations stratégiques

> Rédigé après analyse complète du code existant, de VISION.md et de la roadmap CLAUDE.md.
> Ce document ne remplace pas VISION.md — il le complète et propose des ajustements.

---

## 1. Point de départ : la vraie force du projet

La plupart des plateformes M&A de PME (Fusacq, Cession-PME, Transact, CessionPME.com) souffrent du même problème : elles sont des **petites annonces améliorées**. Elles attendent que le vendeur vienne publier son annonce, que l'acheteur vienne chercher.

Ce projet a une asymétrie unique que peu de concurrents peuvent répliquer facilement :

> **La donnée BODACC en temps réel, scorée, qualifiée, enrichie et contextualisée.**

Des milliers de cessions réelles chaque année, avec secteur NAF, géographie, capital social, signaux pré-cession — sans que le vendeur ait besoin de créer un compte. C'est un **avantage défendable** (moat) si on construit dessus intelligemment.

La proposition de valeur doit donc être :

> *"Cimeo est le Bloomberg du M&A de PME — nous détectons les opportunités avant tout le monde, les qualifions automatiquement, et alertons les investisseurs en temps réel."*

La marketplace vient ensuite. La donnée vient d'abord.

---

## 2. Pourquoi ne pas partir directement sur la marketplace

VISION.md propose une marketplace complète dès le départ (vendeurs + acheteurs + experts). C'est une ambition légitime, mais elle présente trois risques structurels :

### Le problème "chicken and egg"
Sans vendeurs, les acheteurs ne viennent pas. Sans acheteurs, les vendeurs ne publient pas. Toutes les marketplaces B2B spécialisées ont mis 3 à 5 ans à résoudre ce problème. La plupart échouent.

**La solution ici :** tu as déjà des "vendeurs" sans qu'ils créent un compte — le BODACC en publie des milliers chaque année. Commence par monétiser ça auprès des acheteurs avant de construire le côté vendeur.

### Le positionnement légal
Les intermédiaires en cession de fonds de commerce et de titres de sociétés sont encadrés en France (carte T pour l'immobilier commercial, statut d'agent d'affaires pour les fonds). Avant de proposer une mise en relation transactionnelle, il faut clarifier le positionnement légal de la plateforme pour éviter d'être qualifié d'intermédiaire non autorisé.

**La solution ici :** rester sur de l'intelligence de marché et de l'introduction (non transactionnel) en Phase 2-3, et s'appuyer sur des partenaires réglementés (notaires, avocats, experts-comptables) pour la Phase 4.

### La qualification des acheteurs
N'importe qui peut se déclarer "investisseur". Sans qualification minimale (capacité financière, historique d'acquisition, secteur cible), les vrais vendeurs ne feront pas confiance à la plateforme. Un vendeur de PME à 500 K€ ne veut pas recevoir des demandes de curieux sans moyens.

---

## 3. Roadmap en 4 phases

### Phase 1 — Intelligence de marché (80% réalisée)

**Objectif :** construire la meilleure base de données M&A de PME en France.

- [x] Pipeline BODACC → enrichissement → scoring → valorisation
- [x] Module Reprise (procédures collectives)
- [x] Module Cessions (analyse sectorielle, comparaison annuelle, carte)
- [x] Admin dashboard, monitoring
- [ ] Extension familles NAF (réduction "Autres / Non classé")
- [ ] Extraction acheteurs BODACC (qui achète quoi, où, quand)
- [ ] Signaux pré-cession (modifications BODACC avant cession)
- [ ] Âge de l'entreprise au moment de la cession

**Livrable :** une plateforme d'analyse que des professionnels M&A peuvent utiliser dès maintenant en interne.

---

### Phase 2 — SaaS data B2B (prochaine étape prioritaire)

**Objectif :** monétiser l'intelligence avant de construire la marketplace.

**Cible :** cabinets M&A, fonds d'investissement, family offices, experts-comptables cherchant des mandats de cession, avocats d'affaires.

**Fonctionnalités :**

- **Authentification multi-utilisateurs** (Laravel Breeze déjà installé)
  - Profil investisseur : secteurs cibles, géographies, ticket min/max
  - Rôles : admin interne / abonné externe

- **Alertes personnalisées**
  - Email quotidien/hebdomadaire : "3 nouvelles opportunités BTP, Île-de-France, score > 70"
  - Critères sauvegardés (secteur NAF, département, fourchette de valorisation)

- **Deal flow filtré exportable**
  - Vue tableau personnalisée par critères investisseur
  - Export CSV/Excel avec scoring + contexte marché

- **Accès aux données enrichies**
  - Données INPI (brevets, marques) pour les abonnés premium
  - Données Pappers (financiers, dirigeants) à la carte ou en bundle

**Monétisation :**

| Offre | Prix estimé | Cible |
|-------|------------|-------|
| Accès lecture seul | Gratuit | Notoriété |
| Alertes + deal flow | 199–399 €/mois | Cabinet M&A, avocat |
| Premium (Pappers inclus) | 599–999 €/mois | Fonds, family office |
| API access | Sur devis | Agrégateurs, CRM M&A |

**KPI de succès Phase 2 :** 10 abonnés payants avant de passer à la Phase 3.

---

### Phase 3 — Identification proactive des vendeurs

**Objectif :** aller chercher les vendeurs avant qu'ils publient leur annonce.

C'est le renversement clé par rapport à VISION.md qui attend que le vendeur crée un compte.

**Sources de vendeurs potentiels :**

1. **Signaux pré-cession BODACC** (Phase 1, Feature 4)
   - Changement de dirigeant dans les 12 mois avant cession = signal fort
   - Réduction de capital = désengagement financier
   - Modification objet social = pivot ou préparation à la vente

2. **Entreprises en procédure** (Module Reprise existant)
   - Redressement judiciaire = cible de reprise imminente
   - Score M&A > 60 = actif avec valeur résiduelle

3. **Patterns sectoriels**
   - Secteurs avec vague de cessions (ex : restauration post-COVID)
   - Géographies sous-représentées = opportunités non détectées

**Fonctionnalités :**

- **Page "Vendeurs potentiels identifiés"** (interne ou accès premium)
  - Liste d'entreprises avec signaux pré-cession, triée par score de probabilité de vente
  - Contact dirigeant via données publiques (INPI, Annuaire Entreprises)

- **Module Vendeur (compte optionnel)**
  - Fiche entreprise confidentielle (non publique par défaut)
  - Dépôt de mandat : le dirigeant confirme son intention de vendre
  - Accès aux statistiques de son secteur (valorisation moyenne, délai moyen de cession)

**Note légale :** rester sur de l'"introduction qualifiée" et non de l'intermédiation transactionnelle. Partenariats avec notaires/avocats pour la partie juridique.

---

### Phase 4 — Marketplace complète

**Objectif :** mise en relation acheteur/vendeur + accompagnement Sparken.

C'est la vision de VISION.md — elle est juste, mais elle arrive ici, pas au départ.

**Fonctionnalités :**

- **Profil acheteur qualifié**
  - Capacité financière vérifiée (document bancaire ou déclaratif)
  - Historique d'acquisitions (auto-déclaratif + croisement BODACC)
  - Secteurs et géographies cibles

- **Matching intelligent**
  - Score de compatibilité acheteur/vendeur (secteur, taille, prix, géographie)
  - Recommandation bidirectionnelle (pas de swipe — voir section 4)

- **Data room sécurisée**
  - NDA électronique avant accès aux documents
  - Accès conditionné par le vendeur (il choisit qui voit quoi)
  - Versioning des documents

- **Tunnel d'accompagnement Sparken**
  - Audit RH de l'entreprise cible
  - Bilan comptable simplifié
  - Diagnostic IT
  - Mise en relation avocat / notaire partenaire

**Monétisation Phase 4 :**
- Commission sur deal conclu (1–3% du prix de cession)
- Services Sparken facturés à l'acte
- Abonnement premium acheteur (accès matching prioritaire)

---

## 4. Sur l'UX : pourquoi pas le Tinder

VISION.md mentionne une inspiration "Tinder (swipe)". L'intention est bonne (rendre l'interface engageante), mais le swipe est inadapté pour trois raisons :

1. **La décision n'est pas émotionnelle.** Une cession de PME implique due diligences, financement, avocats, 6 à 18 mois de processus. L'acheteur sérieux veut analyser, pas ressentir.

2. **Le swipe détruit la crédibilité.** Les cibles (cabinets M&A, fonds) perçoivent une interface Tinder comme non-sérieuse. C'est rédhibitoire en B2B premium.

3. **L'information est trop riche.** Score M&A, NAF, région, CA, effectifs, signaux BODACC — on ne peut pas synthétiser ça en une carte swipeable pertinente.

**Alternative suggérée :** une interface type **deal flow institutionnel** — tableau de bord avec filtres puissants, vues sauvegardables, résumé one-pager par entreprise, alertes push. Penser Bloomberg Terminal ou Salesforce, pas Tinder.

---

## 5. Ce qui est bien dans VISION.md et à conserver

- **L'angle marketplace** : juste sur le long terme, même si l'ordre des phases doit changer.
- **L'anonymat vendeur** : pertinent comme argument commercial, à formuler comme "exploration discrète avant publication officielle".
- **Les experts Sparken** : excellente idée de monétisation additionnelle et de différenciation. À intégrer en Phase 4.
- **La transparence sur les données** (RGPD) : fondamentale, à implémenter dès Phase 2 avec la gestion des comptes.
- **L'analyse stratégique** : le croisement cessions / opportunités est exactement ce que le Module Analyse doit produire. C'est déjà en cours.

---

## 6. Résumé de la différence de vision

| Dimension | VISION.md | VISION2.md |
|-----------|-----------|------------|
| Point d'entrée | Marketplace (acheteur + vendeur) | SaaS data B2B (acheteur seul) |
| Côté vendeur | Compte + annonce | Identification proactive BODACC |
| UX principale | Swipe / Tinder | Deal flow filtré + alertes |
| Monétisation initiale | Commission + abonnement vague | Abonnement SaaS 199–999 €/mois |
| Phase marketplace | Dès le début | Phase 4 |
| Experts Sparken | Phase 1 | Phase 4 |
| Différenciation | Généraliste | BODACC temps réel = moat données |
| Risque légal | Non adressé | Adressé dès Phase 2 |

---

## 7. Prochaines décisions stratégiques à prendre

Avant de continuer le développement, trois décisions clés doivent être actées :

1. **Le modèle de monétisation Phase 2** : abonnement mensuel ou par accès ? C'est la décision qui conditionne toute l'architecture Auth.

2. **Le positionnement légal** : intermédiation transactionnelle ou introduction qualifiée ? Consultation juridique recommandée avant la Phase 3.

3. **La cible Phase 2** : grand public (PME dirigeants) ou B2B professionnel (cabinets, fonds) ? Les deux en même temps = erreur classique de early-stage. Choisir un seul persona pour la Phase 2.

---

*Document rédigé le 31 mars 2026 — à réviser après les décisions stratégiques ci-dessus.*
