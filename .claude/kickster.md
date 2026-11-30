---
# Configuration du plugin kickster pour Cimeo (Laravel, Inertia, Docker Compose).
# Une clé par ligne, « clé: valeur » ; un commentaire commence par « espace + # ».
kickster_version: 1                     # version du format de ce fichier, ne pas changer

# Branches
branche_integration: preprod
branche_production: main

# Vérifications : commandes exactes du CLAUDE.md, recopiées dans l'allow de .claude/settings.json.
verification_complete: docker compose exec -T app composer test
verification_lints: docker compose exec -T app vendor/bin/pint --test ; docker compose exec -T node npx eslint . ; docker compose exec -T node npm run format:check ; docker compose exec -T node npm run types ; docker compose config -q ; docker compose -f docker-compose.prod.yml --env-file /dev/null config -q ; bash -n deploy.sh
lints_fichiers_touches_seulement: oui   # le dépôt entier échoue déjà

# Lint du fichier modifié (hook), dans son conteneur.
lint.php: docker compose exec -T app vendor/bin/pint --test {fichier}
lint.ts: docker compose exec -T node node_modules/.bin/eslint {fichier}
lint.tsx: docker compose exec -T node node_modules/.bin/eslint {fichier}
lint_exclus: vendor/*, node_modules/*

# Tickets
seuil_mode_leger: 40
taille_max_ticket: 100000                # limite levée le 02/11/2026 : le reformatage imposé par la CI dépasse 300
labels_rattachement: lot:, phase:       # phase: + lettre de la famille de la refonte, en minuscule (phase:r, phase:s), ou phase:ia
label_auto: plan:valide
label_a_decouper: lot                    # ordre des lots : feuille de route, issue #349
label_en_attente: en-attente             # posé par décision, avec retrait de plan:valide
types_commit: feat, fix, refactor, perf, test, docs, chore, ci

# Enchaînement : relevé le 07/11/2026 (défaut du plugin : 5 tickets, 240 min) ; 10 est le plafond du plugin
enchainer_max_tickets: 10
enchainer_duree_totale: 1440             # 24 h : en pratique, la limite par ticket (60 min) suffit
modele_ticket: sonnet/high               # essai du 23/11/2026 : tickets sur Sonnet, revue et relance sur Opus (modele_fort)
modele_revue: opus

# Fichiers de pilotage
fichier_backlog: BACKLOG.md
fichier_decisions: DECISIONS.md
feuille_de_route: 349

# Déploiement : interdit à Claude, repris dans le deny
script_deploiement: ./deploy.sh
---

## Inventaire
- `git ls-files 'app/Models/*' 'app/Http/Controllers/*' 'app/Services/*' 'app/Actions/*' 'app/Repository/*'` : modèles, contrôleurs, services, actions, dépôts
- `git ls-files 'resources/js/components/*' 'resources/js/pages/*' 'resources/js/hooks/*' 'resources/js/types/*'` : composants, pages Inertia, hooks, types
- `git grep -n "Route::" routes/` : routes déclarées
- `git ls-files 'database/migrations/*'` : tables et colonnes
- `git ls-files 'tests/*'` : tests existants, à étendre avec le code qu'ils couvrent

## Préviens-moi
- Une action en production (commande `artisan` sur le serveur, données à corriger) : quitter le
  mode auto avant de commencer, l'utilisateur la lance lui-même.
- Le déploiement passe par la PR preprod → main, mergée par l'utilisateur seul : un merge dans
  `main` déploie en production après la CI (`.github/workflows/deploy.yml`).
- Un push direct sur `preprod` est fait par l'utilisateur seul. Aucune CI ne tourne sur ce push
  ni sur une PR vers `preprod`, mergée sur la vérification complète locale
  (`grep -n -A8 '^on:' .github/workflows/ci.yml`) ; la PR preprod → main la rattrape.
