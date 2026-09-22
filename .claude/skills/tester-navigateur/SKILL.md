---
name: tester-navigateur
description: >
  Vérifier dans un vrai navigateur ce que `tsc` et une requête serveur ne prouvent pas : hydratation
  depuis l'URL, F5 / retour arrière, état React après une navigation Inertia, filtre appliqué, rendu
  d'un tableau ou d'un graphique. Outil : chrome-devtools-mcp.
---

# Tester dans un navigateur — Cimeo

## Accès
- URL : `http://localhost:8080` (port publié : `docker compose port nginx 80`). Vite
  (`cat public/hot`) autorise cette origine : aucun contournement CORS ou CSP.
- Outils `chrome-devtools-mcp` (`new_page` avec `isolatedContext`, `take_snapshot`, `fill`, `click`,
  `wait_for`, `evaluate_script`). Il lance le Chrome stable de l'hôte ; s'il manque, le premier appel
  échoue sur « Could not find Google Chrome executable ».

## Connexion
- Tout est derrière `auth` : `grep -n "middleware('auth')" routes/web.php`.
- Compte de test : celui de `database/seeders/DatabaseSeeder.php` (identifiants dans ce fichier).
  Absent en base → `docker compose exec -T app php artisan db:seed --class=DatabaseSeeder`.
  Jamais le compte réel de l'utilisateur.
- `/login` est soumis par Inertia en XHR : après le clic, attendre un texte de la page d'arrivée
  (`wait_for`), pas une navigation.

## Pièges propres à l'app
- Laravel renvoie `familles[0]=x` là où le front émet `familles[]=x` : relire l'URL
  (`evaluate_script` → `location.href`) après chaque étape.
- Un graphe recharts hors de l'écran ne rend rien (`ResponsiveContainer` mesure 0) : défiler jusqu'à
  lui, puis vérifier que la liste lue n'est pas vide avant toute assertion « ne contient pas ».
- Ticks d'axe : `.recharts-cartesian-axis-tick-value` ; un libellé long est découpé en `<tspan>`,
  que `textContent` recolle sans espace.
- Regarder le snapshot ou la capture : une page blanche passe toutes les assertions négatives.

## Nettoyage
La base locale est partagée : supprimer ce que le scénario a créé (recherches enregistrées…) et
fermer les pages ouvertes. Le compte de test peut rester, le seeder le recrée à l'identique.
