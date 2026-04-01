# 📌 Présentation du projet

## 🎯 Objectif

Cette application sera un **SaaS de type marketplace** visant à mettre en relation plusieurs acteurs du marché :

- Vendeurs d’entreprises
- Investisseurs / acheteurs
- Experts (RH, comptabilité, IT, etc.)

L’objectif est également de créer un **tunnel d’accompagnement pour le groupe Sparken**, dont la vision est d’aider vendeurs et acheteurs à combler leurs lacunes (RH, comptabilité, services IT, etc.).

---

# 🔐 Authentification & Onboarding

## Page de connexion (obligatoire)

Cette page a pour but de :

- Identifier le type d’utilisateur :
    - Vendeur
    - Investisseur / acheteur
- Comprendre ses besoins et objectifs

### Cas d’usage

- **Vendeur**  
  Peut publier une annonce pour son entreprise (similaire à Leboncoin, mais adaptée à la vente d’entreprises)

- **Investisseur**  
  Peut indiquer :
    - Ses intentions
    - Ses capacités financières (optionnel)

> À réfléchir : quelles données sont pertinentes à collecter pour améliorer les suggestions futures ?

---

# 🏠 Page d’accueil / Dashboard

- Page affichée par défaut (aucun module sélectionné)
- Affiche les entreprises à vendre

## Fonctionnalités

- Les investisseurs peuvent :
    - “Liker” les opportunités
    - Consulter les détails

## UX

- Inspiration type **Tinder (swipe)**
- Interface professionnelle et crédible

---

# 📊 Module Opportunités

Ce module permet de :

- Afficher les analyses réalisées
- Expliquer :
    - Les sources de données utilisées
    - Le système de scoring
- Mettre en avant les opportunités par :
    - Région
    - Secteur

## Fonctionnalités

- Recherche avancée (ex : par SIRET)
- Enrichissement de données via API / services internes

## Monétisation

- Accès payant à certaines données (ex : Papers)
- Facturation pour enrichissement de données
- Commission sur abonnements/services

---

# 📈 Module Analyse

- Centralise toutes les données analysées :
    - Opportunités
    - Cessions

## Objectifs

- Être **clair et transparent**
- Identifier :
    - Les analyses pertinentes
    - Les sources de données fiables et légales

---

# 🏢 Module Vendeur

Permet aux vendeurs de :

- Ajouter leur entreprise à la vente
- Être rassurés sur :
    - La sécurité des données
    - La confidentialité

## Fonctionnement

1. Création d’une fiche entreprise (anonyme possible)
2. Choix :
    - Publier l’annonce publiquement
    - Rester anonyme et recevoir des propositions ciblées

3. Si anonyme :
    - Proposition de profils d’investisseurs pertinents
    - Le vendeur choisit avec qui entrer en contact

> Le vendeur garde le contrôle total

---

# 💼 Module Acheteur / Investisseur

À affiner, mais pistes :

- Système de profils (type plateforme freelance)
- Possibilité de :
    - Scroller des entreprises
    - Liker / sauvegarder
    - Être recommandé aux vendeurs

---

# 👤 Profil utilisateur

- Page standard pour tous
- Personnalisation selon le type d’utilisateur

## Fonctionnalités

- Accès aux données personnelles
- Transparence sur leur utilisation
- Suppression des données à tout moment (RGPD)

---

# 🛠️ Dashboard Administrateur

Interface dédiée à la gestion globale de la plateforme

## Fonctionnalités

- Suivi des activités :
    - Scans en cours
    - Nombre d’inscriptions
    - Revenus / paiements
    - Nombre d’entreprises gérées
- Outils d’administration avancés

> Penser la scalabilité dès la conception

---

# 📉 Analyse stratégique (vision avancée)

## Objectifs

- Comparer :
    - Les cessions réalisées
    - Les opportunités détectées

- Identifier des patterns :
    - Corrélation entre opportunités et ventes
    - Types d’entreprises les plus attractives

> Améliorer le scoring prédictif et la pertinence des recommandations

---

# 💡 Remarques globales

Points clés de réussite :

- Qualité des données
- Matching intelligent
- Confiance (confidentialité + sérieux)
