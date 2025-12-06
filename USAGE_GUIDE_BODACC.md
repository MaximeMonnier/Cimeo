# Guide d'utilisation - Affichage amélioré BODACC

## 🎯 Objectif
Ce guide explique comment utiliser et comprendre le nouvel affichage structuré des annonces BODACC.

---

## 📋 Table des matières
1. [Vue d'ensemble](#vue-densemble)
2. [Interface utilisateur](#interface-utilisateur)
3. [Interprétation des données](#interprétation-des-données)
4. [Cas pratiques](#cas-pratiques)
5. [FAQ](#faq)

---

## 🔍 Vue d'ensemble

### Avant
Les données BODACC s'affichaient en JSON brut, difficile à lire.

### Après
Les données sont parsées, formatées et affichées de manière structurée avec sections claires.

---

## 🖥️ Interface utilisateur

### Structure de l'annonce

```
Annonce BODACC (dans Accordéon)
├─ Titre
│  ├─ Numéro (#1, #2, etc.)
│  ├─ Type d'annonce
│  └─ Date de parution
├─ Contenu (au clic)
│  ├─ ENTITÉS
│  ├─ ADMINISTRATION
│  ├─ Métadonnées
│  └─ Contenu brut (fallback)
└─ Tags (catégorie, type, date)
```

---

## 📊 Sections détaillées

### 1. ENTITÉS 👥

Affiche les personnes (morale ou physique) mentionnées dans l'annonce.

#### Pour une Personne Morale (PM)
```
🏢 SELARL DE CHIRURGIENS-DENTISTES DU DOCTEUR EDOUARD GONON
├─ Type : Personne morale
├─ Rôle : Liquidateur
├─ Adresse : 8b Place de l'Ancien Hôpital, 60200 Compiègne
├─ Immatriculation : 913 274 049 (RCS - Compiègne)
├─ Activité : Exercice de la profession de chirurgien-dentiste
└─ Forme juridique : Société d'exercice libéral à responsabilité limitée
```

#### Pour une Personne Physique (PP)
```
👤 Jean Dupont
├─ Type : Personne physique
├─ Rôle : Administrateur
├─ Adresse : 10 Rue de la Paix, 75000 Paris
└─ Immatriculation : 123456789 (SIRET)
```

#### Éléments affichés
- **Type** : Icône + Dénomination
- **Rôle** : Fonction dans la procédure (Liquidateur, Syndic, Administrateur, etc.)
- **Adresse** : Adresse complète formatée
- **Immatriculation** : Numéro + Code + Greffe (ex: RCS - Compiègne)
- **Activité** : Domaine d'activité (PM uniquement)
- **Forme juridique** : Type juridique (PM uniquement)

---

### 2. ADMINISTRATION ⚖️

Affiche les administrateurs de la procédure (liquidateurs, syndics, etc.).

```
⚠️ Liquidateur : RONGEOT Jean André
⚠️ Syndic : MARTIN Sophie
⚠️ Juge commissaire : BERNARD Eric
```

**Styles visuels**
- Fond orange clair
- Icône d'alerte
- Rôle clairement identifié
- Nom de la personne en évidence

---

### 3. MÉTADONNÉES 🏷️

Tags affichant les infos clés :

```
🚨 Catégorie: Liquidation          (rouge si liquidation)
📄 Type: AVI                         (gris)
📅 Parution: 15 janvier 2025        (gris)
```

**Couleurs par catégorie**
- 🔴 **Liquidation** : Rouge destructive
- 🟠 **Redressement** : Orange
- 🟡 **Sauvegarde** : Jaune
- ⚪ **Autre** : Gris

---

## 📖 Interprétation des données

### Qu'est-ce qu'une Entité ?

Une **entité** est une organisation ou personne mentionnée dans l'annonce BODACC.

- **Personne morale** : Entreprise, association, etc.
- **Personne physique** : Individu (administrateur, liquidateur, etc.)

### Qu'est-ce que l'Administration ?

L'**administration** regroupe les acteurs officiels de la procédure collective :

- **Liquidateur** : Responsable de la liquidation
- **Syndic** : Responsable du redressement/sauvegarde
- **Juge commissaire** : Supervision judiciaire
- **Mandataire de justice** : Représentant légal

### Comment lire une adresse ?

```
8b Place de l'Ancien Hôpital, 60200 Compiègne
├─ 8b = Numéro de voie
├─ Place = Type de voie
├─ de l'Ancien Hôpital = Nom de la voie
├─ 60200 = Code postal
└─ Compiègne = Ville
```

### Comment lire une immatriculation ?

```
913 274 049 (RCS - Compiègne)
├─ 913 274 049 = Numéro SIREN/RCS
├─ RCS = Registre du Commerce et des Sociétés
└─ Compiègne = Tribunal de greffe compétent
```

---

## 💡 Cas pratiques

### Cas 1 : Identifier une liquidation

**Où regarder ?**
1. Vérifier la **Métadonnée "Catégorie"** → Si rouge "Liquidation"
2. Vérifier l'**Administration** → Présence de "Liquidateur"
3. Vérifier le **Statut de l'entreprise** → "Liquidation Judiciaire"

**Exemple :**
```
🚨 Catégorie: Liquidation
⚠️ Liquidateur : RONGEOT Jean André
Statut de santé : 🔴 Liquidation Judiciaire
```

→ **Cette entreprise est EN LIQUIDATION** ✓

---

### Cas 2 : Identifier un redressement

**Où regarder ?**
1. Vérifier la **Métadonnée "Catégorie"** → Si orange "Redressement"
2. Vérifier l'**Administration** → Présence de "Syndic"
3. Vérifier le **Statut de l'entreprise** → "Redressement Judiciaire"

**Exemple :**
```
📄 Catégorie: Redressement
⚠️ Syndic : BERNARD Sophie
Statut de santé : 🟠 Redressement Judiciaire
```

→ **Cette entreprise est EN REDRESSEMENT** ✓

---

### Cas 3 : Chercher les administrateurs

**Où regarder ?**
- Section **ADMINISTRATION** directement
- Affichage en alerte orange = facile à repérer

**Exemple d'utilisation :**
- Contacter le liquidateur
- Savoir qui gère la procédure
- Identifier les conflits d'intérêts

---

### Cas 4 : Vérifier l'existence de l'entreprise

**Où regarder ?**
- Section **ENTITÉS**
- **Immatriculation RCS/SIREN**

**Utilisation :**
```
Immatriculation : 913 274 049 (RCS - Compiègne)
↓
Vérifier sur : https://www.infogreffe.fr
↓
Confirmer que l'entreprise existe
```

---

## ❓ FAQ

### Q1: Pourquoi certaines données sont en JSON brut ?

**R:** Si l'API BODACC envoie du JSON non structuré ou si le parsing échoue, le contenu brut s'affiche en fallback.

**Solution :** Cela devrait être rare avec le nouveau parser. Signalez si vous en voyez.

---

### Q2: Comment savoir si une annonce est importante ?

**R:** Regardez les indicateurs :
- ✅ **Présence d'ADMINISTRATION** → Procédure active
- ✅ **Catégorie rouge/orange** → Procédure collective
- ✅ **Statut d'entreprise** → "Liquidation" ou "Redressement"

---

### Q3: Tous les liquidateurs apparaissent dans ADMINISTRATION ?

**R:** Oui, tous les administrateurs de la procédure doivent apparaître.

Si vous n'en voyez pas une, c'est que :
- Le JSON BODACC ne le contient pas
- Le parser l'a manqué (cas rare)

Signalez dans ce cas.

---

### Q4: Peut-on avoir plusieurs entités ?

**R:** Oui ! Une annonce peut concerner plusieurs entreprises.

**Exemple :**
```
ENTITÉS
├─ 🏢 Entreprise A (Liquidateur)
└─ 🏢 Entreprise B (Créancière)
```

---

### Q5: La coloration des tags (rouge, orange, etc.) peut-elle changer ?

**R:** Non, elle est standardisée :
- 🔴 Liquidation = TOUJOURS rouge
- 🟠 Redressement = TOUJOURS orange
- 🟡 Sauvegarde = TOUJOURS jaune

---

### Q6: Comment utiliser ces données pour la prospection M&A ?

**R:** Workflow recommandé :

```
1. Scanner BODACC (cron job)
   ↓
2. Identifier liquidations (statut = liquidation)
   ↓
3. Vérifier administrations
   ↓
4. Contacter liquidateur
   ↓
5. Proposer service/achat
```

---

### Q7: Quels mots-clés déclenchent la détection ?

**Liquidation :**
- "liquidation judiciaire"
- "liquidation"
- "clôture pour insuffisance d'actif"

**Redressement :**
- "redressement judiciaire"
- "redressement"
- "continuation"

**Sauvegarde :**
- "sauvegarde"
- "procédure de sauvegarde"

---

## 📱 Responsive Design

### Mobile (< 640px)
- Une colonne
- Stack vertical des sections

### Tablet (640px - 1024px)
- Deux colonnes
- Entités et Administration côte à côte

### Desktop (> 1024px)
- Trois colonnes si espace disponible
- Optimal pour la lecture

---

## 🔗 Liens utiles

- [BODACC officiel](https://bodacc.inpi.fr)
- [Infogreffe](https://www.infogreffe.fr)
- [Légifrance](https://www.legifrance.gouv.fr)

---

## 📞 Support

**Problème d'affichage ?**
- Vérifie que JavaScript est activé
- Essaie F5 (refresh)
- Regarde la console (F12)

**Donnée manquante ?**
- Vérifiez la source (BODACC)
- Vérifiez que l'API a renvoyé la donnée
- Signalez le bug

**Questions ?**
- Consultez BODACC_IMPROVEMENTS.md
- Consultez CHANGES_SUMMARY.md
