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
| Infogreffe | `companies` | ⚠️ Connecteur prêt | Non lancé |
| Pappers | `companies`, `financial_data` | ⚠️ Disponible (payant) | 1% |

---

## Priorité 1 — Impact immédiat

### 1. INPI Open Data — Comptes annuels en bulk
**URL :** https://data.inpi.fr/content/editorial/DocTech_comptes_annuels.pdf  
**Format :** XBRL (XML structuré) ou CSV selon les millésimes  
**Fréquence :** Mise à jour annuelle  
**Lien vision :** Résout le problème de valorisation à 7% — remplace Pappers pour les financiers

**Données disponibles :**
- Chiffre d'affaires
- Résultat net
- Total bilan
- Capitaux propres
- Effectifs déclarés

**Plan d'action :**
- [ ] Télécharger un millésime test sur data.inpi.fr
- [ ] Analyser la structure XBRL et identifier les champs utiles
- [ ] Créer un parser PHP → `FinancialData` (même modèle que Pappers)
- [ ] Créer une commande `enrich:inpi-bulk` pour l'import initial
- [ ] Planifier une mise à jour annuelle (cron)

**Effort estimé :** Moyen (parsing XBRL complexe, mais données structurées)

---

### 2. RBE — Registre des Bénéficiaires Effectifs
**URL :** https://data.inpi.fr (section RBE)  
**Format :** CSV ou JSON  
**Fréquence :** Mise à jour régulière  
**Lien vision :** Phase 3 — identifier les actionnaires réels pour contacter les bons décideurs

**Données disponibles :**
- Nom/prénom des bénéficiaires effectifs (>25% du capital)
- Pourcentage de détention
- Nationalité
- Date de naissance (pour identification)

**Plan d'action :**
- [ ] Vérifier les conditions d'accès sur data.inpi.fr
- [ ] Créer un modèle `BeneficiaireEffectif` (migration)
- [ ] Créer un connecteur ou import bulk CSV
- [ ] Relier à `Company` via SIREN
- [ ] Afficher dans la fiche entreprise (section "Actionnariat")

**Effort estimé :** Faible à moyen (CSV bien structuré)

---

## Priorité 2 — Signaux pré-cession (Phase 3)

### 3. SIRENE Historique — Événements entreprise
**URL :** https://www.sirene.fr / https://api.insee.fr  
**Format :** API REST (déjà connectée via InseeConnector)  
**Fréquence :** Temps réel  
**Lien vision :** VISION2 §3 — signaux pré-cession avant procédure BODACC

**Données à surveiller (signaux forts) :**
- Changement de dirigeant dans les 12 mois avant cession
- Modification de l'objet social
- Réduction de capital
- Changement d'adresse du siège
- Passage en activité réduite (effectifs → 0)

**Plan d'action :**
- [ ] Identifier les endpoints SIRENE retournant l'historique des modifications
- [ ] Créer un service `SignauxPrécessionService`
- [ ] Stocker les événements dans une nouvelle table `company_events`
- [ ] Créer un score de "probabilité de cession" basé sur les signaux
- [ ] Afficher sur la page entreprise + filtrer sur la page Opportunités

**Effort estimé :** Moyen (nécessite analyse des événements SIRENE)

---

### 4. Journal Officiel (DILA/Légifrance) — Annonces légales
**URL :** https://api.piste.gouv.fr (DilaConnector déjà disponible)  
**Format :** API REST OAuth2 (connecteur `DilaConnector` déjà codé)  
**Fréquence :** Quotidienne  
**Lien vision :** Signaux pré-cession — convocations AG, modifications statuts publiées au JO

**Données disponibles :**
- Convocations d'assemblées générales extraordinaires
- Modifications statutaires
- Projets de fusion/scission
- Dissolution amiable (avant liquidation judiciaire)

**Plan d'action :**
- [ ] Activer `DilaConnector` en production (client_id/secret dans `.env`)
- [ ] Créer un service `JournalOfficielService` qui surveille les SIRENs cibles
- [ ] Croiser avec `companies.is_target` pour filtrer les entreprises pertinentes
- [ ] Alimenter la table `procedure_timeline` avec les événements JO

**Effort estimé :** Faible (connecteur déjà codé, API gratuite)

---

## Priorité 3 — Enrichissement analytique (Phase 2 SaaS)

### 5. INSEE Données Sectorielles — Benchmarks NAF
**URL :** https://api.insee.fr / https://www.insee.fr/fr/statistiques  
**Format :** API REST ou fichiers CSV  
**Fréquence :** Annuelle  
**Lien vision :** Phase 2 — offrir aux abonnés des benchmarks "ton entreprise vs le marché"

**Données disponibles :**
- CA médian par code NAF
- Effectifs médians par code NAF
- Taux de marge par secteur
- Taux de survie à 5 ans par secteur

**Plan d'action :**
- [ ] Identifier les fichiers INSEE pertinents (EAE — Enquête Annuelle Entreprises)
- [ ] Créer une table `sector_benchmarks` (code_naf, ca_median, effectifs_median, etc.)
- [ ] Importer en one-shot et mettre à jour annuellement
- [ ] Utiliser dans `ValuationCalculator` pour améliorer les estimations sans Pappers
- [ ] Afficher dans l'analyse sectorielle du Module Cessions

**Effort estimé :** Moyen (format CSV complexe, mais données stables)

---

### 6. RNCS / Infogreffe Open Data — Historique dépôts de comptes
**URL :** https://opendata-rncs.inpi.fr  
**Format :** CSV  
**Fréquence :** Annuelle  
**Lien vision :** Signal pré-cession — retard ou absence de dépôt de comptes = signal de difficulté

**Données disponibles :**
- Date du dernier dépôt de comptes
- Retard par rapport à l'obligation légale
- Type de comptes déposés (complets / simplifiés / consolidés)

**Plan d'action :**
- [ ] Télécharger le fichier RNCS open data
- [ ] Ajouter colonnes `dernier_depot_comptes`, `retard_depot` sur `companies`
- [ ] Intégrer comme signal dans `DifficultyCriterion` (scoring)
- [ ] Afficher dans la fiche entreprise

**Effort estimé :** Faible (CSV simple, one-shot + update annuel)

---

## Ordre d'intégration recommandé

```
Semaine 1-2  →  INPI Open Data (comptes annuels bulk)
                Impact : valorisation 7% → ~50%

Semaine 3    →  RBE (bénéficiaires effectifs)
                Impact : dirigeants/actionnaires pour Phase 3

Semaine 4    →  Journal Officiel DILA (connecteur déjà prêt)
                Impact : signaux pré-cession Phase 3

Semaine 5-6  →  SIRENE Historique (signaux événements)
                Impact : score probabilité de cession

Semaine 7    →  INSEE Benchmarks sectoriels
                Impact : valorisation + analyse sectorielle abonnés

Semaine 8    →  RNCS dépôts de comptes
                Impact : signal difficulté + scoring
```

---

## Ce qui n'est PAS dans ce fichier

Sources déjà intégrées → voir `CLAUDE.md` section 11 "Sources de données".  
Sources payantes (Pappers) → disponibles mais non activées, voir `config/services.php`.  
Décisions d'architecture → voir `DECISIONS.md`.

---

*Créé le 2026-04-10 — à mettre à jour après chaque intégration.*
