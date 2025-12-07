# Améliorations BODACC - Documentation

## Vue d'ensemble

Cette documentation décrit les améliorations apportées au traitement et à l'affichage des données BODACC dans l'application.

## Problèmes résolus

### 1. **Données BODACC affichées en JSON brut**
**Avant :** Les annonces BODACC s'affichaient comme du texte brut ou du JSON non structuré
```
Avis initial | Modifications diverses |
{"personne": {"typePersonne": "pm", "numeroImmatriculation": {"numeroIdentification": "913 274 049", ...}}}
```

**Après :** Les données sont parsées et affichées de manière lisible avec structure
- Affichage structuré des personnes (morale/physique)
- Adresses formatées
- Numéros d'immatriculation lisibles
- Rôles et fonctions identifiés
- Administration (liquidateurs, syndics) en évidence

---

### 2. **Statuts "Inconnus" non détectés**
**Avant :** Les entreprises avec annonces contenant du JSON n'étaient pas correctement classifiées
- Mot-clé "Liquidateur" dans le JSON ne déclenchait pas la détection
- Seule la recherche par texte brut était utilisée

**Après :**
- Analyse JSON améliorée du contenu (`analyzeJsonContent()`)
- Extraction des champs `administration`, `typeavis`, `jugement`, etc.
- Meilleure détection des procédures collectives

---

## Fichiers modifiés/créés

### 1. **Service PHP - BodaccDataParser** ✨
**Fichier :** `/app/Services/Bodacc/BodaccDataParser.php`

**Fonctionnalités :**
- Parse le contenu brut d'annonces BODACC
- Détecte le type de contenu (JSON, texte, liquidation, redressement)
- Extrait les personnes (physiques/morales) depuis JSON
- Formate les adresses complètes
- Parse l'administration (liquidateurs, syndics, etc.)
- Génère des résumés lisibles

**Méthodes principales :**
```php
parseAnnouncementContent(?string $content): array
  ├─ parseAsJson(string $content): ?array
  ├─ parseAsText(string $content): array
  ├─ extractPersons(array $jsonData): array
  ├─ extractAdministration(array $jsonData): ?array
  ├─ formatPerson(array $person): array
  ├─ formatAddress(array $person): ?string
  └─ formatRegistration(array $person): ?string
```

---

### 2. **Composant React - BodaccAnnouncementDisplay** ✨
**Fichier :** `/resources/js/components/BodaccAnnouncementDisplay.jsx`

**Fonctionnalités :**
- Affichage propre et structuré des annonces BODACC
- Affichage des personnes avec icônes
- Affichage de l'administration en évidence
- Fallback sur le contenu brut si parsing échoue
- Design responsive avec Tailwind CSS

**Sections :**
1. **Entités** - Liste des personnes (PM/PP)
   - Icône de type (bâtiment/personne)
   - Nom/Dénomination
   - Rôle/Fonction
   - Adresse
   - Immatriculation RCS
   - Activité (pour PM)
   - Forme juridique (pour PM)

2. **Administration** - Liquidateurs, syndics, etc.
   - Design visuel en alerte orange
   - Rôle et nom de l'administrateur

3. **Métadonnées** - Tags avec catégorie, type, date

---

### 3. **Page EntrepriseDetails** 🔄
**Fichier :** `/resources/js/pages/EntrepriseDetails.jsx`

**Changements :**
- Import du nouveau composant `BodaccAnnouncementDisplay`
- Remplacement de l'affichage brut par le composant structuré
- Maintien de l'accordéon pour les annonces
- Affichage plus lisible des données

---

### 4. **Service CompanyQualifier** 🔄
**Fichier :** `/app/Services/Company/CompanyQualifier.php`

**Améliorations :**
- Ajout de la méthode `analyzeJsonContent()`
- Analyse des champs JSON importants :
  - `administration` (liquidateurs, syndics)
  - `typeavis`, `typeavis_lib` (type d'annonce)
  - `famille`, `familleavis_lib` (famille d'annonce)
  - `jugement` (infos juridiques)
- Meilleure détection des procédures depuis JSON brut
- Appliquée à `qualifyFromBodacc()` et `qualifyAnnouncement()`

**Flux :**
```
Content (JSON) → analyzeJsonContent() → Extraction des mots-clés
    ↓
fullText = type + typeLib + content + jsonAnalysis
    ↓
Recherche mots-clés (liquidation, redressement, sauvegarde)
    ↓
Détermination du health_status
```

---

## Résultats

### Avant
```
Statut : Inconnu (?)
Données brutes :
  {"personne":{"typePersonne":"pm","numeroImmatriculation":...}}
```

### Après
```
Statut : Liquidation ✓
Entités :
  🏢 SELARL DE CHIRURGIENS-DENTISTES DU DOCTEUR EDOUARD GONON
  Rôle : Liquidateur
  Adresse : 8b Place de l'Ancien Hôpital, 60200 Compiègne
  Immatriculation : 913 274 049 (RCS - Compiègne)

Administration :
  ⚠️ Liquidateur : RONGEOT Jean André
```

---

## Structure des données parsées

### Objet parsé
```javascript
{
  type: 'json|liquidation|judicial_recovery|safeguard|mixed_text',
  raw_content: 'contenu original...',
  structured_data: { /* données JSON extraites */ },
  persons: [
    {
      type: 'Personne morale|Personne physique',
      denomination: 'Nom/Raison sociale',
      address: 'Adresse complète',
      registration: '913 274 049 (RCS - Compiègne)',
      role: 'Liquidateur|Syndic|...',
      activity: 'Activité (PM seulement)',
      legal_form: 'SARL|SAS|... (PM seulement)'
    }
  ],
  administration: [
    {
      role: 'Liquidateur|Syndic|...',
      name: 'Nom Prénom'
    }
  ]
}
```

---

## Tests recommandés

1. **Affichage des données :**
   - Vérifier qu'une annonce avec JSON s'affiche proprement
   - Tester avec plusieurs personnes
   - Tester avec/sans administration

2. **Qualification :**
   - Vérifier que les entreprises avec JSON "Liquidateur" sont classées "Liquidation"
   - Vérifier que les redressements sont détectés
   - Vérifier que le is_target passe à true

3. **Edgecases :**
   - Annonce avec contenu brut (pas de JSON)
   - Annonce vide
   - JSON malformé
   - JSON sans les champs attendus

---

## Architecture

```
BODACC API
    ↓
BodaccConnector/BodaccService
    ↓
BodaccAnnouncementDto (raw content)
    ↓
CompanyRepository.upsertFromDto()
    ├─ CompanyQualifier.qualifyAnnouncement()
    │   └─ analyzeJsonContent() ← NEW
    └─ BodaccAnnouncement (stockage)
        ↓
EntrepriseDetails (page)
    ↓
BodaccAnnouncementDisplay (composant) ← NEW
    ├─ parseAnnouncementData()
    ├─ Affichage des personnes
    └─ Affichage de l'administration
```

---

## Performance

- **Parser PHP** : Léger (JSON simple + regex)
- **Parser React** : Côté client (pas de requête supplémentaire)
- **Pas de changement de schéma BD** : Utilise les champs existants
- **Backward compatible** : Fonctionne avec les anciennes données aussi

---

## Notes futures

1. **Amélioration du parser** :
   - Ajouter détection des mandataires judiciaires
   - Gérer les structures JSON imbriquées complexes
   - Extraction des dates de jugement

2. **UX** :
   - Ajouter export PDF des annonces formatées
   - Ajouter recherche dans les noms de personnes
   - Timeline des annonces

3. **Data quality** :
   - Logging des erreurs de parsing
   - Dashboard de qualité de données
   - Validation des formats RCS/SIREN

